<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AutomatedPrintingReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    public function test_unpaid_jobs_are_never_dispatched_and_failed_job_creates_notification(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'AutoPrint Cafe',
            'mobile' => '9876543333',
            'address' => 'Road 1',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'auto_print_enabled' => true]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly');
        $act = $licenseService->activateDevice($issued['plain_key'], 'WIN-AUTO-01', 'Auto PC');

        $headers = [
            'X-Device-UID' => 'WIN-AUTO-01',
            'X-Device-Token' => $act['device_token'],
        ];

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'doc.pdf',
            'stored_path' => 'private/shops/1/doc.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 100,
            'file_hash' => hash('sha256', 'doc'),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        // Unpaid order + job -> MUST NOT appear in /api/v1/agent/jobs
        $unpaidOrder = Order::create([
            'order_number' => 'PKO-UNPAID-1',
            'shop_id' => $shop->id,
            'total_amount' => 2,
            'status' => 'payment_pending',
            'payment_status' => 'pending',
        ]);
        PrintJob::create([
            'job_uid' => 'PJ-UNPAID-1',
            'shop_id' => $shop->id,
            'order_id' => $unpaidOrder->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
        ]);

        // Paid order + job -> MUST appear
        $paidOrder = Order::create([
            'order_number' => 'PKO-PAID-1',
            'shop_id' => $shop->id,
            'total_amount' => 2,
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $paidJob = PrintJob::create([
            'job_uid' => 'PJ-PAID-1',
            'shop_id' => $shop->id,
            'order_id' => $paidOrder->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
        ]);

        $res = $this->withHeaders($headers)->getJson('/api/v1/agent/jobs');
        $res->assertStatus(200)->assertJsonCount(1, 'data');
        $this->assertEquals('PJ-PAID-1', $res->json('data.0.job_uid'));

        // Reporting FAILED creates an in-app notification for shop owner
        $this->withHeaders($headers)->postJson("/api/v1/agent/jobs/{$paidJob->id}/status", [
            'status' => 'FAILED',
            'failure_reason' => 'Paper jam detected',
        ])->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'shop_id' => $shop->id,
            'type' => 'print_job.failed',
        ]);
    }

    public function test_cleanup_documents_and_recover_stale_jobs_commands(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/shops/1/expired.pdf', 'secret');

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Cleanup Cafe',
            'mobile' => '9876543444',
            'address' => 'Road 2',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'expired.pdf',
            'stored_path' => 'private/shops/1/expired.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 6,
            'file_hash' => hash('sha256', 'secret'),
            'page_count' => 1,
            'status' => 'processed',
            'expires_at' => now()->subHour(),
        ]);

        $this->artisan('printkaro:cleanup-documents')->assertExitCode(0);
        Storage::disk('local')->assertMissing('private/shops/1/expired.pdf');
        $this->assertSoftDeleted('documents', ['id' => $doc->id]);

        $order = Order::create([
            'order_number' => 'PKO-STALE-1',
            'shop_id' => $shop->id,
            'total_amount' => 2,
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $staleJob = PrintJob::create([
            'job_uid' => 'PJ-STALE-1',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_ASSIGNED,
            'attempts' => 1,
        ]);
        \Illuminate\Support\Facades\DB::table('print_jobs')
            ->where('id', $staleJob->id)
            ->update(['updated_at' => now()->subMinutes(15)]);

        $this->artisan('printkaro:recover-stale-jobs')->assertExitCode(0);
        $this->assertEquals(PrintJob::STATUS_QUEUED, $staleJob->fresh()->status);
    }
}
