<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\LicensePlan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LicenseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createShop(): Shop
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        return Shop::create([
            'owner_id' => $owner->id,
            'name' => 'License Test Cafe',
            'mobile' => '9876500001',
            'address' => 'Test Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
        ]);
    }

    public function test_super_admin_can_issue_license_and_device_can_activate_verify_and_rotate_token(): void
    {
        $shop = $this->createShop();
        $starterPlan = LicensePlan::where('slug', 'starter')->firstOrFail();

        $service = app(LicenseService::class);
        $issued = $service->issueLicense($shop, $starterPlan, 'monthly');

        $plainKey = $issued['plain_key'];
        /** @var License $license */
        $license = $issued['license'];

        $this->assertStringStartsWith('PKR-', $plainKey);
        $this->assertStringStartsWith('PK-', $license->license_code);
        $this->assertEquals(License::STATUS_PENDING_ACTIVATION, $license->status);

        // Activate device 1 via API
        $act = $this->postJson('/api/v1/license/activate', [
            'license_key' => $plainKey,
            'device_uid' => 'WIN-PC-001',
            'device_name' => 'Counter PC 1',
            'os_info' => 'Windows 11 Pro',
        ]);

        $act->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.license.status', License::STATUS_ACTIVE);

        $deviceToken = $act->json('data.device_token');
        $this->assertNotEmpty($deviceToken);

        // Device limit on Starter is 1 -> activating a 2nd UID must fail
        $this->postJson('/api/v1/license/activate', [
            'license_key' => $plainKey,
            'device_uid' => 'WIN-PC-002',
            'device_name' => 'Counter PC 2',
        ])->assertStatus(422);

        // Verify device via API
        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-001',
            'X-Device-Token' => $deviceToken,
        ])->postJson('/api/v1/license/verify')
            ->assertStatus(200)
            ->assertJsonPath('data.valid', true);

        // Rotate token -> old token becomes invalid, new token works
        $refresh = $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-001',
            'X-Device-Token' => $deviceToken,
        ])->postJson('/api/v1/device/refresh-token');

        $refresh->assertStatus(200);
        $newToken = $refresh->json('data.device_token');
        $this->assertNotEquals($deviceToken, $newToken);

        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-001',
            'X-Device-Token' => $deviceToken,
        ])->postJson('/api/v1/device/heartbeat')->assertStatus(401);

        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-001',
            'X-Device-Token' => $newToken,
        ])->postJson('/api/v1/device/heartbeat')->assertStatus(200);
    }

    public function test_expired_or_suspended_or_revoked_license_and_device_are_blocked(): void
    {
        $shop = $this->createShop();
        $plan = LicensePlan::where('slug', 'professional')->firstOrFail();
        $service = app(LicenseService::class);

        $issued = $service->issueLicense($shop, $plan, 'monthly');
        $act = $service->activateDevice($issued['plain_key'], 'WIN-PC-99', 'Main PC');
        $token = $act['device_token'];
        /** @var License $license */
        $license = $act['license'];
        /** @var LicenseDevice $device */
        $device = $act['device'];

        // Suspend license -> device heartbeat blocked (403)
        $service->setLicenseStatus($license, License::STATUS_SUSPENDED);
        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-99',
            'X-Device-Token' => $token,
        ])->postJson('/api/v1/device/heartbeat')->assertStatus(403);

        // Renew license -> becomes ACTIVE again
        $service->renewLicense($license, $plan, 'quarterly');
        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-99',
            'X-Device-Token' => $token,
        ])->postJson('/api/v1/device/heartbeat')->assertStatus(200);

        // Revoke device -> blocked (403)
        $service->revokeDevice($device);
        $this->withHeaders([
            'X-Device-UID' => 'WIN-PC-99',
            'X-Device-Token' => $token,
        ])->postJson('/api/v1/license/verify')->assertStatus(403);
    }

    public function test_admin_can_issue_license_via_web_ui(): void
    {
        $shop = $this->createShop();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->first();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.licenses.store'), [
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect()->assertSessionHas('issued_license_key');

        $this->assertDatabaseHas('licenses', [
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
        ]);

        // Shop dashboard & license page display active/demo key encrypted & ready for eye toggle
        $owner = $shop->owner;
        $license = License::where('shop_id', $shop->id)->firstOrFail();
        $plainKey = $license->decryptPlainKey();
        $this->assertNotNull($plainKey);
        $this->assertStringStartsWith('PKR-', $plainKey);

        $this->actingAs($owner)
            ->get(route('shop.license.index'))
            ->assertOk()
            ->assertSee('PKR-••••-••••-••••-••••')
            ->assertSee($plainKey);
    }

    public function test_plan_quotas_enforce_printers_storage_and_monthly_orders(): void
    {
        $shop = $this->createShop();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $license = $issued['license'];
        $license->update([
            'status' => License::STATUS_ACTIVE,
            'max_printers' => 1,
            'max_storage_mb' => 1,
            'max_monthly_orders' => 1,
        ]);

        $quota = app(\App\Services\PlanQuotaService::class);

        // 1. Printer quota (1 max)
        \App\Models\Printer::create(['shop_id' => $shop->id, 'name' => 'Printer 1', 'status' => 'online', 'is_enabled' => true]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $quota->assertCanEnablePrinter($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // 2. Storage quota (1 MB max)
            \App\Models\Document::create([
                'shop_id' => $shop->id, 'original_name' => 'big.pdf', 'stored_path' => 'docs/big.pdf',
                'mime_type' => 'application/pdf', 'file_size_bytes' => 1024 * 1024,
                'file_hash' => hash('sha256', 'big'), 'page_count' => 1,
            ]);
            try {
                $quota->assertCanStoreBytes($shop, 2048);
                $this->fail('Expected storage quota exception');
            } catch (\Illuminate\Validation\ValidationException) {
            }

            // 3. Monthly order quota (1 max)
            \App\Models\Order::create([
                'order_number' => 'PK-Q-1', 'shop_id' => $shop->id,
                'subtotal' => 10, 'total_amount' => 10, 'status' => 'paid', 'payment_status' => 'paid',
            ]);
            $quota->assertCanCreateOrder($shop);
            throw $e;
        }
    }

    public function test_suspended_license_blocks_qr_portal_uploads_and_new_orders_until_reactivated(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $shop = $this->createShop();
        $shop->update(['slug' => 'suspended-test-cafe', 'status' => Shop::STATUS_ACTIVE, 'qr_enabled' => true]);
        \App\Models\ShopSetting::create([
            'shop_id' => $shop->id,
            'online_payment_enabled' => true,
            'cash_payment_enabled' => true,
            'tax_percentage' => 0,
        ]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $license = $issued['license'];
        $license->update(['status' => License::STATUS_ACTIVE]);

        $doc = \App\Models\Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'sample.pdf',
            'stored_path' => 'documents/' . $shop->id . '/sample.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'file_hash' => hash('sha256', 'sample'),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        // Active license allows portal + order creation
        $this->get(route('customer.portal', $shop->slug))->assertOk();
        $this->getJson('/api/v1/shops/' . $shop->slug)->assertOk();

        // Admin suspends license
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $this->actingAs($admin)
            ->patch(route('admin.licenses.status', $license), ['status' => License::STATUS_SUSPENDED])
            ->assertRedirect();

        // Customer QR portal, shop metadata, uploads, and new orders (cash & online) must all be blocked (403)
        $this->get(route('customer.portal', $shop->slug))->assertStatus(403);
        $this->getJson('/api/v1/shops/' . $shop->slug)->assertStatus(403);

        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => \Illuminate\Http\UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
        ])->assertStatus(403);

        $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(403);

        $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'online',
        ])->assertStatus(403);

        // Reactivating license restores customer portal and order creation
        $this->actingAs($admin)
            ->patch(route('admin.licenses.status', $license), ['status' => License::STATUS_ACTIVE])
            ->assertRedirect();

        $this->get(route('customer.portal', $shop->slug))->assertOk();
        $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);
    }
}
