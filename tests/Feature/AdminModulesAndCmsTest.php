<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\MerchantAccount;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminModulesAndCmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createSuperAdmin(): User
    {
        $role = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    public function test_admin_can_update_frontend_cms_and_website_renders_dynamic_content(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->put(route('admin.cms.update'), [
                'frontend' => [
                    'site_brand_name' => 'PrintKaro Pro',
                    'announcement_banner' => 'Diwali Special: 20% Off Starter Plan!',
                    'hero_title_line1' => 'Smart QR Printing.',
                    'contact_phone' => '+91 90000 11111',
                    'contact_email' => 'care@printkaro.in',
                    'about_headline' => 'Built for Modern Print Shops',
                ],
            ])
            ->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('PrintKaro Pro')
            ->assertSee('Diwali Special: 20% Off Starter Plan!')
            ->assertSee('Smart QR Printing.')
            ->assertSee('+91 90000 11111');

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Built for Modern Print Shops');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('care@printkaro.in')
            ->assertSee('+91 90000 11111');
    }

    public function test_admin_can_configure_razorpay_settings_with_encrypted_secrets(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->put(route('admin.razorpay.update'), [
                'razorpay_enabled' => '1',
                'razorpay_mode' => 'live',
                'razorpay_key_id' => 'rzp_live_admin_key_123',
                'razorpay_key_secret' => 'super_secret_live_456',
                'razorpay_webhook_secret' => 'whsec_live_789',
                'razorpay_route_enabled' => '1',
                'default_commission_type' => 'zero',
                'default_commission_value' => '0',
            ])
            ->assertRedirect();

        $secretRow = SystemSetting::where('key', 'razorpay_key_secret')->firstOrFail();
        $this->assertTrue($secretRow->is_encrypted);
        $this->assertNotEquals('super_secret_live_456', $secretRow->value);
        $this->assertEquals('super_secret_live_456', SystemSetting::getValue('razorpay_key_secret'));
        $this->assertEquals('rzp_live_admin_key_123', config('services.razorpay.key_id'));
        $this->assertEquals('whsec_live_789', config('services.razorpay.webhook_secret'));
        $this->assertTrue(\App\Services\SiteSettingsService::isGatewayEnabled());

        // Turn gateway OFF
        $this->actingAs($admin)
            ->put(route('admin.razorpay.update'), [
                'razorpay_mode' => 'off',
                'default_commission_type' => 'zero',
            ])
            ->assertRedirect();

        $this->assertFalse(\App\Services\SiteSettingsService::isGatewayEnabled());
        $this->actingAs($admin)
            ->get(route('admin.razorpay.index'))
            ->assertOk()
            ->assertSee('GATEWAY OFF');

        // Bypass mode queues print job directly without Razorpay
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id, 'name' => 'Bypass Cafe', 'mobile' => '9876500000',
            'address' => 'Road', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE, 'qr_enabled' => true,
        ]);
        $doc = Document::create([
            'shop_id' => $shop->id, 'original_name' => 'test.pdf', 'stored_path' => 'documents/test.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 1024, 'file_hash' => hash('sha256', 'test'), 'page_count' => 2,
        ]);

        $res = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.gateway_bypassed', true);

        $this->assertDatabaseHas('print_jobs', [
            'order_id' => $res->json('data.order_id'),
            'status' => PrintJob::STATUS_QUEUED,
        ]);
    }

    public function test_admin_can_inspect_merchant_kyc_details_and_inquiries(): void
    {
        $admin = $this->createSuperAdmin();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Patna Cyber Hub',
            'mobile' => '9876543210',
            'address' => 'Boring Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
        ]);

        $account = MerchantAccount::create([
            'shop_id' => $shop->id,
            'provider' => 'razorpay_route',
            'business_name' => 'Patna Cyber Hub Pvt',
            'owner_name' => 'Raju Kumar',
            'mobile' => '9876543210',
            'email' => 'raju@example.com',
            'business_type' => 'proprietorship',
            'pan_encrypted' => Crypt::encryptString('ABCDE1234F'),
            'pan_masked' => 'XXXXXX234F',
            'bank_account_last4' => '7890',
            'bank_account_encrypted' => Crypt::encryptString('1234567890'),
            'ifsc_code' => 'SBIN0001234',
            'beneficiary_name' => 'Raju Kumar',
            'kyc_status' => MerchantAccount::STATUS_VERIFICATION_IN_PROGRESS,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.kyc.index'))
            ->assertOk()
            ->assertSee('Patna Cyber Hub Pvt')
            ->assertSee('XXXXXX234F');

        // Masked by default
        $this->actingAs($admin)
            ->get(route('admin.kyc.show', $account))
            ->assertOk()
            ->assertSee('XXXXXX234F')
            ->assertDontSee('ABCDE1234F');

        // Reveal decrypted PAN & Bank for verification
        $this->actingAs($admin)
            ->get(route('admin.kyc.show', ['account' => $account, 'reveal' => 1]))
            ->assertOk()
            ->assertSee('ABCDE1234F')
            ->assertSee('1234567890');

        // Contact inquiry shows in admin inquiries
        $this->post(route('contact.submit'), [
            'name' => 'Amit',
            'phone' => '9988776655',
            'email' => 'amit@example.com',
            'message' => 'Need help setting up Canon printer',
        ])->assertRedirect();

        $this->actingAs($admin)
            ->get(route('admin.inquiries.index'))
            ->assertOk()
            ->assertSee('Need help setting up Canon printer');

        // Non-admin blocked
        $this->actingAs($owner)->get(route('admin.cms.index'))->assertStatus(403);
        $this->actingAs($owner)->get(route('admin.razorpay.index'))->assertStatus(403);
        $this->actingAs($owner)->get(route('admin.kyc.index'))->assertStatus(403);

        // Admin can view full shop details and reset owner password
        $this->actingAs($admin)
            ->get(route('admin.shops.show', $shop))
            ->assertOk()
            ->assertSee('Patna Cyber Hub')
            ->assertSee($owner->email)
            ->assertSee('9876543210');

        $this->actingAs($admin)
            ->post(route('admin.shops.reset-password', $shop), ['new_password' => 'NewPass123!'])
            ->assertRedirect();

        $this->assertTrue(Hash::check('NewPass123!', $owner->fresh()->password));
    }

    public function test_admin_can_auto_sync_latest_agent_release_from_github(): void
    {
        $fakeExe = str_repeat('MZ', 1024);
        Http::fake([
            'https://api.github.com/repos/sonusagarcse/prinkaro/releases/latest' => Http::response([
                'tag_name' => 'v1.0.9',
                'assets' => [
                    [
                        'name' => 'PrintKaro-Agent.exe',
                        'browser_download_url' => 'https://objects.githubusercontent.com/fake/PrintKaro-Agent.exe',
                    ],
                ],
            ], 200),
            'https://objects.githubusercontent.com/fake/PrintKaro-Agent.exe' => Http::response($fakeExe, 200),
        ]);

        $tempDest = storage_path('framework/testing/PrintKaro-Agent-test.exe');
        @unlink($tempDest);

        $res = app(\App\Services\AgentReleaseSyncService::class)->syncFromGitHub(true, $tempDest);

        $this->assertTrue($res['updated']);
        $this->assertEquals('1.0.9', $res['version']);
        $this->assertFileExists($tempDest);
        $this->assertEquals('1.0.9', SystemSetting::getValue('agent_latest_version'));

        @unlink($tempDest);
    }

    public function test_admin_can_run_database_migrations_from_admin_panel(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Database Migrations');

        $this->actingAs($admin)
            ->post(route('admin.system.migrate'))
            ->assertRedirect()
            ->assertSessionHas('success');
    }
}
