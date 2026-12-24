<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\PricingRule;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\LicenseService;
use App\Services\SmartPrinterRoutingService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OfflinePrinterRecoveryAndCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function bootstrapShopWithBwOfflineAndColorOnline(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Test Print Hub',
            'mobile' => '9876543288',
            'address' => 'Test Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        ShopSetting::create([
            'shop_id' => $shop->id,
            'online_payment_enabled' => true,
            'cash_payment_enabled' => true,
        ]);

        PricingRule::create([
            'shop_id' => $shop->id,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'price_per_side' => 2.00,
            'min_pages' => 1,
            'is_active' => true,
        ]);
        PricingRule::create([
            'shop_id' => $shop->id,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'price_per_side' => 10.00,
            'min_pages' => 1,
            'is_active' => true,
        ]);

        $plan = LicensePlan::orderByDesc('max_printers')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly');
        $act = $licenseService->activateDevice($issued['plain_key'], 'WIN-RECOVERY-01', 'Counter PC');

        $headers = [
            'X-Device-UID' => 'WIN-RECOVERY-01',
            'X-Device-Token' => $act['device_token'],
        ];

        $this->withHeaders($headers)->postJson('/api/v1/agent/connect', [
            'agent_name' => 'Counter PC',
            'version' => '1.1.3',
            'printers' => [
                ['name' => 'Brother B&W Laser', 'is_default' => false, 'status' => Printer::STATUS_OFFLINE, 'supports_color' => false],
                ['name' => 'Color Only PDF', 'is_default' => true, 'status' => Printer::STATUS_ONLINE, 'supports_color' => true],
            ],
        ])->assertStatus(200);

        $agent = PrintAgent::where('shop_id', $shop->id)->firstOrFail();
        $agent->update(['status' => PrintAgent::STATUS_ONLINE, 'last_heartbeat_at' => now()]);

        $bwPrinter = Printer::where('shop_id', $shop->id)->where('name', 'Brother B&W Laser')->firstOrFail();
        $bwPrinter->update(['is_enabled' => true, 'status' => Printer::STATUS_OFFLINE]);
        PrinterCapability::updateOrCreate(
            ['printer_id' => $bwPrinter->id],
            ['supports_color' => false, 'supports_bw' => true, 'supports_duplex' => false, 'supported_paper_sizes' => ['A4']]
        );

        $colorPrinter = Printer::where('shop_id', $shop->id)->where('name', 'Color Only PDF')->firstOrFail();
        $colorPrinter->update(['is_enabled' => true, 'status' => Printer::STATUS_ONLINE, 'is_default' => true]);
        PrinterCapability::updateOrCreate(
            ['printer_id' => $colorPrinter->id],
            ['supports_color' => true, 'supports_bw' => false, 'supports_duplex' => false, 'supported_paper_sizes' => ['A4']]
        );

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'notes.pdf',
            'stored_path' => 'private/notes.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 2500,
            'file_hash' => hash('sha256', 'notes-content'),
            'page_count' => 3,
        ]);

        return compact('owner', 'shop', 'agent', 'bwPrinter', 'colorPrinter', 'doc', 'headers');
    }

    public function test_checkout_prevention_blocks_online_bw_when_bw_printer_offline_but_allows_color(): void
    {
        $ctx = $this->bootstrapShopWithBwOfflineAndColorOnline();
        $shop = $ctx['shop'];
        $doc = $ctx['doc'];
        $token = $doc->uploadToken();

        // Price calculation warns that B&W printer is unavailable
        $calcBw = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ]);
        $calcBw->assertStatus(200)
            ->assertJsonPath('data.printer_available', false);

        // Online checkout for B&W is blocked (422 printer_offline)
        $orderBw = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'online',
        ]);
        $orderBw->assertStatus(422)
            ->assertJsonPath('printer_offline', true);

        // Mixed B&W + Color split order is also warned & blocked for online payment while B&W printer is offline
        $calcMixed = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'color_pages' => '1',
            'copies' => 1,
        ]);
        $calcMixed->assertStatus(200)
            ->assertJsonPath('data.printer_available', false);

        // Pure Color order succeeds pricing availability check because Color Only printer is online
        $calcColor = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'copies' => 1,
        ]);
        $calcColor->assertStatus(200)
            ->assertJsonPath('data.printer_available', true);
    }

    public function test_unrouted_bw_waiting_job_never_dispatched_to_color_fallback_and_respects_5min_window(): void
    {
        $ctx = $this->bootstrapShopWithBwOfflineAndColorOnline();
        $shop = $ctx['shop'];
        $bwPrinter = $ctx['bwPrinter'];
        $doc = $ctx['doc'];
        $headers = $ctx['headers'];
        $routing = app(SmartPrinterRoutingService::class);

        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-REC-001',
            'subtotal_amount' => 12,
            'total_amount' => 12,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'print_authorized' => true,
            'approval_status' => Order::APPROVAL_APPROVED,
            'status' => 'paid',
        ]);

        $freshBwJob = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-FRESH-BW',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 3,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single'],
            'queued_at' => now()->subMinutes(2),
        ]);

        $oldBwJob = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-OLD-BW',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 3,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single'],
            'queued_at' => now()->subMinutes(10),
        ]);

        // Initial routing leaves both waiting_for_printer = true because B&W is offline and Color Only doesn't support B&W
        $this->assertNull($routing->routeJob($freshBwJob));
        $this->assertNull($routing->routeJob($oldBwJob));
        $this->assertTrue($freshBwJob->fresh()->waiting_for_printer);
        $this->assertTrue($oldBwJob->fresh()->waiting_for_printer);

        // Agent polls /agent/jobs -> MUST NOT dispatch either job to Color Only default printer!
        $jobsPoll = $this->withHeaders($headers)->getJson('/api/v1/agent/jobs');
        $jobsPoll->assertStatus(200)->assertJsonCount(0, 'data');

        // Now B&W printer comes back ONLINE in heartbeat!
        $hb = $this->withHeaders($headers)->postJson('/api/v1/agent/heartbeat', [
            'cpu_percent' => 12,
            'memory_percent' => 45,
            'active_jobs_count' => 0,
            'printers_snapshot' => [
                ['name' => $bwPrinter->name, 'status' => 'online'],
                ['name' => 'Color Only PDF', 'status' => 'online'],
            ],
        ]);
        $hb->assertStatus(200);

        // Fresh job (<= 5 min) auto-routed cleanly; Old job (> 5 min) held for confirmation!
        $freshBwJob->refresh();
        $oldBwJob->refresh();
        $this->assertSame($bwPrinter->id, $freshBwJob->printer_id);
        $this->assertFalse($freshBwJob->waiting_for_printer);
        $this->assertFalse($freshBwJob->awaiting_confirmation);

        $this->assertTrue($oldBwJob->awaiting_confirmation);
        $this->assertNull($oldBwJob->printer_id);
        $hb->assertJsonCount(1, 'data.waiting_confirmations');
        $hb->assertJsonPath('data.waiting_confirmations.0.job_uid', 'PJ-OLD-BW');

        // Polling /agent/jobs ONLY returns the fresh job, NOT the old awaiting_confirmation job
        $jobsAfter = $this->withHeaders($headers)->getJson('/api/v1/agent/jobs');
        $jobsAfter->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.job_uid', 'PJ-FRESH-BW')
            ->assertJsonPath('meta.waiting_confirmation_count', 1);

        // Confirming from Agent queues oldBwJob for printing immediately
        $confirmRes = $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$oldBwJob->id}/confirm-print");
        $confirmRes->assertStatus(200)->assertJsonPath('success', true);
        $oldBwJob->refresh();
        $this->assertFalse($oldBwJob->awaiting_confirmation);
        $this->assertSame($bwPrinter->id, $oldBwJob->printer_id);
    }

    public function test_shop_queue_reroute_and_mark_printed_manually_actions(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/notes.pdf', '%PDF-1.4 test');

        $ctx = $this->bootstrapShopWithBwOfflineAndColorOnline();
        $owner = $ctx['owner'];
        $shop = $ctx['shop'];
        $colorPrinter = $ctx['colorPrinter'];
        $doc = $ctx['doc'];

        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-REC-002',
            'subtotal_amount' => 10,
            'total_amount' => 10,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'print_authorized' => true,
            'approval_status' => Order::APPROVAL_APPROVED,
            'status' => 'paid',
        ]);

        $job1 = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-REROUTE-1',
            'status' => PrintJob::STATUS_QUEUED,
            'waiting_for_printer' => true,
            'pages_count' => 3,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single'],
            'queued_at' => now()->subMinutes(12),
        ]);

        $job2 = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-MANUAL-2',
            'status' => PrintJob::STATUS_QUEUED,
            'waiting_for_printer' => true,
            'awaiting_confirmation' => true,
            'pages_count' => 3,
            'copies' => 1,
            'configuration' => ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single'],
            'queued_at' => now()->subMinutes(12),
        ]);

        // Verify queue renders multi-print order highlight ("2 Prints in 1 Order") and separate sidebar link
        $this->actingAs($owner)
            ->get(route('shop.queue.index'))
            ->assertOk()
            ->assertSee('<span>Print Queue</span>', false)
            ->assertSee('<span>Cash Orders</span>', false)
            ->assertSee('2 Prints in 1 Order')
            ->assertSee('PK-REC-002');

        // 1. Shopkeeper reroutes job1 to online Color Printer in 1 click
        $this->actingAs($owner)
            ->post(route('shop.jobs.reroute', $job1), ['printer_id' => $colorPrinter->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $job1->refresh();
        $this->assertSame($colorPrinter->id, $job1->printer_id);
        $this->assertFalse($job1->waiting_for_printer);
        $this->assertFalse($job1->awaiting_confirmation);

        // Mark job1 completed so only job2 remains for cleanup test
        $job1->update(['status' => PrintJob::STATUS_COMPLETED]);

        // 2. Shopkeeper marks job2 as Printed Manually
        $this->actingAs($owner)
            ->post(route('shop.jobs.mark-completed', $job2))
            ->assertRedirect()
            ->assertSessionHas('success');

        $job2->refresh();
        $this->assertSame(PrintJob::STATUS_COMPLETED, $job2->status);
        $this->assertFalse($job2->waiting_for_printer);
        $this->assertFalse($job2->awaiting_confirmation);

        // Document is cleaned up once all jobs complete
        Storage::disk('local')->assertMissing('private/notes.pdf');

        // Completed/normal jobs are hidden on default Needs Attention (/shop/queue), and shown when filtering by ALL
        $this->actingAs($owner)
            ->get(route('shop.queue.index'))
            ->assertOk()
            ->assertDontSee('<code>PJ-REROUTE-1</code>', false)
            ->assertDontSee('<code>PJ-MANUAL-2</code>', false)
            ->assertSee('Print queue is empty.');

        $this->actingAs($owner)
            ->get(route('shop.queue.index', ['status' => 'ALL']))
            ->assertOk()
            ->assertSee('PJ-REROUTE-1')
            ->assertSee('PJ-MANUAL-2');
    }

    public function test_multi_pc_agents_receive_only_jobs_for_their_own_connected_printers(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Multi PC Hub',
            'mobile' => '9876543277',
            'address' => 'Test Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'online_payment_enabled' => true]);

        $plan = LicensePlan::where('max_devices', '>=', 2)->orderByDesc('max_printers')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly');
        $act1 = $licenseService->activateDevice($issued['plain_key'], 'WIN-PC-01', 'Counter PC 1');
        $act2 = $licenseService->activateDevice($issued['plain_key'], 'WIN-PC-02', 'Counter PC 2');

        $headers1 = ['X-Device-UID' => 'WIN-PC-01', 'X-Device-Token' => $act1['device_token']];
        $headers2 = ['X-Device-UID' => 'WIN-PC-02', 'X-Device-Token' => $act2['device_token']];

        $this->withHeaders($headers1)->postJson('/api/v1/agent/connect', [
            'agent_name' => 'Counter PC 1',
            'version' => '1.1.2',
            'printers' => [
                ['name' => 'PC1 BW Printer', 'is_default' => true, 'status' => Printer::STATUS_ONLINE, 'supports_color' => false],
            ],
        ])->assertStatus(200);

        $this->withHeaders($headers2)->postJson('/api/v1/agent/connect', [
            'agent_name' => 'Counter PC 2',
            'version' => '1.1.2',
            'printers' => [
                ['name' => 'PC2 Color Printer', 'is_default' => false, 'status' => Printer::STATUS_ONLINE, 'supports_color' => true],
            ],
        ])->assertStatus(200);

        $p1 = Printer::where('shop_id', $shop->id)->where('name', 'PC1 BW Printer')->firstOrFail();
        $p2 = Printer::where('shop_id', $shop->id)->where('name', 'PC2 Color Printer')->firstOrFail();
        $p2->update(['is_enabled' => true]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'multi.pdf',
            'stored_path' => 'private/multi.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1000,
            'file_hash' => hash('sha256', 'multi'),
            'page_count' => 2,
        ]);

        $order = Order::create([
            'shop_id' => $shop->id,
            'order_number' => 'PK-MPC-001',
            'subtotal_amount' => 20,
            'total_amount' => 20,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'print_authorized' => true,
            'approval_status' => Order::APPROVAL_APPROVED,
            'status' => 'paid',
        ]);

        $jobOnPc1 = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'printer_id' => $p1->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-MPC-1',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 2,
            'copies' => 1,
            'queued_at' => now(),
        ]);
        $jobOnPc2 = PrintJob::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'printer_id' => $p2->id,
            'document_id' => $doc->id,
            'job_uid' => 'PJ-MPC-2',
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 2,
            'copies' => 1,
            'queued_at' => now(),
        ]);

        // PC 1 only receives PJ-MPC-1; PC 2 only receives PJ-MPC-2
        $this->withHeaders($headers1)->getJson('/api/v1/agent/jobs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.job_uid', 'PJ-MPC-1');

        $this->withHeaders($headers2)->getJson('/api/v1/agent/jobs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.job_uid', 'PJ-MPC-2');

        // PC 1 cannot accept PC 2's job
        $this->withHeaders($headers1)->postJson("/api/v1/agent/jobs/{$jobOnPc2->id}/accept")
            ->assertStatus(409);
    }
}
