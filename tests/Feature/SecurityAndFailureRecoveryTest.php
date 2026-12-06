<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndFailureRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, AdminUserSeeder::class, LicensePlanSeeder::class]);
    }

    public function test_security_headers_are_present_on_responses(): void
    {
        $res = $this->get('/');
        $res->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_cross_tenant_agent_job_access_and_refund_are_blocked(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $ownerA = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $ownerB = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shopA = Shop::create([
            'owner_id' => $ownerA->id, 'name' => 'Shop A', 'mobile' => '9000000011',
            'address' => 'Addr A', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
        ]);
        $shopB = Shop::create([
            'owner_id' => $ownerB->id, 'name' => 'Shop B', 'mobile' => '9000000022',
            'address' => 'Addr B', 'city' => 'Patna', 'district' => 'Patna', 'state' => 'Bihar', 'pin_code' => '800001',
        ]);
        $ownerA->update(['current_shop_id' => $shopA->id]);
        $ownerB->update(['current_shop_id' => $shopB->id]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issuedB = $licenseService->issueLicense($shopB, $plan, 'monthly');
        $actB = $licenseService->activateDevice($issuedB['plain_key'], 'WIN-B-01', 'PC B');

        $docA = Document::create([
            'shop_id' => $shopA->id, 'original_name' => 'a.pdf', 'stored_path' => 'private/a.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 10, 'file_hash' => hash('sha256', 'a'), 'page_count' => 1,
        ]);
        $orderA = Order::create([
            'order_number' => 'PKO-A-1', 'shop_id' => $shopA->id, 'total_amount' => 2, 'status' => 'paid', 'payment_status' => 'paid',
        ]);
        $jobA = PrintJob::create([
            'job_uid' => 'PJ-A-1', 'shop_id' => $shopA->id, 'order_id' => $orderA->id, 'document_id' => $docA->id, 'status' => PrintJob::STATUS_QUEUED,
        ]);
        $payA = Payment::create([
            'order_id' => $orderA->id, 'shop_id' => $shopA->id, 'amount' => 2, 'status' => Payment::STATUS_SUCCESS,
        ]);

        // Device B cannot accept or update Shop A's print job
        $headersB = ['X-Device-UID' => 'WIN-B-01', 'X-Device-Token' => $actB['device_token']];
        $this->withHeaders($headersB)->postJson("/api/v1/agent/jobs/{$jobA->id}/accept")->assertStatus(403);
        $this->withHeaders($headersB)->postJson("/api/v1/agent/jobs/{$jobA->id}/status", ['status' => 'COMPLETED'])->assertStatus(403);

        // Owner B cannot refund Shop A's payment
        $this->actingAs($ownerB)->post(route('shop.payments.refund', $payA))->assertStatus(403);
    }

    public function test_super_admin_dashboard_shops_plans_audit_logs_and_settings(): void
    {
        $admin = User::where('email', 'admin@printkaro.in')->firstOrFail();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.shops.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.plans.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.settings'))->assertStatus(200);

        $this->actingAs($admin)->put(route('admin.plans.update', $plan), [
            'price_monthly' => 349,
            'max_devices' => 2,
            'max_printers' => 2,
            'max_storage_mb' => 2048,
            'max_monthly_orders' => 2000,
        ])->assertRedirect();

        $this->assertDatabaseHas('license_plans', ['id' => $plan->id, 'price_monthly' => 349, 'max_devices' => 2]);
    }

    public function test_audit_logs_page_and_command_auto_delete_history_older_than_five_days(): void
    {
        $admin = User::where('email', 'admin@printkaro.in')->firstOrFail();

        $oldLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'old.expired.event',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDays(6),
        ]);

        $boundaryKeepLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'recent.kept.event',
            'new_values' => ['note' => 'keep me'],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDays(4),
        ]);

        // Visiting /admin/audit-logs automatically prunes > 5 days and renders recent logs cleanly
        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertDontSee('old.expired.event')
            ->assertSee('recent.kept.event')
            ->assertSee('Auto-Delete &gt; 5 Days', false);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundaryKeepLog->id]);

        // Artisan cleanup command also removes logs older than 5 days
        $oldCmdLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'cmd.expired.event',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDays(5)->subMinute(),
        ]);

        $this->artisan('printkaro:cleanup-audit-logs')
            ->assertSuccessful();

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldCmdLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundaryKeepLog->id]);
    }
}
