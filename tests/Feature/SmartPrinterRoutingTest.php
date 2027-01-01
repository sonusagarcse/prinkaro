<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\PrinterRoutingRule;
use App\Models\PrinterRoutingSetting;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\SmartPrinterRoutingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartPrinterRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createShopWithPrinters(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id, 'name' => 'Smart Print Hub', 'mobile' => '9876543299',
            'address' => 'Main Road', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        $agent = PrintAgent::create([
            'shop_id' => $shop->id, 'name' => 'PC-1', 'version' => '1.0.0',
            'status' => PrintAgent::STATUS_ONLINE, 'last_heartbeat_at' => now(),
        ]);

        $pA = Printer::create(['shop_id' => $shop->id, 'print_agent_id' => $agent->id, 'name' => 'Canon Color', 'status' => 'online', 'is_enabled' => true]);
        PrinterCapability::create(['printer_id' => $pA->id, 'supports_color' => true, 'supports_duplex' => true, 'supported_paper_sizes' => ['A4', 'A3']]);

        $pB = Printer::create(['shop_id' => $shop->id, 'print_agent_id' => $agent->id, 'name' => 'Epson Color', 'status' => 'online', 'is_enabled' => true]);
        PrinterCapability::create(['printer_id' => $pB->id, 'supports_color' => true, 'supports_duplex' => false, 'supported_paper_sizes' => ['A4']]);

        $pC = Printer::create(['shop_id' => $shop->id, 'print_agent_id' => $agent->id, 'name' => 'HP BW Laser', 'status' => 'online', 'is_enabled' => true]);
        PrinterCapability::create(['printer_id' => $pC->id, 'supports_color' => false, 'supports_duplex' => true, 'supported_paper_sizes' => ['A4']]);

        $doc = Document::create([
            'shop_id' => $shop->id, 'original_name' => 'doc.pdf', 'stored_path' => 'private/doc.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 100, 'file_hash' => hash('sha256', 'doc'), 'page_count' => 10,
        ]);

        return [$owner, $shop, $agent, $pA, $pB, $pC, $doc];
    }

    private function makeJob(Shop $shop, Document $doc, array $config, ?int $printerId = null, string $uid = null): PrintJob
    {
        $order = Order::create([
            'order_number' => 'PKO-' . uniqid(), 'shop_id' => $shop->id,
            'total_amount' => 20, 'status' => 'paid', 'payment_status' => 'paid',
        ]);

        return PrintJob::create([
            'job_uid' => $uid ?? 'PJ-' . uniqid(),
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'printer_id' => $printerId,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 10,
            'copies' => 1,
            'configuration' => $config,
        ]);
    }

    public function test_load_balancing_selects_lowest_workload_and_excludes_incompatible_printers(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);
        $settings = $service->getOrCreateSettings($shop);
        $settings->update(['routing_mode' => PrinterRoutingSetting::MODE_LOAD_BALANCE]);

        // Put 3 queued jobs on Printer A (Canon Color), 0 on Printer B (Epson Color)
        $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single'], $pA->id);
        $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single'], $pA->id);
        $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single'], $pA->id);

        // New Color job -> must pick Epson Color (pB), never HP BW Laser (pC) and not overloaded Canon (pA)
        $newJob = $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single']);
        $selected = $service->routeJob($newJob);

        $this->assertNotNull($selected);
        $this->assertEquals($pB->id, $selected->id);
        $this->assertDatabaseHas('printer_routing_history', [
            'print_job_id' => $newJob->id,
            'selected_printer_id' => $pB->id,
            'routing_mode' => 'load_balance',
        ]);
    }

    public function test_priority_routing_and_round_robin_distribution(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);
        $settings = $service->getOrCreateSettings($shop);

        // Priority mode: pB = priority 1, pA = priority 2
        $settings->update(['routing_mode' => PrinterRoutingSetting::MODE_PRIORITY]);
        PrinterRoutingRule::create(['shop_id' => $shop->id, 'service_type' => 'color', 'printer_id' => $pB->id, 'priority' => 1]);
        PrinterRoutingRule::create(['shop_id' => $shop->id, 'service_type' => 'color', 'printer_id' => $pA->id, 'priority' => 2]);

        $job1 = $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single']);
        $this->assertEquals($pB->id, $service->routeJob($job1)?->id);

        // B&W job prefers dedicated B&W printer (pC) over Color printers
        $bwJob = $this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']);
        $this->assertEquals($pC->id, $service->routeJob($bwJob)?->id);

        // Round Robin mode across dedicated B&W printer (pC) or when all printers are B&W-only
        $pA->capabilities->update(['supports_color' => false]);
        $pB->capabilities->update(['supports_color' => false]);
        $settings->update(['routing_mode' => PrinterRoutingSetting::MODE_ROUND_ROBIN]);
        $r1 = $service->routeJob($this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']));
        $r2 = $service->routeJob($this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']));
        $r3 = $service->routeJob($this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']));
        $r4 = $service->routeJob($this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']));

        $this->assertEquals([$pA->id, $pB->id, $pC->id, $pA->id], [$r1->id, $r2->id, $r3->id, $r4->id]);
    }

    public function test_automatic_fallback_skips_offline_printer_and_protects_spooler_submitted_jobs(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);
        $service->getOrCreateSettings($shop);

        $job = $this->makeJob($shop, $doc, ['print_mode' => 'color', 'paper_size' => 'A4', 'print_side' => 'single'], $pA->id);

        // pA goes offline before spooler -> fallback must assign pB and notify owner
        $pA->update(['status' => 'offline']);
        $fallbackPrinter = $service->reassignWithFallback($job, 'Printer A offline');

        $this->assertNotNull($fallbackPrinter);
        $this->assertEquals($pB->id, $fallbackPrinter->id);
        $this->assertDatabaseHas('printer_routing_history', ['print_job_id' => $job->id, 'fallback_used' => true]);
        $this->assertDatabaseHas('notifications', ['shop_id' => $shop->id, 'type' => 'routing.fallback_used']);

        // Once SUBMITTED_TO_SPOOLER, fallback MUST NOT reassign (prevent duplicate physical print)
        $job->update(['status' => PrintJob::STATUS_SUBMITTED_TO_SPOOLER]);
        $this->assertNull($service->reassignWithFallback($job->fresh(), 'Late check'));
    }

    public function test_stale_agent_heartbeat_excludes_printer_and_routing_ui_works(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);
        $service->getOrCreateSettings($shop);

        // Stale heartbeat (10 minutes ago) -> no eligible printers
        $agent->update(['last_heartbeat_at' => now()->subMinutes(10)]);
        $job = $this->makeJob($shop, $doc, ['print_mode' => 'bw', 'paper_size' => 'A4', 'print_side' => 'single']);
        $this->assertNull($service->routeJob($job));
        $this->assertDatabaseHas('notifications', ['shop_id' => $shop->id, 'type' => 'routing.no_compatible_printer']);

        // Routing UI & settings save
        $this->actingAs($owner)->get(route('shop.routing.index'))->assertStatus(200)->assertSee('Smart Printer Routing');
        $this->actingAs($owner)->put(route('shop.routing.settings'), [
            'routing_mode' => 'hybrid',
            'max_queue_length' => 15,
            'max_waiting_time' => 900,
            'busy_printer_handling' => 'fallback',
            'offline_printer_handling' => 'fallback',
            'load_balancing_enabled' => 1,
            'fallback_enabled' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('printer_routing_settings', ['shop_id' => $shop->id, 'max_queue_length' => 15]);
    }

    public function test_color_only_printer_mode_assignment_blocks_bw_and_routes_color(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Color Mode Shop',
            'mobile' => '9876543288',
            'address' => 'Main Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        \App\Models\ShopSetting::create(['shop_id' => $shop->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        $agent = PrintAgent::create([
            'shop_id' => $shop->id,
            'name' => 'PC-Color',
            'version' => '1.0.0',
            'status' => PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        $colorPrinter = Printer::create([
            'shop_id' => $shop->id,
            'print_agent_id' => $agent->id,
            'name' => 'Epson L3250 Photo',
            'status' => Printer::STATUS_ONLINE,
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $colorPrinter->id,
            'supports_color' => true,
            'supports_bw' => true,
            'supported_paper_sizes' => ['A4'],
        ]);

        // Set Epson printer to Color Only via Shop Printers UI endpoint
        $this->actingAs($owner)
            ->post(route('shop.printers.capabilities', $colorPrinter), [
                'mode_assignment' => 'color_only',
                'supports_duplex' => '0',
            ])
            ->assertRedirect();

        $caps = $colorPrinter->fresh()->capabilities;
        $this->assertTrue($caps->supports_color);
        $this->assertFalse($caps->supports_bw);
        $this->assertSame('color_only', $caps->modeAssignment());

        $this->actingAs($owner)
            ->get(route('shop.printers.index'))
            ->assertOk()
            ->assertSee('Color Only');

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'sample.pdf',
            'stored_path' => 'private/sample.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 100,
            'file_hash' => hash('sha256', 'c'),
            'page_count' => 1,
        ]);

        // Calculator rejects selecting Color Only printer for B&W print
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'printer_id' => $colorPrinter->id,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertStatus(422);

        // Smart router MUST NOT route a B&W job to a Color Only printer
        $order = Order::create([
            'order_number' => 'PK-C-1',
            'shop_id' => $shop->id,
            'subtotal' => 10,
            'total_amount' => 10,
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $bwJob = PrintJob::create([
            'job_uid' => 'PJ-BW-ONLY-CHECK',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 1,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single'],
        ]);

        $routing = app(SmartPrinterRoutingService::class);
        $this->assertNull($routing->routeJob($bwJob));

        // Color job routes directly to the Color Only printer
        $colorJob = PrintJob::create([
            'job_uid' => 'PJ-COLOR-ONLY-CHECK',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 1,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single'],
        ]);
        $routed = $routing->routeJob($colorJob);
        $this->assertSame($colorPrinter->id, $routed?->id);
    }

    public function test_dedicated_passport_printer_never_falls_back_to_other_printers(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Passport Lock Shop',
            'mobile' => '9111222334',
            'address' => 'Main Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        $passportPrinter = Printer::create([
            'shop_id' => $shop->id,
            'name' => 'Epson Passport (Copy 1)',
            'status' => Printer::STATUS_ONLINE,
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $passportPrinter->id,
            'supports_color' => true,
            'supports_bw' => false,
            'supports_duplex' => false,
            'supported_paper_sizes' => ['A4', '4x6'],
        ]);

        $otherColorPrinter = Printer::create([
            'shop_id' => $shop->id,
            'name' => 'Canon Color Normal',
            'status' => Printer::STATUS_ONLINE,
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $otherColorPrinter->id,
            'supports_color' => true,
            'supports_bw' => true,
            'supports_duplex' => false,
            'supported_paper_sizes' => ['A4', '4x6'],
        ]);

        $settings = \App\Models\ShopSetting::firstOrCreate(['shop_id' => $shop->id]);
        $pCfg = $settings->effectivePassportConfig();
        $pCfg['passport_printer_id'] = $passportPrinter->id;
        $settings->update(['passport_config' => $pCfg]);

        PrinterRoutingSetting::updateOrCreate(
            ['shop_id' => $shop->id],
            ['routing_mode' => PrinterRoutingSetting::MODE_HYBRID, 'fallback_enabled' => true]
        );

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'passport.png',
            'stored_name' => 'passport.png',
            'stored_path' => 'private/passport.png',
            'mime_type' => 'image/png',
            'file_size_bytes' => 100,
            'page_count' => 1,
            'file_hash' => hash('sha256', 'pp'),
            'status' => 'processed',
        ]);
        $order = Order::create([
            'order_number' => 'PK-PP-1',
            'shop_id' => $shop->id,
            'subtotal' => 20,
            'total_amount' => 20,
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);

        $routing = app(SmartPrinterRoutingService::class);
        $ppConfig = ['print_category' => 'passport_photo', 'paper_size' => '4x6', 'print_mode' => 'color', 'print_side' => 'single'];

        // 1. Online: routes strictly to dedicated passport printer even in hybrid mode
        $this->assertTrue($routing->hasCompatibleOnlinePrinter($shop, $ppConfig));
        $job = PrintJob::create([
            'job_uid' => 'PJ-PP-LOCK-1',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'printer_id' => $passportPrinter->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 1,
            'copies' => 1,
            'configuration' => $ppConfig,
        ]);
        $selected = $routing->routeJob($job);
        $this->assertSame($passportPrinter->id, $selected?->id);

        // 2. Offline: MUST NOT fall back to the other online color printer
        $passportPrinter->update(['status' => Printer::STATUS_OFFLINE]);
        $this->assertFalse($routing->hasCompatibleOnlinePrinter($shop, $ppConfig));

        $fallbackResult = $routing->reassignWithFallback($job->fresh(), 'Passport printer offline');
        $this->assertNull($fallbackResult);
        $this->assertSame($passportPrinter->id, $job->fresh()->printer_id);
        $this->assertTrue((bool) $job->fresh()->waiting_for_printer);

        // Fresh routing while offline also keeps job locked and waiting
        $job2 = PrintJob::create([
            'job_uid' => 'PJ-PP-LOCK-2',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 1,
            'copies' => 1,
            'configuration' => $ppConfig,
        ]);
        $this->assertNull($routing->routeJob($job2));
        $this->assertSame($passportPrinter->id, $job2->fresh()->printer_id);
        $this->assertTrue((bool) $job2->fresh()->waiting_for_printer);
    }

    public function test_exclusive_passport_printer_blocks_normal_color_jobs_while_non_exclusive_allows_them(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);

        $settings = $shop->settings()->firstOrCreate(['shop_id' => $shop->id]);
        $cfg = $settings->effectivePassportConfig();
        $cfg['passport_printer_id'] = $pA->id;
        $cfg['passport_printer_exclusive'] = false;
        $settings->update(['passport_config' => $cfg]);

        $normalColorCfg = ['print_category' => 'pdf', 'paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single'];

        // Non-exclusive (default): normal color can still use passport printer $pA
        $this->assertTrue($service->isPrinterEligible($pA, $normalColorCfg, null, $shop->fresh('settings')));

        // Turn ON Exclusive Passport Only
        $cfg['passport_printer_exclusive'] = true;
        $settings->update(['passport_config' => $cfg]);
        $shop = $shop->fresh('settings');

        // Normal color MUST NOT select $pA; routes to $pB instead
        $this->assertFalse($service->isPrinterEligible($pA, $normalColorCfg, null, $shop));
        $job = $this->makeJob($shop, $doc, $normalColorCfg, null, 'PJ-NORM-COL-1');
        $picked = $service->routeJob($job);
        $this->assertSame($pB->id, $picked?->id);

        // If the only other color printer goes offline, normal color has NO compatible printer
        $pB->update(['status' => Printer::STATUS_OFFLINE]);
        $this->assertFalse($service->hasCompatibleOnlinePrinter($shop, $normalColorCfg));

        // Passport jobs STILL route strictly to $pA
        $ppCfg = ['print_category' => 'passport_photo', 'paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single'];
        $this->assertTrue($service->hasCompatibleOnlinePrinter($shop, $ppCfg));
        $ppJob = $this->makeJob($shop, $doc, $ppCfg, null, 'PJ-PP-EXCL-1');
        $this->assertSame($pA->id, $service->routeJob($ppJob)?->id);
    }

    public function test_passport_confirm_before_print_pauses_job_and_prints_once_confirmed_without_looping(): void
    {
        [$owner, $shop, $agent, $pA, $pB, $pC, $doc] = $this->createShopWithPrinters();
        $service = app(SmartPrinterRoutingService::class);

        $settings = $shop->settings()->firstOrCreate(['shop_id' => $shop->id]);
        $cfg = $settings->effectivePassportConfig();
        $cfg['passport_printer_id'] = $pA->id;
        $cfg['passport_confirm_before_print'] = true;
        $settings->update(['passport_config' => $cfg]);

        $ppCfg = ['print_category' => 'passport_photo', 'paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single'];
        $job = $this->makeJob($shop->fresh('settings'), $doc, $ppCfg, null, 'PJ-PP-PAPER-1');

        // Initial routing pauses job for glossy paper confirmation
        $result = $service->routeJob($job);
        $this->assertNull($result);
        $job = $job->fresh();
        $this->assertSame($pA->id, $job->printer_id);
        $this->assertTrue((bool) $job->awaiting_confirmation);
        $this->assertFalse((bool) $job->waiting_for_printer);

        // Owner receives glossy paper confirmation notification
        $this->assertDatabaseHas('notifications', [
            'shop_id' => $shop->id,
            'type' => 'routing.passport_paper_confirmation',
        ]);

        // Shopkeeper clicks Print Now -> clears confirmation flag, sets passport_paper_confirmed, routes immediately (no loop!)
        $assigned = $service->confirmAndPrintWaitingJob($job);
        $this->assertSame($pA->id, $assigned?->id);
        $job = $job->fresh();
        $this->assertFalse((bool) $job->awaiting_confirmation);
        $this->assertTrue((bool) ($job->configuration['passport_paper_confirmed'] ?? false));
    }

    public function test_single_printer_shop_cannot_enable_exclusive_mode_but_can_enable_glossy_paper_alert(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id, 'name' => 'Single Printer Shop', 'mobile' => '9876543288',
            'address' => 'Main', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        $p1 = Printer::create(['shop_id' => $shop->id, 'name' => 'Brother Combo', 'status' => 'online', 'is_enabled' => true]);
        $settings = $shop->settings()->firstOrCreate(['shop_id' => $shop->id]);
        $cfg = $settings->effectivePassportConfig();
        $cfg['passport_printer_id'] = $p1->id;
        $settings->update(['passport_config' => $cfg]);

        // Blocked on 1-printer shop
        $this->actingAs($owner)
            ->post(route('shop.printers.passport-rules'), [
                'passport_printer_exclusive' => '1',
                'passport_confirm_before_print' => '1',
            ])
            ->assertSessionHasErrors('passport_printer_exclusive');

        // Glossy Paper Alert alone succeeds on 1-printer shop
        $this->actingAs($owner)
            ->post(route('shop.printers.passport-rules'), [
                'passport_confirm_before_print' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $fresh = $shop->settings()->first()->effectivePassportConfig();
        $this->assertFalse((bool) ($fresh['passport_printer_exclusive'] ?? false));
        $this->assertTrue((bool) ($fresh['passport_confirm_before_print'] ?? false));

        // Add 2nd printer -> exclusive mode allowed, then hiding 2nd printer auto-disables exclusive mode safely
        $p2 = Printer::create(['shop_id' => $shop->id, 'name' => 'HP Color', 'status' => 'online', 'is_enabled' => true]);
        $this->actingAs($owner)
            ->post(route('shop.printers.passport-rules'), [
                'passport_printer_exclusive' => '1',
                'passport_confirm_before_print' => '1',
            ])
            ->assertSessionHasNoErrors();
        $this->assertTrue((bool) $shop->settings()->first()->isPassportPrinterExclusive());

        $this->actingAs($owner)->post(route('shop.printers.toggle', $p2));
        $this->assertFalse((bool) $shop->settings()->first()->isPassportPrinterExclusive());

        // Re-enable $p2 & exclusive, then delete $p1 -> cleans up passport_printer_id & exclusive safely
        $this->actingAs($owner)->post(route('shop.printers.toggle', $p2));
        $this->actingAs($owner)->post(route('shop.printers.passport-rules'), ['passport_printer_exclusive' => '1']);
        $this->actingAs($owner)->delete(route('shop.printers.destroy', $p1));
        $afterDel = $shop->settings()->first()->effectivePassportConfig();
        $this->assertEmpty($afterDel['passport_printer_id'] ?? null);
        $this->assertFalse((bool) ($afterDel['passport_printer_exclusive'] ?? false));
    }
}
