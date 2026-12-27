<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    public function test_agent_connect_heartbeat_fetch_accept_download_and_status_flow(): void
    {
        Storage::fake('local');

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Agent Test Cafe',
            'mobile' => '9876543222',
            'address' => 'Test Lane',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
        ]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail(); // max_printers = 1
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly');
        $act = $licenseService->activateDevice($issued['plain_key'], 'WIN-AGENT-01', 'Shop PC');
        $token = $act['device_token'];

        $headers = [
            'X-Device-UID' => 'WIN-AGENT-01',
            'X-Device-Token' => $token,
        ];

        // Connect agent with 2 printers -> both are synced so shop owner sees all printers, with 1 enabled by default
        $conn = $this->withHeaders($headers)->postJson('/api/v1/agent/connect', [
            'agent_name' => 'Shop PC',
            'version' => '1.0.0',
            'printers' => [
                ['name' => 'HP LaserJet 1020', 'is_default' => true, 'status' => 'online', 'supports_color' => false],
                ['name' => 'Canon Pixma', 'is_default' => false, 'status' => 'offline', 'supports_color' => true],
            ],
        ]);

        $conn->assertStatus(200)->assertJsonPath('data.printers_synced', 2);
        $this->assertEquals(1, $shop->printers()->where('is_enabled', true)->count());
        $this->assertDatabaseHas('printers', ['shop_id' => $shop->id, 'name' => 'Canon Pixma', 'status' => 'offline']);

        // Shop owner can configure printer mode (Color + Duplex) and hide/show printer
        $canon = $shop->printers()->where('name', 'Canon Pixma')->firstOrFail();
        $this->actingAs($owner)->post(route('shop.printers.capabilities', $canon), [
            'mode_assignment' => 'color_and_bw',
            'supports_duplex' => 1,
        ])->assertRedirect();
        $this->assertTrue($canon->capabilities->fresh()->supports_color);
        $this->assertTrue($canon->capabilities->fresh()->supports_duplex);

        // Starter plan (max_printers = 1) blocks enabling a 2nd printer until HP is hidden
        $this->actingAs($owner)->post(route('shop.printers.toggle', $canon))->assertSessionHasErrors('printer');
        $hp = $shop->printers()->where('name', 'HP LaserJet 1020')->firstOrFail();
        $this->actingAs($owner)->post(route('shop.printers.toggle', $hp))->assertRedirect();

        $this->actingAs($owner)->post(route('shop.printers.toggle', $canon))->assertRedirect();
        $this->assertTrue($canon->fresh()->is_enabled);

        // Heartbeat
        // Heartbeat also returns broadcast + jobs meta returns pending counts for smart lazy polling
        $this->withHeaders($headers)->getJson('/api/v1/agent/jobs')
            ->assertOk()
            ->assertJsonStructure(['meta' => ['pending_duplex_count', 'pending_cash_count']]);

        $this->withHeaders($headers)->postJson('/api/v1/agent/heartbeat', [
            'cpu_percent' => 15.5,
            'memory_percent' => 42.0,
            'active_jobs_count' => 0,
        ])->assertStatus(200);

        // Create a queued print job with stored private PDF
        Storage::disk('local')->put('private/shops/1/job.pdf', '%PDF-1.4 sample');
        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'job.pdf',
            'stored_path' => 'private/shops/1/job.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 15,
            'file_hash' => hash('sha256', '%PDF-1.4 sample'),
            'page_count' => 1,
            'status' => 'processed',
        ]);
        $order = Order::create([
            'order_number' => 'PKO-TEST-001',
            'shop_id' => $shop->id,
            'total_amount' => 2,
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $job = PrintJob::create([
            'job_uid' => 'PJ-TEST-001',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 1,
            'copies' => 1,
            'queued_at' => now(),
        ]);

        // Fetch jobs
        $this->withHeaders($headers)->getJson('/api/v1/agent/jobs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Accept job -> returns signed download URL
        $accept = $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$job->id}/accept");
        $accept->assertStatus(200)->assertJsonPath('data.job_uid', 'PJ-TEST-001');

        // Duplicate accept -> 409 Conflict
        $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$job->id}/accept")->assertStatus(409);

        // Download via signed URL
        $this->get($accept->json('data.download_url'))->assertStatus(200);

        // Update status to SUBMITTED_TO_SPOOLER, then COMPLETED after spooler finishes
        $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$job->id}/status", [
            'status' => 'SUBMITTED_TO_SPOOLER',
            'spooler_job_id' => '42',
        ])->assertStatus(200);

        $this->assertEquals(PrintJob::STATUS_SUBMITTED_TO_SPOOLER, $job->fresh()->status);
        $this->assertEquals('42', $job->fresh()->spooler_job_id);

        $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$job->id}/status", [
            'status' => 'COMPLETED',
            'spooler_job_id' => '42',
        ])->assertStatus(200);
        $this->assertEquals(PrintJob::STATUS_COMPLETED, $job->fresh()->status);
        $this->assertNotSame('deleted', $doc->fresh()->status);
        $this->assertNotNull($doc->fresh()->expires_at);
        $this->travel(2)->minutes();
        $this->artisan('printkaro:cleanup-documents')->assertExitCode(0);
        $this->assertSame('deleted', $doc->fresh()->status);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($doc->stored_path);

        // Cash order notifications & approval via Windows Print Agent (even with browser closed)
        $cashDocPath = "private/shops/{$shop->id}/documents/cash_sample.pdf";
        \Illuminate\Support\Facades\Storage::disk('local')->put($cashDocPath, '%PDF-1.4 cash sample');
        $cashDoc = \App\Models\Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'cash_sample.pdf',
            'stored_name' => 'cash_sample.pdf',
            'stored_path' => $cashDocPath,
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 22,
            'page_count' => 1,
            'file_hash' => hash('sha256', '%PDF-1.4 cash sample'),
            'status' => 'processed',
        ]);
        $shop->settings()->updateOrCreate(['shop_id' => $shop->id], ['cash_payment_enabled' => true, 'online_payment_enabled' => true]);
        $cashOrder = \App\Models\Order::create([
            'order_number' => 'PKO-AGENT-CASH-1',
            'shop_id' => $shop->id,
            'subtotal' => 15,
            'total_amount' => 15,
            'payment_mode' => \App\Models\Order::MODE_CASH,
            'payment_status' => 'pending',
            'approval_status' => \App\Models\Order::APPROVAL_PENDING,
            'print_code' => 'PK-998877',
            'status' => 'awaiting_approval',
        ]);
        \App\Models\OrderItem::create([
            'order_id' => $cashOrder->id,
            'document_id' => $cashDoc->id,
            'pages_count' => 1,
            'copies' => 1,
            'unit_price' => 15,
            'total_price' => 15,
        ]);

        // Heartbeat also returns broadcast + jobs meta returns pending counts for smart lazy polling
        $this->withHeaders($headers)->getJson('/api/v1/agent/jobs')
            ->assertOk()
            ->assertJsonStructure(['meta' => ['pending_duplex_count', 'pending_cash_count']]);

        $this->withHeaders($headers)->postJson('/api/v1/agent/heartbeat', [
            'cpu_percent' => 10,
            'memory_percent' => 20,
            'active_jobs_count' => 0,
        ])->assertOk()
            ->assertJsonPath('data.pending_cash_count', 1)
            ->assertJsonPath('data.pending_cash_orders.0.print_code', 'PK-998877');

        $this->withHeaders($headers)->getJson('/api/v1/agent/cash-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeaders($headers)->postJson("/api/v1/agent/cash-orders/{$cashOrder->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.print_code', 'PK-998877')
            ->assertJsonCount(0, 'data.pending_cash_orders');

        $this->assertEquals(\App\Models\Order::APPROVAL_APPROVED, $cashOrder->fresh()->approval_status);
        $this->assertTrue($cashOrder->fresh()->print_authorized);
        $this->assertEquals(2, PrintJob::where('shop_id', $shop->id)->count());

        // Cash reject from agent + Failed print job retry from agent
        $cashRejectOrder = \App\Models\Order::create([
            'order_number' => 'PKO-AGENT-CASH-2',
            'shop_id' => $shop->id,
            'subtotal' => 10,
            'total_amount' => 10,
            'payment_mode' => \App\Models\Order::MODE_CASH,
            'payment_status' => 'pending',
            'approval_status' => \App\Models\Order::APPROVAL_PENDING,
            'print_code' => 'PK-445566',
            'status' => 'awaiting_approval',
        ]);

        $this->withHeaders($headers)->postJson("/api/v1/agent/cash-orders/{$cashRejectOrder->id}/reject", [
            'reason' => 'Wrong file uploaded',
        ])->assertOk()->assertJsonPath('data.print_code', 'PK-445566');
        $this->assertEquals(\App\Models\Order::APPROVAL_REJECTED, $cashRejectOrder->fresh()->approval_status);

        $failedJob = PrintJob::create([
            'job_uid' => 'PJ-RETRY-001',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_FAILED,
            'failure_reason' => 'Paper out',
            'pages_count' => 1,
            'copies' => 1,
            'queued_at' => now(),
        ]);

        $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$failedJob->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', PrintJob::STATUS_QUEUED);
        $this->assertEquals(PrintJob::STATUS_QUEUED, $failedJob->fresh()->status);

        $this->withHeaders($headers)->postJson('/api/v1/license/verify')
            ->assertOk()
            ->assertJsonStructure(['data' => ['token_expires_at']]);

        // Agent EXE download route & version endpoint work
        $this->getJson('/api/v1/agent/version')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['latest_version', 'download_url', 'sha256']]);

        $this->get(route('agent.download'))
            ->assertStatus(200)
            ->assertHeader('content-disposition', 'attachment; filename=EazyPrynt-Agent.exe');

        // Admin Broadcast creation & delivery to targeted online agent via heartbeat
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $this->actingAs($owner)
            ->get(route('admin.broadcasts.index'))
            ->assertStatus(403);

        $this->actingAs($admin)
            ->post(route('admin.broadcasts.store'), [
                'title' => 'Unsafe CTA Blocked',
                'message' => 'Should fail validation.',
                'type' => 'promo',
                'display_mode' => 'banner',
                'target_audience' => 'all',
                'cta_label' => 'Click',
                'cta_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('cta_url');

        $this->actingAs($admin)
            ->post(route('admin.broadcasts.store'), [
                'title' => 'Festive Renewal Offer',
                'message' => 'Renew early and save 20% on Annual Plan!',
                'type' => 'promo',
                'display_mode' => 'popup',
                'target_audience' => 'all',
                'cta_label' => 'View Offer',
                'cta_url' => 'https://eazyprynt.in/shop/plans',
            ])
            ->assertRedirect(route('admin.broadcasts.index'));

        $this->actingAs($admin)
            ->get(route('admin.broadcasts.index'))
            ->assertOk()
            ->assertSee('Festive Renewal Offer');

        // Heartbeat also returns broadcast + jobs meta returns pending counts for smart lazy polling
        $this->withHeaders($headers)->getJson('/api/v1/agent/jobs')
            ->assertOk()
            ->assertJsonStructure(['meta' => ['pending_duplex_count', 'pending_cash_count']]);

        $this->withHeaders($headers)->postJson('/api/v1/agent/heartbeat', [
            'cpu_percent' => 12,
            'memory_percent' => 25,
            'active_jobs_count' => 0,
        ])->assertOk()
            ->assertJsonPath('data.broadcast.title', 'Festive Renewal Offer')
            ->assertJsonPath('data.broadcast.type', 'promo')
            ->assertJsonPath('data.broadcast.display_mode', 'popup')
            ->assertJsonPath('data.broadcast.cta_url', 'https://eazyprynt.in/shop/plans');

        $broadcast = \App\Models\AgentBroadcast::latest('id')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.broadcasts.toggle', $broadcast))->assertRedirect();
        $this->assertFalse((bool) $broadcast->fresh()->is_active);

        // Heartbeat also returns broadcast + jobs meta returns pending counts for smart lazy polling
        $this->withHeaders($headers)->getJson('/api/v1/agent/jobs')
            ->assertOk()
            ->assertJsonStructure(['meta' => ['pending_duplex_count', 'pending_cash_count']]);

        $this->withHeaders($headers)->postJson('/api/v1/agent/heartbeat', [
            'cpu_percent' => 12,
            'memory_percent' => 25,
            'active_jobs_count' => 0,
        ])->assertOk()
            ->assertJsonPath('data.broadcast', null);
    }
}
