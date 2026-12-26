<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\MerchantAccount;
use App\Models\PaymentTransfer;
use App\Models\PlatformRevenue;
use App\Models\Role;
use App\Models\Settlement;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\MerchantOnboardingService;
use App\Services\PaymentService;
use App\Services\RouteTransferAndSettlementService;
use App\Services\SaasSubscriptionBillingService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MerchantRouteAndSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
        Config::set('services.razorpay.key_id', 'rzp_test_pk123');
        Config::set('services.razorpay.key_secret', 'rzp_test_secret_123');
        Config::set('services.razorpay.webhook_secret', 'whsec_test_123');
    }

    private function createShop(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id, 'name' => 'Raju Cafe', 'mobile' => '9876543210',
            'address' => 'Main Market', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'tax_percentage' => 0]);
        $owner->update(['current_shop_id' => $shop->id]);

        return [$owner, $shop];
    }

    public function test_merchant_onboarding_encrypts_kyc_and_blocks_routing_until_approved(): void
    {
        [$owner, $shop] = $this->createShop();
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->first();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $this->actingAs($owner)->post(route('shop.merchant.onboarding.store'), [
            'business_name' => 'Raju Digital Cafe',
            'owner_name' => 'Raju Kumar',
            'mobile' => '9876543210',
            'email' => 'raju@cafe.in',
            'business_type' => 'proprietorship',
            'pan' => 'ABCDE1234F',
            'aadhaar' => '2345 6789 0123',
            'bank_account_number' => '123456789012',
            'ifsc_code' => 'SBIN0001234',
            'beneficiary_name' => 'Raju Kumar',
            'merchant_consent_accepted' => 1,
        ])->assertRedirect();

        $account = MerchantAccount::where('shop_id', $shop->id)->firstOrFail();
        $this->assertEquals('ABCDE****F', $account->pan_masked);
        $this->assertEquals('XXXX-XXXX-0123', $account->aadhaar_masked);
        $this->assertNotEmpty($account->aadhaar_encrypted);
        $this->assertNotEquals('234567890123', $account->aadhaar_encrypted);
        $this->assertEquals('9012', $account->bank_account_last4);
        $this->assertFalse($account->isApprovedForRouting());

        // Super Admin KYC page masks Aadhaar by default and reveals when requested
        $this->actingAs($admin)->get(route('admin.kyc.show', $account))
            ->assertOk()
            ->assertSee('XXXX-XXXX-0123')
            ->assertDontSee('234567890123');
        $this->actingAs($admin)->get(route('admin.kyc.show', ['account' => $account, 'reveal' => 1]))
            ->assertOk()
            ->assertSee('234567890123');

        // Super Admin approves with Linked Account ID
        $this->actingAs($admin)->post(route('admin.merchants.status', $account), [
            'kyc_status' => MerchantAccount::STATUS_ACTIVE,
            'provider_account_id' => 'acc_RajuLinked001',
        ])->assertRedirect();

        $this->assertTrue($account->fresh()->isApprovedForRouting());
        $this->assertDatabaseHas('payment_gateway_configs', ['shop_id' => $shop->id, 'route_enabled' => true]);
    }

    public function test_route_payment_transfer_settlement_reconciliation_and_saas_separation(): void
    {
        [$owner, $shop] = $this->createShop();
        $onboarding = app(MerchantOnboardingService::class);
        $account = $onboarding->submitOnboarding($shop, [
            'business_name' => 'Raju Cafe',
            'owner_name' => 'Raju',
            'mobile' => '9876543210',
            'email' => 'raju@cafe.in',
            'pan' => 'ABCDE1234F',
            'bank_account_number' => '998877665544',
            'ifsc_code' => 'HDFC0000123',
            'beneficiary_name' => 'Raju',
            'merchant_consent_accepted' => true,
        ], $owner);
        $onboarding->updateStatus($account, MerchantAccount::STATUS_ACTIVE, null, null, 'acc_Route001');

        $doc = Document::create([
            'shop_id' => $shop->id, 'original_name' => 'a.pdf', 'stored_path' => 'private/a.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 100, 'file_hash' => hash('sha256', 'a'), 'page_count' => 5,
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_Route100'], 200),
            'https://api.razorpay.com/v1/payments/pay_Route100/transfers' => Http::response([
                'items' => [['id' => 'trf_Route100']],
            ], 200),
        ]);

        // 5 pages * ₹2 = ₹10 = 1000 paise
        $paymentService = app(PaymentService::class);
        $created = $paymentService->createOrderAndRazorpayOrder($shop, $doc, [
            'paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'copies' => 1,
        ]);
        $paymentService->markPaymentSuccessful($created['payment'], 'pay_Route100', 'upi');

        $transfer = PaymentTransfer::where('payment_id', $created['payment']->id)->firstOrFail();
        $this->assertEquals(1000, $transfer->amount_paise);
        $this->assertEquals(0, $transfer->commission_paise);
        $this->assertEquals(1000, $transfer->net_amount_paise);
        $this->assertEquals('trf_Route100', $transfer->provider_transfer_id);

        // Reconcile settlement with UTR
        $routeService = app(RouteTransferAndSettlementService::class);
        $settlement = $routeService->reconcileSettlement($shop, [
            'provider_settlement_id' => 'setl_001',
            'utr' => 'UTR99887766',
            'amount_paise' => 1000,
            'fees_paise' => 20,
            'tax_paise' => 4,
            'transfer_ids' => [$transfer->id],
        ]);

        $this->assertEquals(Settlement::STATUS_RECONCILED, $settlement->status);
        $this->assertEquals(976, $settlement->net_amount_paise);

        // SaaS Subscription Payment -> completely separate from printing revenue
        $starter = LicensePlan::where('slug', 'starter')->firstOrFail();
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_Sub001'], 200)]);
        $saas = app(SaasSubscriptionBillingService::class);
        $subOrder = $saas->createSubscriptionOrder($shop, $starter, 'monthly');
        $saas->markSubscriptionPaid($subOrder['subscription_payment'], 'pay_Sub001', $owner);

        $this->assertEquals(1, PlatformRevenue::where('source_type', 'subscription')->count());
        $this->assertEquals(0, PlatformRevenue::where('source_type', 'commission')->count());

        // Dashboards render cleanly
        $this->actingAs($owner)->get(route('shop.settlements.index'))->assertStatus(200)->assertSee('UTR99887766');
        $this->actingAs($owner)->get(route('shop.settlements.export'))->assertStatus(200);
    }
}
