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
                    'about_headline' => 'Built for Modern Print Shops',
                    'about_ceo_name' => 'Aarav Verma',
                    'about_ceo_message' => 'Empowering every local print shop.',
                    'about_coo_name' => 'Priya Nair',
                    'about_coo_message' => 'Delivering smooth daily operations.',
                ],
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('How to Register Your Shop (YouTube Video)')
            ->assertSee('Contact, Support &amp; Social Media Links', false);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'frontend' => [
                    'contact_phone' => '+91 90000 11111',
                    'contact_email' => 'care@printkaro.in',
                    'onboarding_video_title' => 'How to Register Your Shop',
                    'onboarding_youtube_url' => 'https://youtu.be/dQw4w9WgXcQ',
                    'social_youtube_url' => 'https://youtube.com/@eazyprynt',
                    'social_instagram_url' => 'https://instagram.com/eazyprynt',
                    'social_facebook_url' => 'https://facebook.com/eazyprynt',
                    'social_x_url' => 'https://x.com/eazyprynt',
                ],
            ])
            ->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('PrintKaro Pro')
            ->assertSee('Diwali Special: 20% Off Starter Plan!')
            ->assertSee('id="epAnnouncementBar"', false)
            ->assertSee('ep-announcement-bar', false)
            ->assertSee('id="epHeroShowcase"', false)
            ->assertSee('id="epHsPlayVoiceBtn"', false)
            ->assertSee('Easy Print par ₹40, ऑनलाइन पेमेंट प्राप्त हुए।')
            ->assertSee('id="register-shop-video"', false)
            ->assertSee('How to Register Your Shop')
            ->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0', false)
            ->assertSee('https://youtube.com/@eazyprynt', false)
            ->assertSee('https://instagram.com/eazyprynt', false)
            ->assertSee('https://facebook.com/eazyprynt', false)
            ->assertSee('https://x.com/eazyprynt', false)
            ->assertSee('has-announcement', false)
            ->assertSee('Smart QR Printing.')
            ->assertSee('+91 90000 11111');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('ep-social-links', false)
            ->assertSee('https://youtube.com/@eazyprynt', false)
            ->assertSee('https://instagram.com/eazyprynt', false)
            ->assertSee('https://facebook.com/eazyprynt', false)
            ->assertSee('https://x.com/eazyprynt', false);

        // Announcement banner also appears consistently with shining blue highlight on About, Contact & Login
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('ep-announcement-bar', false)
            ->assertSee('Diwali Special: 20% Off Starter Plan!');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('ep-announcement-bar', false)
            ->assertSee('Diwali Special: 20% Off Starter Plan!');

        // Clearing the announcement banner removes the top bar and restores default navbar layout
        $this->actingAs($admin)
            ->put(route('admin.cms.update'), [
                'frontend' => [
                    'announcement_banner' => '',
                ],
            ])
            ->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="epAnnouncementBar"', false)
            ->assertDontSee('pk-nav-shell has-announcement', false);

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Built for Modern Print Shops')
            ->assertSee('Founder &amp; CEO', false)
            ->assertSee('Aarav Verma')
            ->assertSee('Empowering every local print shop.')
            ->assertSee('Co-Founder &amp; Head of Business Operations', false)
            ->assertSee('Priya Nair')
            ->assertSee('Delivering smooth daily operations.')
            ->assertSee('id="ourTeamSection"', false)
            ->assertSee('team-cards-flex', false)
            ->assertSee('Print Agent &amp; Cloud Systems', false);

        // Enabling only 1 or 2 members in CMS shows only active members cleanly centered
        $this->actingAs($admin)
            ->put(route('admin.cms.update'), [
                'team_enabled_submitted' => '1',
                'frontend' => [
                    'about_team_1_enabled' => '1',
                    'about_team_1_name' => 'Rohan Gupta',
                    'about_team_1_role' => 'Founder',
                    'about_team_2_enabled' => '1',
                    'about_team_2_name' => 'Neha Roy',
                    'about_team_2_role' => 'Operations Head',
                    'about_team_3_enabled' => '0',
                    'about_team_4_enabled' => '0',
                ],
            ])
            ->assertRedirect();

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('data-count="2"', false)
            ->assertSee('Rohan Gupta')
            ->assertSee('Neha Roy')
            ->assertDontSee('Lead Developer');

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

        // When Razorpay gateway is OFF, online payment requests must NOT bypass payment or queue print jobs
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id, 'name' => 'NoBypass Cafe', 'mobile' => '9876500000',
            'address' => 'Road', 'city' => 'Gaya', 'district' => 'Gaya', 'state' => 'Bihar', 'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE, 'qr_enabled' => true,
        ]);
        $doc = Document::create([
            'shop_id' => $shop->id, 'original_name' => 'test.pdf', 'stored_path' => 'documents/test.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 1024, 'file_hash' => hash('sha256', 'test'), 'page_count' => 2,
        ]);

        $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'online',
        ])->assertStatus(503);

        $this->assertEquals(0, PrintJob::where('shop_id', $shop->id)->count());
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

    public function test_brand_logo_hides_brand_name_text_on_home_and_dashboard_sidebars(): void
    {
        $admin = $this->createSuperAdmin();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Logo Test Shop',
            'mobile' => '9876543210',
            'address' => 'Main Market',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        \App\Models\ShopSetting::create(['shop_id' => $shop->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        // Without logo, brand name text renders on home, admin sidebar, and shop sidebar
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<span style="color: var(--brand-primary-blue);">EazyPrynt</span>', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<div>EazyPrynt</div>', false);

        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('<span>EazyPrynt</span>', false);

        // With brand logo set, brand name text is hidden next to the logo on home & sidebars
        SystemSetting::setValue('brand_logo_path', 'images/hero-printkaro.jpg', 'frontend');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('images/hero-printkaro.jpg')
            ->assertDontSee('<span style="color: var(--brand-primary-blue);">EazyPrynt</span>', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('images/hero-printkaro.jpg')
            ->assertDontSee('<div>EazyPrynt</div>', false)
            ->assertDontSee('color: #94a3b8;">Super Admin', false);

        // Topbar maps legacy 'PrintKaro Super Admin' display name to 'Super Admin'
        $admin->update(['name' => 'PrintKaro Super Admin']);
        $this->actingAs($admin->fresh())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('PrintKaro Super Admin')
            ->assertSee('Super Admin');

        // With separate dashboard logo set, home keeps website logo while dashboards use dashboard logo
        SystemSetting::setValue('dashboard_brand_logo_path', 'images/printer-agent.jpg', 'frontend');
        if (!file_exists(public_path('images/printer-agent.jpg'))) {
            // Point to another existing public image if printer-agent.jpg isn't present
            $altImage = collect(glob(public_path('images/*.{jpg,png,svg}'), GLOB_BRACE) ?: [])
                ->map(fn ($p) => 'images/' . basename($p))
                ->first(fn ($rel) => $rel !== 'images/hero-printkaro.jpg');
            if ($altImage) {
                SystemSetting::setValue('dashboard_brand_logo_path', $altImage, 'frontend');
            }
        }

        $dashLogo = SystemSetting::getValue('dashboard_brand_logo_path');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('images/hero-printkaro.jpg')
            ->assertDontSee('<span style="color: var(--brand-primary-blue);">EazyPrynt</span>', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($dashLogo)
            ->assertDontSee('<div>EazyPrynt</div>', false);

        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee($dashLogo)
            ->assertDontSee('<span>EazyPrynt</span>', false);

        // /admin/settings exposes Dashboard Logo upload & hides gateway/CMS/agent keys even if stored under 'general'
        SystemSetting::setValue('razorpay_key_id', 'rzp_test_hidden_in_platform', 'razorpay');
        SystemSetting::setValue('payment_gateway', 'cashfree', 'razorpay');
        SystemSetting::setValue('razorpay_enabled', '1', 'general');
        SystemSetting::setValue('hero_badge', 'Should Only Live In CMS', 'general');
        SystemSetting::setValue('announcement_banner', 'CMS Banner', 'general');
        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Dashboard Logo (Dark Sidebar)')
            ->assertDontSee('RAZORPAY KEY ID')
            ->assertDontSee('RAZORPAY ENABLED')
            ->assertDontSee('PAYMENT GATEWAY')
            ->assertDontSee('HERO BADGE')
            ->assertDontSee('ANNOUNCEMENT BANNER')
            ->assertDontSee('Should Only Live In CMS')
            ->assertDontSee('rzp_test_hidden_in_platform');

        // Confirm Frontend CMS has hero_badge field cleanly
        $this->actingAs($admin)
            ->get(route('admin.cms.index'))
            ->assertOk()
            ->assertSee('Hero Badge');
    }
}
