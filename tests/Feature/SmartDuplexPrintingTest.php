<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DuplexJob;
use App\Models\DuplexProfile;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DuplexJobService;
use App\Services\LicenseService;
use App\Services\PricingService;
use App\Services\SmartPrinterRoutingService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SmartDuplexPrintingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createShopContext(string $name = 'Duplex Cafe', bool $autoDuplex = false): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => $name,
            'mobile' => '98' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly');
        $deviceUid = 'UID-' . uniqid();
        $act = $licenseService->activateDevice($issued['plain_key'], $deviceUid, 'Shop-PC');
        $device = $act['device'];
        $headers = [
            'X-Device-UID' => $deviceUid,
            'X-Device-Token' => $act['device_token'],
        ];

        $agent = PrintAgent::create([
            'shop_id' => $shop->id,
            'license_device_id' => $device->id,
            'name' => 'Shop-PC',
            'version' => '1.0.1',
            'status' => PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        $printer = Printer::create([
            'shop_id' => $shop->id,
            'print_agent_id' => $agent->id,
            'name' => 'HP LaserJet M1005',
            'status' => 'online',
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $printer->id,
            'supports_color' => false,
            'supports_duplex' => $autoDuplex,
            'supported_paper_sizes' => ['A4'],
        ]);

        return compact('owner', 'shop', 'device', 'headers', 'agent', 'printer');
    }

    public function test_uncalibrated_manual_duplex_printer_is_ineligible_until_operator_verifies_calibration(): void
    {
        $ctx = $this->createShopContext('Calib Test Shop', false);
        /** @var Shop $shop */
        $shop = $ctx['shop'];
        /** @var Printer $printer */
        $printer = $ctx['printer'];

        // Enable manual duplex without calibration -> still ineligible for double-sided routing
        DuplexProfile::create([
            'printer_id' => $printer->id,
            'shop_id' => $shop->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'manual_duplex_enabled' => true,
            'calibration_status' => DuplexProfile::CAL_NOT_CALIBRATED,
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'calib.pdf',
            'stored_path' => 'documents/calib.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 2048,
            'file_hash' => hash('sha256', 'calib'),
            'page_count' => 4,
        ]);
        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-CAL-1',
            'subtotal' => 10,
            'total_amount' => 10,
            'payment_status' => 'paid',
            'order_status' => 'ready_to_print',
        ]);
        $pj = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'JOB-CAL-1',
            'status' => PrintJob::STATUS_QUEUED,
            'copies' => 1,
            'configuration' => ['print_mode' => 'bw', 'print_side' => 'double', 'paper_size' => 'A4'],
        ]);

        $routing = app(SmartPrinterRoutingService::class);
        $this->assertNull($routing->routeJob($pj));

        // Operator verifies calibration from Shop Dashboard
        $this->actingAs($ctx['owner'])
            ->post(route('shop.duplex.calibration.verify', $printer), [
                'outcome' => 'success',
                'even_page_order' => 'reverse',
            ])
            ->assertRedirect();

        $printer->refresh();
        $this->assertEquals(DuplexProfile::CAL_SUCCESSFUL, $printer->duplexProfile->calibration_status);
        $this->assertNotNull($printer->duplexProfile->calibration_verified_at);
        $assigned = $routing->routeJob($pj->fresh());
        $this->assertNotNull($assigned);
        $this->assertEquals($printer->id, $assigned->id);
    }

    public function test_two_pass_manual_duplex_lifecycle_and_pass2_retry_without_repeating_pass1(): void
    {
        $ctx = $this->createShopContext('TwoPass Cafe', false);
        /** @var Shop $shop */
        $shop = $ctx['shop'];
        /** @var Printer $printer */
        $printer = $ctx['printer'];

        DuplexProfile::create([
            'printer_id' => $printer->id,
            'shop_id' => $shop->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'manual_duplex_enabled' => true,
            'calibration_status' => DuplexProfile::CAL_SUCCESSFUL,
            'even_page_order' => 'reverse',
            'calibration_verified_at' => now(),
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'notes_7pages.pdf',
            'stored_path' => 'documents/notes_7pages.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 20480,
            'file_hash' => hash('sha256', 'dummy'),
            'page_count' => 7,
        ]);

        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-DUP-1001',
            'subtotal' => 14,
            'total_amount' => 14,
            'payment_status' => 'paid',
            'order_status' => 'ready_to_print',
        ]);

        $printJob = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'JOB-DUP-7P',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 7,
            'copies' => 1,
            'configuration' => ['print_mode' => 'bw', 'print_side' => 'double', 'paper_size' => 'A4'],
        ]);

        app(SmartPrinterRoutingService::class)->routeJob($printJob);
        $duplexJob = DuplexJob::where('print_job_id', $printJob->id)->firstOrFail();

        $this->assertEquals(DuplexProfile::MODE_MANUAL, $duplexJob->duplex_mode);
        $this->assertEquals(7, $duplexJob->total_pages);
        $this->assertEquals(4, $duplexJob->total_sheets);

        $headers = $ctx['headers'];

        // Agent fetches duplex jobs with odd/even page lists
        $this->getJson('/api/v1/agent/duplex-jobs', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.id', $duplexJob->id)
            ->assertJsonPath('data.0.odd_pages', [1, 3, 5, 7])
            ->assertJsonPath('data.0.even_pages', [6, 4, 2]);

        // Attempting Pass 2 before operator confirmation must fail (422)
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/status", [
            'pass_number' => 2,
            'status' => 'printing',
        ], $headers)->assertStatus(422);

        // Pass 1 printing -> submitted -> WAITING_FOR_PAPER_REINSERTION
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/status", ['pass_number' => 1, 'status' => 'printing'], $headers)->assertOk();
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/status", ['pass_number' => 1, 'status' => 'submitted'], $headers)
            ->assertOk()
            ->assertJsonPath('data.stage', DuplexJob::STAGE_WAITING_REINSERTION);

        // Operator confirms paper reinserted
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/confirm-reinsertion", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.stage', DuplexJob::STAGE_SECOND_PASS_READY)
            ->assertJsonPath('data.operator_confirmation', true);

        // Pass 2 fails (e.g. paper jam) -> Pass 1 status MUST remain 'submitted'
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/status", [
            'pass_number' => 2,
            'status' => 'failed',
            'error_message' => 'Paper jam on pass 2',
        ], $headers)->assertOk();

        $duplexJob->refresh();
        $this->assertEquals(DuplexJob::STAGE_FIRST_PASS_SUBMITTED, $duplexJob->first_pass_status);
        $this->assertEquals(DuplexJob::STAGE_FAILED, $duplexJob->second_pass_status);
        $this->assertEquals(DuplexJob::STAGE_MANUAL_REVIEW, $duplexJob->current_stage);

        // Shop owner retries Pass 2 only -> stage becomes SECOND_PASS_READY, Pass 1 stays FIRST_PASS_SUBMITTED
        $this->actingAs($ctx['owner'])
            ->post(route('shop.duplex.jobs.retry-pass2', $duplexJob))
            ->assertRedirect();

        $duplexJob->refresh();
        $this->assertEquals(DuplexJob::STAGE_SECOND_PASS_READY, $duplexJob->current_stage);
        $this->assertEquals(DuplexJob::STAGE_FIRST_PASS_SUBMITTED, $duplexJob->first_pass_status);

        // Agent completes Pass 2
        $this->postJson("/api/v1/agent/duplex-jobs/{$duplexJob->id}/status", ['pass_number' => 2, 'status' => 'completed'], $headers)
            ->assertOk()
            ->assertJsonPath('data.stage', DuplexJob::STAGE_COMPLETED);
    }

    public function test_manual_duplex_pricing_and_customer_portal_availability(): void
    {
        $ctx = $this->createShopContext('Portal Duplex', false);
        /** @var Shop $shop */
        $shop = $ctx['shop'];
        /** @var Printer $printer */
        $printer = $ctx['printer'];

        // Initially unavailable on customer portal
        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('Double-Side Printing Unavailable');

        // Enable & calibrate Manual Duplex with Rs 3 handling fee
        DuplexProfile::create([
            'printer_id' => $printer->id,
            'shop_id' => $shop->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'manual_duplex_enabled' => true,
            'calibration_status' => DuplexProfile::CAL_SUCCESSFUL,
            'manual_handling_charge' => 3.00,
            'calibration_verified_at' => now(),
        ]);

        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('Manual Duplex')
            ->assertDontSee('HP LaserJet M1005'); // never expose internal printer name

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'pricing_6p.pdf',
            'stored_path' => 'documents/pricing_6p.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 4096,
            'file_hash' => hash('sha256', 'pricing_6p'),
            'page_count' => 6,
        ]);

        $pricing = app(PricingService::class);
        $calc = $pricing->calculate($shop, $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'double',
            'copies' => 1,
        ]);

        $this->assertEquals(round((6 * $calc['unit_price']) + 3.00, 2), $calc['subtotal']);
        $this->assertEquals(3, $calc['sheets_count']);
        $this->assertGreaterThan(0, $calc['total_amount']);
    }

    public function test_cross_tenant_duplex_isolation(): void
    {
        $ctxA = $this->createShopContext('Shop A', false);
        $ctxB = $this->createShopContext('Shop B', false);

        $doc = Document::create([
            'shop_id' => $ctxA['shop']->id,
            'original_name' => 'secret.pdf',
            'stored_path' => 'documents/secret.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'secret'),
            'page_count' => 4,
        ]);
        $order = Order::create([
            'shop_id' => $ctxA['shop']->id,
            'order_number' => 'PK-ISO-1',
            'subtotal' => 10,
            'total_amount' => 10,
            'payment_status' => 'paid',
            'order_status' => 'ready_to_print',
        ]);
        $pj = PrintJob::create([
            'shop_id' => $ctxA['shop']->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'printer_id' => $ctxA['printer']->id,
            'job_uid' => 'JOB-ISO-1',
            'status' => PrintJob::STATUS_QUEUED,
            'copies' => 1,
            'configuration' => ['print_mode' => 'bw', 'print_side' => 'double'],
        ]);
        $dj = DuplexJob::create([
            'print_job_id' => $pj->id,
            'shop_id' => $ctxA['shop']->id,
            'printer_id' => $ctxA['printer']->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'total_pages' => 4,
            'total_sheets' => 2,
            'first_pass_status' => DuplexJob::STAGE_FIRST_PASS_SUBMITTED,
            'second_pass_status' => DuplexJob::STAGE_WAITING_REINSERTION,
            'current_stage' => DuplexJob::STAGE_WAITING_REINSERTION,
        ]);

        // Shop B device cannot confirm Shop A duplex job
        $this->postJson("/api/v1/agent/duplex-jobs/{$dj->id}/confirm-reinsertion", [], $ctxB['headers'])->assertStatus(403);

        // Shop B owner cannot save Shop A printer profile
        $this->actingAs($ctxB['owner'])
            ->post(route('shop.duplex.calibration.verify', $ctxA['printer']), ['outcome' => 'success'])
            ->assertStatus(403);
    }

    public function test_long_edge_and_short_edge_duplex_settings_and_resolutions_persist_end_to_end(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('documents/calendar.pdf', '%PDF-1.4 test');

        $ctx = $this->createShopContext('Long Short Edge Cafe', false);
        $ctx['printer']->capabilities()->update(['supports_duplex' => false]);

        DuplexProfile::create([
            'shop_id' => $ctx['shop']->id,
            'printer_id' => $ctx['printer']->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'manual_duplex_enabled' => true,
            'calibration_status' => DuplexProfile::CAL_SUCCESSFUL,
            'calibration_verified_at' => now(),
        ]);

        \App\Models\ShopSetting::updateOrCreate(
            ['shop_id' => $ctx['shop']->id],
            ['cash_payment_enabled' => true]
        );

        // 1. Agent connect syncs supported_resolutions and max_dpi
        $this->postJson('/api/v1/agent/connect', [
            'device_uid' => $ctx['device']->device_uid,
            'agent_name' => 'Shop-PC',
            'version' => '1.0.1',
            'printers' => [[
                'name' => $ctx['printer']->name,
                'supports_color' => false,
                'supports_duplex' => false,
                'supported_paper_sizes' => ['A4', 'A5'],
                'supported_resolutions' => ['600x600', '1200x1200'],
                'max_dpi' => 1200,
                'status' => 'online',
            ]],
        ], $ctx['headers'])->assertOk();

        $this->assertSame(['600x600', '1200x1200'], $ctx['printer']->capabilities()->first()->supported_resolutions);
        $this->assertSame(1200, $ctx['printer']->capabilities()->first()->max_dpi);

        // 2. Customer portal shows simplified Print Sides & Advanced Flip options
        $this->get(route('customer.portal', $ctx['shop']->slug))
            ->assertOk()
            ->assertSee('Flip on Long Edge – Book Style')
            ->assertSee('Flip on Short Edge – Calendar Style');

        // 3. Cash order with double_short + page_range 1-3 saves snapshot & shows on shopkeeper review
        $doc = Document::create([
            'shop_id' => $ctx['shop']->id,
            'original_name' => 'calendar.pdf',
            'stored_path' => 'documents/calendar.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'cal'),
            'page_count' => 6,
            'status' => 'ready',
        ]);

        $orderResp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'double_short',
            'page_range' => '1-3',
            'copies' => 2,
            'payment_mode' => 'cash',
        ])->assertCreated();

        $order = Order::where('order_number', $orderResp->json('data.order_number'))->firstOrFail();
        $setting = $order->items()->first()->settings;
        $this->assertSame('double', $setting->print_side);
        $this->assertSame('short_edge', $setting->duplex_edge);
        $this->assertSame('1-3', $setting->page_range);

        // Shopkeeper review shows Short Edge, Page Range, Physical Sheets, and Manual Duplex warning
        $this->actingAs($ctx['owner'])
            ->get(route('shop.cash-orders.show', $order))
            ->assertOk()
            ->assertSee('Double Side – Short Edge (Calendar)')
            ->assertSee('1-3')
            ->assertSee('Manual Duplex Required');

        // Approve cash -> PrintJob.configuration preserves duplex_edge = short_edge
        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertRedirect();

        $job = PrintJob::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('double', $job->configuration['print_side']);
        $this->assertSame('short_edge', $job->configuration['duplex_edge']);
        $this->assertSame('1-3', $job->configuration['page_range']);
    }

    public function test_manual_duplex_job_excluded_from_standard_agent_poll_and_auto_duplex_syncs_status(): void
    {
        $ctx = $this->createShopContext('Poll Filter Shop', false);
        /** @var Shop $shop */
        $shop = $ctx['shop'];
        /** @var Printer $manualPrinter */
        $manualPrinter = $ctx['printer'];
        $headers = $ctx['headers'];

        DuplexProfile::create([
            'printer_id' => $manualPrinter->id,
            'shop_id' => $shop->id,
            'duplex_mode' => DuplexProfile::MODE_MANUAL,
            'manual_duplex_enabled' => true,
            'calibration_status' => DuplexProfile::CAL_SUCCESSFUL,
            'even_page_order' => 'reverse',
            'calibration_verified_at' => now(),
        ]);

        // Second printer in the same shop supports automatic duplex + color
        $autoPrinter = Printer::create([
            'shop_id' => $shop->id,
            'print_agent_id' => $ctx['agent']->id,
            'name' => 'Brother HL-L2351DW',
            'status' => 'online',
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $autoPrinter->id,
            'supports_color' => true,
            'supports_bw' => true,
            'supports_duplex' => true,
            'supported_paper_sizes' => ['A4'],
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'handout.pdf',
            'stored_path' => 'documents/handout.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 4096,
            'file_hash' => hash('sha256', 'handout'),
            'page_count' => 5,
            'status' => 'ready',
        ]);

        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-POLL-100',
            'subtotal' => 20,
            'total_amount' => 20,
            'status' => 'paid',
            'payment_status' => 'paid',
            'order_status' => 'ready_to_print',
        ]);

        $manualPrintJob = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'printer_id' => $manualPrinter->id,
            'job_uid' => 'JOB-MAN-POLL',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 5,
            'copies' => 2,
            'configuration' => ['print_mode' => 'bw', 'print_side' => 'double', 'paper_size' => 'A4'],
        ]);

        /** @var DuplexJobService $duplexService */
        $duplexService = app(DuplexJobService::class);
        $manualDuplexJob = $duplexService->ensureDuplexJobForPrintJob($manualPrintJob, $manualPrinter);
        $this->assertNotNull($manualDuplexJob);
        $this->assertSame(DuplexProfile::MODE_MANUAL, $manualDuplexJob->duplex_mode);

        $autoPrintJob = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'printer_id' => $autoPrinter->id,
            'job_uid' => 'JOB-AUTO-POLL',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 5,
            'copies' => 1,
            'configuration' => ['print_mode' => 'color', 'print_side' => 'double', 'paper_size' => 'A4'],
        ]);
        $autoDuplexJob = $duplexService->ensureDuplexJobForPrintJob($autoPrintJob, $autoPrinter);
        $this->assertNotNull($autoDuplexJob);
        $this->assertSame(DuplexProfile::MODE_AUTO, $autoDuplexJob->duplex_mode);

        // Standard /api/v1/agent/jobs poll MUST exclude manual duplex job and include auto duplex job
        $pollResp = $this->getJson('/api/v1/agent/jobs', $headers)->assertOk();
        $returnedJobUids = collect($pollResp->json('data'))->pluck('job_uid')->all();
        $this->assertNotContains('JOB-MAN-POLL', $returnedJobUids);
        $this->assertContains('JOB-AUTO-POLL', $returnedJobUids);

        // /api/v1/agent/duplex-jobs poll MUST include the manual duplex job and expose copies
        $duplexPollResp = $this->getJson('/api/v1/agent/duplex-jobs', $headers)->assertOk();
        $duplexMatch = collect($duplexPollResp->json('data'))->firstWhere('id', $manualDuplexJob->id);
        $this->assertNotNull($duplexMatch);
        $this->assertSame(2, $duplexMatch['copies']);

        // Reporting COMPLETED on the auto PrintJob syncs linked auto DuplexJob stage to COMPLETED
        $this->postJson("/api/v1/agent/jobs/{$autoPrintJob->id}/status", [
            'status' => PrintJob::STATUS_COMPLETED,
        ], $headers)->assertOk();

        $autoDuplexJob->refresh();
        $this->assertSame(DuplexJob::STAGE_COMPLETED, $autoDuplexJob->first_pass_status);
        $this->assertSame(DuplexJob::STAGE_COMPLETED, $autoDuplexJob->current_stage);
    }

    public function test_pricing_rejects_color_double_side_when_only_bw_printer_supports_duplex(): void
    {
        $ctx = $this->createShopContext('Capability Split Shop', true);
        /** @var Shop $shop */
        $shop = $ctx['shop'];

        // $ctx['printer'] is B&W + Auto-Duplex. Add a Color printer WITHOUT duplex support.
        $colorSinglePrinter = Printer::create([
            'shop_id' => $shop->id,
            'print_agent_id' => $ctx['agent']->id,
            'name' => 'Epson Color Single',
            'status' => 'online',
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $colorSinglePrinter->id,
            'supports_color' => true,
            'supports_bw' => true,
            'supports_duplex' => false,
            'supported_paper_sizes' => ['A4'],
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'brochure.pdf',
            'stored_path' => 'documents/brochure.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 2048,
            'file_hash' => hash('sha256', 'brochure'),
            'page_count' => 4,
            'status' => 'ready',
        ]);

        // Color + Double-Side is rejected because no printer supports both color and duplex
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'double',
            'copies' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors(['print_side']);

        // B&W + Double-Side succeeds
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'double',
            'copies' => 1,
        ])->assertOk();
    }
}
