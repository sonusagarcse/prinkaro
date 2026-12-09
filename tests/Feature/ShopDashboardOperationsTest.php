<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Order;
use App\Models\Printer;
use App\Models\PricingRule;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopDashboardOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function setupShopOwner(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Gaya Print Center',
            'mobile' => '9876540001',
            'address' => 'Station Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
        ]);
        ShopSetting::create(['shop_id' => $shop->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        return [$owner, $shop];
    }

    public function test_shop_owner_can_add_delete_printer_manage_jobs_and_view_reports_csv(): void
    {
        Storage::fake('local');
        [$owner, $shop] = $this->setupShopOwner();

        // Dashboard should not show Manual Print or Active Demo / Trial Plan card
        $this->actingAs($owner)->get(route('shop.dashboard'))
            ->assertOk()
            ->assertDontSee('New Manual Print')
            ->assertDontSee('Active Demo / Trial Plan');

        // Add two printers
        $this->actingAs($owner)->post(route('shop.printers.store'), [
            'name' => 'Epson EcoTank L3250',
            'supports_color' => 1,
            'supports_duplex' => 0,
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('shop.printers.store'), [
            'name' => 'HP LaserJet 1020',
            'supports_color' => 0,
            'supports_duplex' => 0,
        ])->assertRedirect();

        $firstPrinter = Printer::where('shop_id', $shop->id)->where('name', 'Epson EcoTank L3250')->firstOrFail();
        $secondPrinter = Printer::where('shop_id', $shop->id)->where('name', 'HP LaserJet 1020')->firstOrFail();
        $this->assertTrue((bool) $firstPrinter->is_default);

        // Create order + queued print job
        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'order.pdf',
            'stored_path' => 'documents/order.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'file_hash' => hash('sha256', 'order'),
            'page_count' => 2,
            'status' => 'ready',
        ]);
        $order = Order::create([
            'order_number' => 'PKO-OPS-001',
            'shop_id' => $shop->id,
            'subtotal' => 10,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 10,
            'currency' => 'INR',
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $job = PrintJob::create([
            'job_uid' => 'PJ-OPS-001',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'printer_id' => $firstPrinter->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 2,
            'copies' => 1,
            'queued_at' => now(),
        ]);

        // Cancel & Retry job
        $this->actingAs($owner)->post(route('shop.jobs.cancel', $job))->assertRedirect();
        $this->assertEquals(PrintJob::STATUS_CANCELLED, $job->fresh()->status);

        $this->actingAs($owner)->post(route('shop.jobs.retry', $job))->assertRedirect();
        $this->assertEquals(PrintJob::STATUS_QUEUED, $job->fresh()->status);

        // Delete default printer -> promotes second printer to default & preserves job
        $this->actingAs($owner)->delete(route('shop.printers.destroy', $firstPrinter))->assertRedirect();
        $this->assertDatabaseMissing('printers', ['id' => $firstPrinter->id]);
        $this->assertTrue((bool) $secondPrinter->fresh()->is_default);
        $this->assertNull($job->fresh()->printer_id);

        // Reports & CSV export
        $this->actingAs($owner)->get(route('shop.reports.index'))->assertStatus(200);
        $this->actingAs($owner)->get(route('shop.reports.export'))
            ->assertStatus(200)
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Shop owner submits review -> appears dynamically on homepage
        $this->actingAs($owner)->post(route('shop.reviews.store'), [
            'reviewer_name' => 'Raju',
            'rating' => 5,
            'title' => 'Super smooth QR printing!',
            'comment' => 'Customers scan and pay in 10 seconds with zero counter crowding.',
        ])->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Super smooth QR printing!')
            ->assertSee($shop->name);
    }

    public function test_staff_cannot_access_kyc_or_pricing_and_customer_page_is_removed(): void
    {
        [$owner, $shop] = $this->setupShopOwner();

        $managerRole = Role::where('slug', Role::SHOP_MANAGER)->firstOrFail();
        $staff = User::factory()->create([
            'role_id' => $managerRole->id,
            'is_active' => true,
            'current_shop_id' => $shop->id,
        ]);
        ShopStaff::create([
            'shop_id' => $shop->id,
            'user_id' => $staff->id,
            'role_id' => $managerRole->id,
            'is_active' => true,
        ]);

        // Owner sees KYC, Pricing, Printers, Routing, Duplex, Share Review, but no Customers or Search Print Code
        $this->actingAs($owner)->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('Pricing &amp; Coupons', false)
            ->assertSee('Merchant KYC')
            ->assertSee('Settlements &amp; Payouts', false)
            ->assertSee('Printers &amp; Agents', false)
            ->assertSee('Smart Routing')
            ->assertSee('Smart Duplex')
            ->assertSee('Share Review')
            ->assertDontSee('Search Print Code')
            ->assertDontSee(url('/shop/customers'));

        // Staff does NOT see KYC, Settlements, Pricing/Coupons, Printers, Routing, Duplex, Share Review, Customers, or Search Print Code
        $this->actingAs($staff)->get(route('shop.dashboard'))
            ->assertOk()
            ->assertDontSee('Pricing &amp; Coupons', false)
            ->assertDontSee('Update Print Rates')
            ->assertDontSee('Merchant KYC')
            ->assertDontSee('Settlements &amp; Payouts', false)
            ->assertDontSee('Printers &amp; Agents', false)
            ->assertDontSee('Smart Routing')
            ->assertDontSee('Smart Duplex')
            ->assertDontSee('Share Review')
            ->assertDontSee('Search Print Code')
            ->assertDontSee(url('/shop/customers'));

        // Staff gets 403 on direct KYC, Settlements, Pricing, Printers, Routing, Duplex, and Reviews routes
        $this->actingAs($staff)->get(route('shop.pricing.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.merchant.onboarding'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.settlements.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.printers.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.routing.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.duplex.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('shop.reviews.index'))->assertForbidden();

        // Owner can toggle voice alert setting & live revenue endpoint serves real-time payload for owner and staff
        $this->actingAs($owner)->put(route('shop.payment-settings.update'), [
            'online_payment_enabled' => '1',
            'cash_payment_enabled' => '0',
            'payment_voice_alert_enabled' => '0',
            'timezone' => 'Asia/Kolkata',
        ])->assertRedirect();

        $this->actingAs($staff)->getJson(route('shop.revenue.live'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('shop_name', $shop->name)
            ->assertJsonPath('voice_alert_enabled', false)
            ->assertJsonStructure(['latest_online_id', 'summary', 'counts', 'recent']);

        $this->actingAs($owner)->put(route('shop.payment-settings.update'), [
            'online_payment_enabled' => '1',
            'cash_payment_enabled' => '0',
            'payment_voice_alert_enabled' => '1',
            'timezone' => 'Asia/Kolkata',
        ])->assertRedirect();

        $this->actingAs($owner)->getJson(route('shop.revenue.live'))
            ->assertOk()
            ->assertJsonPath('voice_alert_enabled', true);

        // Pending cash order appears in live payload & sidebar badge count
        $cashOrder = Order::create([
            'order_number' => 'PKO-CASH-LIVE-1',
            'print_code' => 'PK-998877',
            'shop_id' => $shop->id,
            'subtotal' => 15,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 15,
            'currency' => 'INR',
            'payment_mode' => Order::MODE_CASH,
            'payment_status' => 'pending',
            'approval_status' => Order::APPROVAL_PENDING,
            'print_authorized' => false,
            'status' => 'pending',
        ]);

        $this->actingAs($staff)->getJson(route('shop.revenue.live'))
            ->assertOk()
            ->assertJsonPath('counts.pending_cash_count', 1)
            ->assertJsonPath('counts.today_orders', 0)
            ->assertJsonPath('latest_pending_cash_id', $cashOrder->id)
            ->assertJsonPath('recent_pending_cash.0.print_code', 'PK-998877');

        // Failed or pending online order must NOT increment today_orders
        Order::create([
            'order_number' => 'PKO-ONL-FAIL-1',
            'shop_id' => $shop->id,
            'subtotal' => 20,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 20,
            'currency' => 'INR',
            'payment_mode' => Order::MODE_ONLINE,
            'payment_status' => 'failed',
            'status' => 'failed',
        ]);

        // Paid online order + approved cash order DO increment today_orders
        Order::create([
            'order_number' => 'PKO-ONL-PAID-1',
            'shop_id' => $shop->id,
            'subtotal' => 25,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 25,
            'currency' => 'INR',
            'payment_mode' => Order::MODE_ONLINE,
            'payment_status' => 'paid',
            'status' => 'paid',
        ]);

        $cashOrder->update([
            'approval_status' => Order::APPROVAL_APPROVED,
            'payment_status' => 'paid',
            'status' => 'paid',
        ]);

        $this->actingAs($staff)->getJson(route('shop.revenue.live'))
            ->assertOk()
            ->assertJsonPath('counts.today_orders', 2)
            ->assertJsonPath('counts.pending_cash_count', 0);

        $this->actingAs($staff)->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('sidebarPendingCashBadge');

        // Customer page and Search Print Code routes are removed for both owner and staff
        $this->actingAs($owner)->get('/shop/customers')->assertNotFound();
        $this->actingAs($staff)->get('/shop/customers')->assertNotFound();
        $this->actingAs($owner)->get('/shop/cash-orders/search')->assertNotFound();
        $this->actingAs($staff)->get('/shop/cash-orders/search')->assertNotFound();
    }

    public function test_shop_owner_can_create_edit_delete_pricing_rules_with_expanded_paper_sizes(): void
    {
        [$owner, $shop] = $this->setupShopOwner();

        $this->actingAs($owner)->get(route('shop.pricing.index'))
            ->assertOk()
            ->assertSee('A5')
            ->assertSee('4×6 Photo')
            ->assertSee('Passport Photo');

        // Create rule for new paper size 4x6
        $this->actingAs($owner)->post(route('shop.pricing.rule'), [
            'paper_size' => '4x6',
            'print_mode' => 'color',
            'print_side' => 'single',
            'price_per_side' => 15.00,
        ])->assertRedirect();

        $rule = PricingRule::where('shop_id', $shop->id)->where('paper_size', '4x6')->firstOrFail();
        $this->assertEquals(15.00, (float) $rule->price_per_side);

        // Edit rule
        $this->actingAs($owner)->put(route('shop.pricing.rule.update', $rule), [
            'paper_size' => '5x7',
            'print_mode' => 'color',
            'print_side' => 'single',
            'price_per_side' => 25.50,
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('pricing_rules', [
            'id' => $rule->id,
            'paper_size' => '5x7',
            'price_per_side' => 25.50,
        ]);

        // Cross-tenant edit/delete forbidden
        [$otherOwner] = $this->setupShopOwner();
        $this->actingAs($otherOwner)->put(route('shop.pricing.rule.update', $rule), [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'price_per_side' => 1.00,
        ])->assertForbidden();
        $this->actingAs($otherOwner)->delete(route('shop.pricing.rule.destroy', $rule))->assertForbidden();

        // Delete rule
        $this->actingAs($owner)->delete(route('shop.pricing.rule.destroy', $rule))->assertRedirect();
        $this->assertDatabaseMissing('pricing_rules', ['id' => $rule->id]);
    }

    public function test_shop_qr_poster_renders_template_with_dynamic_bold_shop_name_and_qr(): void
    {
        [$owner, $shop] = $this->setupShopOwner();
        $shop->update(['name' => 'Shree Balaji Digital Cyber Cafe & CSC Print Kendra']);

        $this->actingAs($owner)
            ->get(route('shop.qr.poster'))
            ->assertOk()
            ->assertSee('images/qr-poster-template.jpg')
            ->assertSee('210mm')
            ->assertSee('poster-shop-name-text', false)
            ->assertSee('Shree Balaji Digital Cyber Cafe &amp; CSC Print Kendra', false)
            ->assertSee('poster-qr-slot', false)
            ->assertSee('<svg', false)
            ->assertSee('downloadPosterBtn', false);
    }

    public function test_shop_owner_can_manage_passport_and_aadhar_pan_rates_from_pricing_page(): void
    {
        [$owner, $shop] = $this->setupShopOwner();

        $this->actingAs($owner)
            ->get(route('shop.pricing.index'))
            ->assertOk()
            ->assertSee('Passport Photo &amp; Aadhar / PAN Rates', false)
            ->assertSee('Save Passport &amp; ID Rates', false);

        $this->actingAs($owner)
            ->put(route('shop.pricing.special-rates'), [
                'passport_pricing_mode' => 'per_photo',
                'price_per_sheet_a4' => 40,
                'price_per_sheet_a3' => 80,
                'price_per_photo' => 8,
                'id_card_price' => 25,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $shop->refresh();
        $cfg = $shop->settings->effectivePassportConfig();
        $this->assertSame('per_photo', $cfg['pricing_mode']);
        $this->assertSame(40.0, (float) $cfg['price_per_sheet']['A4']);
        $this->assertSame(80.0, (float) $cfg['price_per_sheet']['A3']);
        $this->assertSame(8.0, (float) $cfg['price_per_photo']);
        $this->assertSame(25.0, (float) $cfg['id_card_price']);
        // Existing photo dimension defaults remain intact
        $this->assertSame(35.0, (float) $cfg['photo_width_mm']);
    }
}
