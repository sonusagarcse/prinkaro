<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\LicenseService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_audit_logs_page_and_command_auto_delete_history_older_than_two_days(): void
    {
        $admin = User::where('email', 'admin@printkaro.in')->firstOrFail();

        $oldLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'old.expired.event',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDays(3),
        ]);

        $boundaryKeepLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'recent.kept.event',
            'new_values' => ['note' => 'keep me'],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDay(),
        ]);

        // Visiting /admin/audit-logs automatically prunes > 2 days and renders recent logs cleanly
        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertDontSee('old.expired.event')
            ->assertSee('recent.kept.event')
            ->assertSee('Auto-Delete &gt; 2 Days', false);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundaryKeepLog->id]);

        // Artisan cleanup command also removes logs older than 2 days
        $oldCmdLog = \App\Models\AuditLog::create([
            'actor_id' => $admin->id,
            'actor_role' => 'super_admin',
            'event' => 'cmd.expired.event',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subDays(2)->subMinute(),
        ]);

        $this->artisan('printkaro:cleanup-audit-logs')
            ->assertSuccessful();

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldCmdLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundaryKeepLog->id]);
    }

    public function test_document_retention_defaults_to_one_hour_and_is_admin_only(): void
    {
        Storage::fake('local');

        $admin = User::where('email', 'admin@printkaro.in')->firstOrFail();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Fast Expiry Shop',
            'mobile' => '9876500011',
            'address' => 'Main Road',
            'city' => 'Delhi',
            'district' => 'New Delhi',
            'state' => 'Delhi',
            'pin_code' => '110001',
            'status' => Shop::STATUS_ACTIVE,
        ]);

        // Even if shop_settings has a legacy 48h value, DocumentService must enforce admin setting (default 1h)
        ShopSetting::create([
            'shop_id' => $shop->id,
            'retention_hours' => 48,
        ]);

        $file = UploadedFile::fake()->image('sample.png', 200, 200);
        $doc = app(DocumentService::class)->upload($shop->fresh('settings'), $file);

        $this->assertNotNull($doc->expires_at);
        $this->assertTrue($doc->expires_at->lessThanOrEqualTo(now()->addHour()->addSeconds(5)));
        $this->assertTrue($doc->expires_at->greaterThan(now()->addMinutes(55)));
        Storage::disk('local')->assertExists($doc->stored_path);

        // Travel past 1 hour and run cleanup command
        $this->travel(61)->minutes();
        $this->artisan('printkaro:cleanup-documents')->assertSuccessful();

        $this->assertSoftDeleted('documents', ['id' => $doc->id]);
        Storage::disk('local')->assertMissing($doc->stored_path);

        // Admin Settings page exposes and updates both retention policies (in minutes for documents)
        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('settings[file_retention_minutes]', false)
            ->assertSee('settings[audit_log_retention_days]', false);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'settings' => [
                'file_retention_minutes' => 90,
                'audit_log_retention_days' => 4,
            ],
        ])->assertRedirect();

        $this->assertSame('90', (string) SystemSetting::getValue('file_retention_minutes'));
        $this->assertSame(90, SystemSetting::getDocumentRetentionMinutes());
        $this->assertSame('4', (string) SystemSetting::getValue('audit_log_retention_days'));
    }

    public function test_security_hardening_blocks_idor_xss_svg_and_pop_bypasses(): void
    {
        $admin = User::where('email', 'admin@printkaro.in')->firstOrFail();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $otherOwner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Safe</script><script>alert(1)</script>Shop',
            'mobile' => '9876543210',
            'address' => 'Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'cash_payment_enabled' => true]);
        $owner->forceFill(['current_shop_id' => $shop->id])->save();

        // 1. JSON-LD hex escaping blocks </script> breakout XSS
        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertDontSee('</script><script>alert(1)</script>', false)
            ->assertSee('\u003C/script\u003E\u003Cscript\u003Ealert(1)\u003C/script\u003E', false);

        // 2. Document IDOR with invalid upload_token is rejected (403)
        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'aadhaar.pdf',
            'stored_path' => 'private/aadhaar.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'file_hash' => hash('sha256', 'aadhaar'),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => str_repeat('a', 64),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertStatus(403);

        // 3. SVG uploads in admin settings are blocked
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'brand_logo' => $svg,
        ])->assertSessionHasErrors('brand_logo');

        // 4. Cross-shop existing-user staff attachment is blocked
        $this->actingAs($owner)->post(route('shop.staff.store'), [
            'name' => 'Hijack Attempt',
            'email' => $otherOwner->email,
            'role_slug' => Role::SHOP_OPERATOR,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');

        // 5. Asymmetric PoP body-parameter bypass is rejected on refresh-token & deactivate
        $plan = LicensePlan::firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly', null, $admin);
        $opts = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        if (DIRECTORY_SEPARATOR === '\\' && file_exists('C:/xampp/php/extras/ssl/openssl.cnf')) {
            $opts['config'] = 'C:/xampp/php/extras/ssl/openssl.cnf';
        }
        $pkRes = openssl_pkey_new($opts);
        $this->assertNotFalse($pkRes);
        $details = openssl_pkey_get_details($pkRes);
        $act = app(LicenseService::class)->activateDevice(
            $issued['plain_key'],
            'DEV-POP-TEST',
            'Counter PC',
            'Windows 11',
            null,
            $details['key']
        );

        $headers = [
            'X-Device-UID' => 'DEV-POP-TEST',
            'X-Device-Token' => $act['device_token'],
        ];

        $this->withHeaders($headers)->postJson('/api/v1/device/refresh-token', [
            'challenge_id' => 'fake-challenge',
            'signature' => 'fake-signature',
        ])->assertStatus(401);

        $this->withHeaders($headers)->postJson('/api/v1/license/deactivate', [
            'challenge_id' => 'fake-challenge',
            'signature' => 'fake-signature',
        ])->assertStatus(401);
    }
}
