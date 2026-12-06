<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\MerchantAccount;
use App\Models\Order;
use App\Models\Role;
use App\Models\Settlement;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\ShopSetting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\ManualSettlementService;
use App\Services\RevenueLedgerService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManualSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createAdminAndShop(): array
    {
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();

        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true, 'name' => 'Finance Admin']);
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true, 'name' => 'Rajan Shop Owner']);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Rajan Digital Print',
            'mobile' => '9876543210',
            'address' => 'Station Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'tax_percentage' => 0, 'timezone' => 'Asia/Kolkata']);
        $owner->update(['current_shop_id' => $shop->id]);

        $account = MerchantAccount::create([
            'shop_id' => $shop->id,
            'provider' => 'manual',
            'business_name' => 'Rajan Digital Enterprises',
            'owner_name' => 'Rajan Kumar',
            'mobile' => '9876543210',
            'email' => 'rajan@print.in',
            'business_type' => 'proprietorship',
            'pan_encrypted' => Crypt::encryptString('ABCDE1234F'),
            'pan_masked' => 'ABCDE****F',
            'bank_account_last4' => '6789',
            'bank_account_encrypted' => Crypt::encryptString('9182736456789'),
            'ifsc_code' => 'HDFC0001234',
            'beneficiary_name' => 'Rajan Kumar',
            'kyc_status' => MerchantAccount::STATUS_ACTIVE,
            'merchant_consent_accepted' => true,
            'approved_at' => now(),
        ]);

        return compact('admin', 'owner', 'shop', 'account');
    }

    private function createOrderWithRevenue(Shop $shop, string $orderNumber, float $amount, string $mode, string $event): Order
    {
        $order = Order::create([
            'order_number' => $orderNumber,
            'shop_id' => $shop->id,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'currency' => 'INR',
            'status' => 'ready_to_print',
            'payment_status' => $mode === Order::MODE_ONLINE ? 'paid' : 'cash_approved',
            'payment_mode' => $mode,
            'print_authorized' => true,
        ]);

        ShopRevenueEntry::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'payment_mode' => $mode,
            'revenue_event' => $event,
            'amount' => $amount,
            'currency' => 'INR',
            'recognized_at' => now(),
            'external_ref' => 'REF-' . $orderNumber,
        ]);

        return $order;
    }

    public function test_manual_settlement_excludes_cash_and_saas_and_reveals_bank_with_audit(): void
    {
        $ctx = $this->createAdminAndShop();
        $shop = $ctx['shop'];

        // 2 online paid orders: ₹125.50 + ₹74.50 = ₹200.00
        $online1 = $this->createOrderWithRevenue($shop, 'PKO-ONL-1', 125.50, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);
        $this->createOrderWithRevenue($shop, 'PKO-ONL-2', 74.50, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);

        // 1 online refund: -₹25.00 -> Net payable must be ₹175.00 (17500 paise)
        app(RevenueLedgerService::class)->recordRefundReversal($online1, 25.00, 'rfnd_manual_1');

        // 1 cash approved order (₹500) + SaaS subscription payment (₹999) -> MUST NEVER be payable
        $this->createOrderWithRevenue($shop, 'PKO-CSH-1', 500.00, Order::MODE_CASH, ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED);
        SubscriptionPayment::create([
            'shop_id' => $shop->id,
            'plan_id' => LicensePlan::firstOrFail()->id,
            'billing_cycle' => 'monthly',
            'provider' => 'razorpay',
            'amount_paise' => 99900,
            'net_amount_paise' => 99900,
            'currency' => 'INR',
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $summary = app(ManualSettlementService::class)->getUnpaidMerchantsSummary();
        $this->assertCount(1, $summary);
        $this->assertSame(20000, $summary[0]['gross_paise']);
        $this->assertSame(2500, $summary[0]['refund_paise']);
        $this->assertSame(17500, $summary[0]['net_paise']);
        $this->assertSame(2, $summary[0]['orders_count']);
        $this->assertSame(1, $summary[0]['refunds_count']);

        // Admin index & shop detail page
        $this->actingAs($ctx['admin'])
            ->get(route('admin.settlements.index'))
            ->assertOk()
            ->assertSee('Rajan Digital Print')
            ->assertSee('175.00')
            ->assertDontSee('500.00')
            ->assertDontSee('999.00');

        // Masked by default
        $this->actingAs($ctx['admin'])
            ->get(route('admin.settlements.shop', $shop))
            ->assertOk()
            ->assertSee('XXXXXXXX6789')
            ->assertDontSee('9182736456789')
            ->assertSee('PKO-ONL-1')
            ->assertSee('PKO-ONL-2')
            ->assertDontSee('PKO-CSH-1');

        // Reveal full account logs audit event
        $this->actingAs($ctx['admin'])
            ->get(route('admin.settlements.shop', ['shop' => $shop, 'reveal' => 1]))
            ->assertOk()
            ->assertSee('9182736456789')
            ->assertSee('ABCDE1234F');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'admin.settlement.bank_details_revealed',
            'actor_id' => $ctx['admin']->id,
        ]);
    }

    public function test_atomic_manual_settlement_guards_amount_prevents_duplicates_and_tracks_history(): void
    {
        $ctx = $this->createAdminAndShop();
        $shop = $ctx['shop'];

        $online1 = $this->createOrderWithRevenue($shop, 'PKO-ONL-10', 100.00, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);
        $online2 = $this->createOrderWithRevenue($shop, 'PKO-ONL-11', 50.00, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);
        $cash = $this->createOrderWithRevenue($shop, 'PKO-CSH-10', 300.00, Order::MODE_CASH, ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED);

        $breakdown = app(ManualSettlementService::class)->getShopUnpaidBreakdown($shop);
        $maxEntryId = $breakdown['totals']['max_entry_id'];
        $expectedNetPaise = $breakdown['totals']['net_paise'];
        $this->assertSame(15000, $expectedNetPaise);

        // Shop owner sees ₹150.00 unsettled online balance (cash excluded) and no settled payouts yet
        $this->actingAs($ctx['owner'])
            ->get(route('shop.settlements.index'))
            ->assertOk()
            ->assertSee('150.00')
            ->assertSee('PKO-ONL-10')
            ->assertSee('PKO-ONL-11')
            ->assertDontSee('PKO-CSH-10')
            ->assertDontSee('300.00')
            ->assertSee('No settlements paid by Admin yet.');

        // Tampered / stale expected_net_paise must fail safely without settling
        $this->actingAs($ctx['admin'])
            ->from(route('admin.settlements.shop', $shop))
            ->post(route('admin.settlements.settle', $shop), [
                'payout_mode' => 'imps',
                'utr' => 'UTR-WRONG-AMT',
                'max_entry_id' => $maxEntryId,
                'expected_net_paise' => 14000,
                'confirm_bank_verified' => '1',
            ])
            ->assertSessionHasErrors('settlement');

        $this->assertEquals(0, Settlement::count());

        // Simulate a NEW concurrent online order arriving AFTER admin opened the breakdown page
        $online3 = $this->createOrderWithRevenue($shop, 'PKO-ONL-12', 40.00, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);

        // Settling the reviewed batch (<= maxEntryId) succeeds for exact ₹150.00, leaving ₹40.00 untouched for next batch
        $response = $this->actingAs($ctx['admin'])
            ->post(route('admin.settlements.settle', $shop), [
                'payout_mode' => 'imps',
                'utr' => 'utr9988776655',
                'max_entry_id' => $maxEntryId,
                'expected_net_paise' => $expectedNetPaise,
                'notes' => 'EOD batch #1',
                'confirm_bank_verified' => '1',
            ]);

        $settlement = Settlement::firstOrFail();
        $response->assertRedirect(route('admin.settlements.receipt', $settlement));

        $this->assertSame('manual', $settlement->provider);
        $this->assertSame('imps', $settlement->payout_mode);
        $this->assertSame('UTR9988776655', $settlement->utr);
        $this->assertSame(15000, $settlement->net_amount_paise);
        $this->assertSame(2, $settlement->orders_count);
        $this->assertSame(Settlement::STATUS_RECONCILED, $settlement->status);
        $this->assertSame($ctx['admin']->id, $settlement->settled_by);

        // First two online orders linked; concurrent third online order & cash order remain unlinked
        $this->assertSame($settlement->id, ShopRevenueEntry::where('order_id', $online1->id)->firstOrFail()->settlement_id);
        $this->assertSame($settlement->id, ShopRevenueEntry::where('order_id', $online2->id)->firstOrFail()->settlement_id);
        $this->assertNull(ShopRevenueEntry::where('order_id', $online3->id)->firstOrFail()->settlement_id);
        $this->assertNull(ShopRevenueEntry::where('order_id', $cash->id)->firstOrFail()->settlement_id);

        // Only ₹40.00 remains payable
        $nextSummary = app(ManualSettlementService::class)->getUnpaidMerchantsSummary();
        $this->assertCount(1, $nextSummary);
        $this->assertSame(4000, $nextSummary[0]['net_paise']);

        // Shop /shop/settlements reflects both ₹40.00 unsettled (PKO-ONL-12) and ₹150.00 settled by Admin (UTR9988776655)
        $this->actingAs($ctx['owner'])
            ->get(route('shop.settlements.index'))
            ->assertOk()
            ->assertSee('40.00')
            ->assertSee('150.00')
            ->assertSee('UTR9988776655')
            ->assertSee('PKO-ONL-12')
            ->assertSee('EOD batch #1')
            ->assertSee('SETTLED');

        $this->actingAs($ctx['owner'])
            ->get(route('shop.settlements.export'))
            ->assertOk();

        // Reusing same UTR for next batch is rejected
        $this->expectException(ValidationException::class);
        app(ManualSettlementService::class)->settleShop($shop, $ctx['admin'], [
            'payout_mode' => 'upi',
            'utr' => 'UTR9988776655',
            'max_entry_id' => $nextSummary[0]['max_entry_id'],
            'expected_net_paise' => 4000,
        ]);
    }

    public function test_receipt_and_non_admin_authorization(): void
    {
        $ctx = $this->createAdminAndShop();
        $shop = $ctx['shop'];

        $this->createOrderWithRevenue($shop, 'PKO-ONL-20', 80.00, Order::MODE_ONLINE, ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED);
        $breakdown = app(ManualSettlementService::class)->getShopUnpaidBreakdown($shop);

        $settlement = app(ManualSettlementService::class)->settleShop($shop, $ctx['admin'], [
            'payout_mode' => 'upi',
            'utr' => 'UPI5544332211',
            'max_entry_id' => $breakdown['totals']['max_entry_id'],
            'expected_net_paise' => 8000,
        ]);

        // Receipt page renders settled order breakdown
        $this->actingAs($ctx['admin'])
            ->get(route('admin.settlements.receipt', $settlement))
            ->assertOk()
            ->assertSee('UPI5544332211')
            ->assertSee('PKO-ONL-20')
            ->assertSee('80.00');

        // Shop owner cannot access admin settlement routes
        $this->actingAs($ctx['owner'])
            ->get(route('admin.settlements.index'))
            ->assertForbidden();
    }
}
