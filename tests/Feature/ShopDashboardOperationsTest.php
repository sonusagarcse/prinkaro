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

        // Dashboard redirects to Setup Guide until setup is complete, and neither shows Manual Print or Active Demo / Trial Plan card
        $this->actingAs($owner)->followingRedirects()->get(route('shop.dashboard'))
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

        // Owner sees simplified grouped sidebar and owner tabs, but no Customers or Search Print Code
        $this->actingAs($owner)->followingRedirects()->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('Pricing &amp; Coupons', false)
            ->assertSee('Printers &amp; Agent', false)
            ->assertSee('Payments &amp; Payouts', false)
            ->assertSee('Reports &amp; Reviews', false)
            ->assertDontSee('Search Print Code')
            ->assertDontSee(url('/shop/customers'));

        $this->actingAs($owner)->get(route('shop.payments.index'))
            ->assertOk()
            ->assertSee('Bank Payout KYC')
            ->assertSee('Settlements &amp; Payouts', false);

        $this->actingAs($owner)->get(route('shop.reports.index'))
            ->assertOk()
            ->assertSee('Share Review');

        // Staff does NOT see Pricing/Coupons, Printers/Agent, KYC, Settlements, Share Review, Customers, or Search Print Code
        $this->actingAs($staff)->get(route('shop.dashboard'))
            ->assertOk()
            ->assertDontSee('Pricing &amp; Coupons', false)
            ->assertDontSee('Update Print Rates')
            ->assertDontSee('Printers &amp; Agent', false)
            ->assertDontSee('Bank Payout KYC')
            ->assertDontSee('Settlements &amp; Payouts', false)
            ->assertDontSee('Share Review')
            ->assertDontSee('Search Print Code')
            ->assertDontSee(url('/shop/customers'));

        $this->actingAs($staff)->get(route('shop.payments.index'))
            ->assertOk()
            ->assertDontSee('Bank Payout KYC')
            ->assertDontSee('Settlements &amp; Payouts', false);

        $this->actingAs($staff)->get(route('shop.reports.index'))
            ->assertOk()
            ->assertDontSee('Share Review');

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

    public function test_shop_can_configure_bulk_min_pages_slabs_and_calculate_flat_bulk_rate(): void
    {
        [$owner, $shop] = $this->setupShopOwner();

        // Save Normal (₹3.00) + multiple bulk slabs (10+ => ₹2.00, 20+ => ₹1.00) in ONE grouped form submit
        $this->actingAs($owner)->post(route('shop.pricing.rule'), [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'min_pages' => 1,
            'price_per_side' => 3.00,
            'sync_bulk_tiers' => '1',
            'bulk_tiers' => [
                ['min_pages' => 10, 'price_per_side' => 2.00],
                ['min_pages' => 20, 'price_per_side' => 1.00],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('pricing_rules', ['shop_id' => $shop->id, 'paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'min_pages' => 1, 'price_per_side' => 3.00]);
        $this->assertDatabaseHas('pricing_rules', ['shop_id' => $shop->id, 'paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'min_pages' => 10, 'price_per_side' => 2.00]);
        $this->assertDatabaseHas('pricing_rules', ['shop_id' => $shop->id, 'paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'min_pages' => 20, 'price_per_side' => 1.00]);

        // Pricing page shows grouped row with Add Bulk Slab, Edit Slabs, and both slab badges
        $this->actingAs($owner)->get(route('shop.pricing.index'))
            ->assertOk()
            ->assertSee('Add Bulk Slab')
            ->assertSee('Edit Slabs')
            ->assertSee('10+')
            ->assertSee('20+');

        $doc = \App\Models\Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'notes.pdf',
            'stored_path' => 'private/test/notes.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'page_count' => 5,
            'file_hash' => hash('sha256', 'notes-bulk'),
            'status' => 'uploaded',
        ]);

        // 5 sides -> ₹3/side (₹15) + next tip 10+ -> ₹2
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertOk()
            ->assertJsonPath('data.unit_price', 3)
            ->assertJsonPath('data.applied_min_pages', 1)
            ->assertJsonPath('data.next_bulk_tier.min_pages', 10)
            ->assertJsonPath('data.next_bulk_tier.price_per_side', 2)
            ->assertJsonPath('data.total_amount', 15);

        // 15 sides -> ₹2/side (₹30) + next tip 20+ -> ₹1
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 3,
        ])->assertOk()
            ->assertJsonPath('data.unit_price', 2)
            ->assertJsonPath('data.applied_min_pages', 10)
            ->assertJsonPath('data.next_bulk_tier.min_pages', 20)
            ->assertJsonPath('data.next_bulk_tier.price_per_side', 1)
            ->assertJsonPath('data.total_amount', 30);

        // 25 sides -> ₹1/side (₹25) + no higher slab
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 5,
        ])->assertOk()
            ->assertJsonPath('data.unit_price', 1)
            ->assertJsonPath('data.applied_min_pages', 20)
            ->assertJsonPath('data.next_bulk_tier', null)
            ->assertJsonPath('data.total_amount', 25);

        // Remove 20+ slab -> 25 sides stays cleanly on 10+ slab (₹2/side = ₹50)
        $this->actingAs($owner)->post(route('shop.pricing.rule'), [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'min_pages' => 1,
            'price_per_side' => 3.00,
            'sync_bulk_tiers' => '1',
            'bulk_tiers' => [
                ['min_pages' => 10, 'price_per_side' => 2.00],
            ],
        ])->assertRedirect();

        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 5,
        ])->assertOk()
            ->assertJsonPath('data.unit_price', 2)
            ->assertJsonPath('data.applied_min_pages', 10)
            ->assertJsonPath('data.next_bulk_tier', null)
            ->assertJsonPath('data.total_amount', 50);
    }

    public function test_shop_qr_poster_renders_template_with_dynamic_bold_shop_name_and_qr(): void
    {
        [$owner, $shop] = $this->setupShopOwner();
        $shop->update(['name' => 'Shree Balaji Digital Cyber Cafe & CSC Print Kendra']);

        $this->actingAs($owner)
            ->get(route('shop.qr.index'))
            ->assertOk()
            ->assertSee('Classic Counter Poster')
            ->assertSee('Hindi Story Poster')
            ->assertSee(route('shop.qr.poster', ['template' => 'hindi_story']), false);

        $this->actingAs($owner)
            ->get(route('shop.qr.poster'))
            ->assertOk()
            ->assertSee('images/qr-poster-template.jpg')
            ->assertSee('210mm')
            ->assertSee('poster-shop-name-text', false)
            ->assertSee('Shree Balaji Digital Cyber Cafe &amp; CSC Print Kendra', false)
            ->assertSee('poster-qr-slot', false)
            ->assertSee('47.72%')
            ->assertSee('41.94%')
            ->assertSee('<svg', false)
            ->assertSee('downloadPosterBtn', false);

        $this->actingAs($owner)
            ->get(route('shop.qr.poster', ['template' => 'hindi_story']))
            ->assertOk()
            ->assertSee('images/qr-poster-hindi-story.jpg')
            ->assertSee('50.76%')
            ->assertSee('55.52%')
            ->assertSee('70.31%')
            ->assertSee('Shree Balaji Digital Cyber Cafe &amp; CSC Print Kendra', false)
            ->assertSee('<svg', false);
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

        // Leaving ID Sheet blank applies normal A4 B/W or Color rate on id_card calculation
        $this->actingAs($owner)
            ->put(route('shop.pricing.special-rates'), [
                'passport_pricing_mode' => 'per_sheet',
                'price_per_sheet_a4' => 30,
                'price_per_photo' => 5,
                'id_card_price' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'aadhar.jpg',
            'stored_path' => 'private/aadhar.jpg',
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 500,
            'file_hash' => hash('sha256', 'aadhar'),
            'page_count' => 1,
        ]);
        $pricingSvc = app(\App\Services\PricingService::class);
        $bwIdCalc = $pricingSvc->calculate($shop->fresh(), $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'print_category' => 'id_card',
            'copies' => 1,
        ]);
        $colorIdCalc = $pricingSvc->calculate($shop->fresh(), $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'id_card',
            'copies' => 1,
        ]);
        $this->assertSame(2.0, (float) $bwIdCalc['total_amount']);
        $this->assertSame(10.0, (float) $colorIdCalc['total_amount']);

        // Passport Bulk Slabs (Per Photo: 12+ photos -> ₹4/photo, 24+ -> ₹3/photo)
        $this->actingAs($owner)
            ->put(route('shop.pricing.special-rates'), [
                'passport_pricing_mode' => 'per_photo',
                'price_per_sheet_a4' => 30,
                'price_per_photo' => 5,
                'passport_bulk_tiers' => [
                    ['min_qty' => 12, 'price' => 4],
                    ['min_qty' => 24, 'price' => 3],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $p6 = $pricingSvc->calculate($shop->fresh(), $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'passport_photo',
            'photo_count_per_sheet' => 6,
            'copies' => 1,
        ]);
        $p12 = $pricingSvc->calculate($shop->fresh(), $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'passport_photo',
            'photo_count_per_sheet' => 12,
            'copies' => 1,
        ]);
        $p24 = $pricingSvc->calculate($shop->fresh(), $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'passport_photo',
            'photo_count_per_sheet' => 24,
            'copies' => 1,
        ]);
        $this->assertSame(30.0, (float) $p6['total_amount']);
        $this->assertSame(48.0, (float) $p12['total_amount']);
        $this->assertSame(72.0, (float) $p24['total_amount']);
    }

    public function test_shop_owner_can_reset_password_after_verifying_shop_email_otp(): void
    {
        [$owner, $shop] = $this->setupShopOwner();
        $shop->update(['email' => 'shopdesk@example.com']);

        \Illuminate\Support\Facades\Mail::fake();

        $this->actingAs($owner)
            ->get(route('shop.profile.edit'))
            ->assertOk()
            ->assertSee('Reset Password (Email OTP Verification)')
            ->assertSee('shopdesk@example.com');

        $this->actingAs($owner)
            ->postJson(route('shop.profile.password.send-otp'))
            ->assertOk()
            ->assertJsonPath('email', 'shopdesk@example.com');

        $sentOtp = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SystemNotificationMail::class, function ($mail) use (&$sentOtp) {
            $sentOtp = $mail->details['Verification OTP'] ?? null;

            return $mail->hasTo('shopdesk@example.com') && is_string($sentOtp) && strlen($sentOtp) === 6;
        });

        $this->assertNotNull($sentOtp);

        // Wrong OTP is rejected at verify step and password form stays blocked
        $wrongOtp = $sentOtp === '000000' ? '111111' : '000000';
        $this->actingAs($owner)
            ->postJson(route('shop.profile.password.verify-otp'), ['otp' => $wrongOtp])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->put(route('shop.profile.password.update'), [
                'password' => 'NewSecret@123',
                'password_confirmation' => 'NewSecret@123',
            ])
            ->assertSessionHasErrors('otp');

        $owner->refresh();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('NewSecret@123', $owner->password));

        // Verify valid OTP first -> opens new password fields
        $this->actingAs($owner)
            ->postJson(route('shop.profile.password.verify-otp'), ['otp' => $sentOtp])
            ->assertOk()
            ->assertJsonPath('verified', true);

        $this->actingAs($owner)
            ->get(route('shop.profile.edit'))
            ->assertOk()
            ->assertSee('id="shopNewPasswordStep" class=""', false);

        // Now submit new password without needing to re-enter OTP
        $this->actingAs($owner)
            ->put(route('shop.profile.password.update'), [
                'password' => 'NewSecret@123',
                'password_confirmation' => 'NewSecret@123',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $owner->refresh();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewSecret@123', $owner->password));
    }

    public function test_shop_profile_locks_email_and_help_support_shows_admin_whatsapp_and_faqs(): void
    {
        [$owner, $shop] = $this->setupShopOwner();
        $shop->update(['email' => 'locked@shop.in']);

        $this->actingAs($owner)
            ->get(route('shop.profile.edit'))
            ->assertOk()
            ->assertSee('readonly disabled', false)
            ->assertSee('Email is locked and cannot be changed.')
            ->assertSee('Payment &amp; Checkout Settings', false)
            ->assertSee('Cash Payment at Counter')
            ->assertSee(route('shop.payment-settings.update'));

        $this->actingAs($owner)
            ->put(route('shop.profile.update'), [
                'name' => 'Updated Shop Name',
                'mobile' => '9876543210',
                'email' => 'hacker@other.com',
                'address' => 'Main Road',
                'city' => 'Gaya',
                'district' => 'Gaya',
                'state' => 'Bihar',
                'pin_code' => '823001',
                'max_file_size_mb' => 25,
                'minimum_order_amount' => 10,
                'tax_percentage' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $shop->refresh();
        $this->assertSame('Updated Shop Name', $shop->name);
        $this->assertSame('locked@shop.in', $shop->email);

        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->first();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $this->actingAs($admin)
            ->put(route('admin.settings.shop-support.update'), [
                'whatsapp_number' => '+91 99887 76655',
                'whatsapp_message' => 'Need urgent printer help',
                'faqs' => [
                    [
                        'question' => 'How to restart Print Agent?',
                        'answer' => 'Right click the tray icon and choose Restart Agent.',
                    ],
                    [
                        'question' => 'Where to find license key?',
                        'answer' => 'Open License & Devices from the left sidebar.',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->get(route('shop.help-support'))
            ->assertOk()
            ->assertSee('Help &amp; Support', false)
            ->assertSee('+91 99887 76655')
            ->assertSee('https://wa.me/919988776655?text=Need%20urgent%20printer%20help', false)
            ->assertSee('How to restart Print Agent?')
            ->assertSee('Right click the tray icon and choose Restart Agent.')
            ->assertSee('Where to find license key?');
    }

    public function test_simplified_shop_dashboard_checklist_and_grouped_section_tabs_render(): void
    {
        [$owner, $shop] = $this->setupShopOwner();

        // Incomplete setup auto-redirects dashboard to Setup Guide & sidebar does not include Setup Guide link
        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertRedirect(route('shop.setup-guide'));

        $this->actingAs($owner)
            ->followingRedirects()
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertDontSee('<span>Setup Guide</span>', false)
            ->assertSee('<span>Cash Orders</span>', false)
            ->assertSee('<span>Print Queue</span>', false)
            ->assertSee('Printers &amp; Agent', false)
            ->assertSee('Payments &amp; Payouts', false)
            ->assertSee('Plan, License &amp; Staff', false);

        $this->actingAs($owner)
            ->get(route('shop.setup-guide'))
            ->assertOk()
            ->assertSee('Step 1: Activate Your Free Demo or Plan')
            ->assertSee('Step 2: Install &amp; Activate Windows Print Agent on Shop PC', false)
            ->assertSee('Step 3: Check Your Connected Printers')
            ->assertSee('Step 4: Set Print Rates &amp; Payment Options', false)
            ->assertSee('Step 5: Print Your Shop QR Poster &amp; Test an Order', false);

        // Grouped sub-pages show horizontal section tab bar
        $this->actingAs($owner)
            ->get(route('shop.printers.index'))
            ->assertOk()
            ->assertSee('Auto Routing (Advanced)')
            ->assertSee('Duplex Calibration (Advanced)');

        // Duplex calibration shows only active (is_enabled=true) printers, hiding disabled/hidden ones
        Printer::create(['shop_id' => $shop->id, 'name' => 'Active Canon LBP', 'status' => 'online', 'is_enabled' => true]);
        Printer::create(['shop_id' => $shop->id, 'name' => 'Hidden Virtual PDF', 'status' => 'online', 'is_enabled' => false]);
        $this->actingAs($owner)
            ->get(route('shop.duplex.index'))
            ->assertOk()
            ->assertSee('Active Canon LBP')
            ->assertDontSee('Hidden Virtual PDF');

        $this->actingAs($owner)
            ->get(route('shop.payments.index'))
            ->assertOk()
            ->assertSee('Settlements &amp; Payouts', false)
            ->assertSee('Bank Payout KYC')
            ->assertDontSee(route('shop.payment-settings.edit'));

        // Complete setup hides setup banner completely from dashboard
        $this->seed(\Database\Seeders\LicensePlanSeeder::class);
        $plan = \App\Models\LicensePlan::where('slug', 'starter')->firstOrFail();
        app(\App\Services\LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        Printer::create(['shop_id' => $shop->id, 'name' => 'HP 1020', 'status' => 'online', 'is_enabled' => true]);
        app(\App\Services\PricingService::class)->ensureDefaultRules($shop);

        // Before any agent has ever been installed/registered, Dashboard still redirects to Setup Guide
        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertRedirect(route('shop.setup-guide'));

        // Stale PrintAgent row (installed earlier, currently offline) keeps Agent pill Offline
        // while keeping Setup Guide hidden once shop has already been set up
        \App\Models\PrintAgent::create([
            'shop_id' => $shop->id,
            'name' => 'Stale Old PC',
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now()->subMinutes(30),
        ]);

        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('Agent: Offline')
            ->assertDontSee('Open Complete Setup Guide')
            ->assertDontSee('New Shop Setup:');

        // Fresh heartbeat PrintAgent counts as 1 Online
        \App\Models\PrintAgent::create([
            'shop_id' => $shop->id,
            'name' => 'Main PC',
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('Agent: 1 Online')
            ->assertDontSee('Open Complete Setup Guide');
    }
}
