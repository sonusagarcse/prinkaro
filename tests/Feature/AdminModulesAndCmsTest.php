<?php

namespace Tests\Feature;

use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\MerchantAccount;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\PlatformMailer;
use App\Services\SiteSettingsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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
                    'stat_1_value' => '850+',
                    'stat_1_label' => 'Active Cyber Cafes',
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
            ->assertSee('id="epHero3dAnchor"', false)
            ->assertSee('id="pj3dViewport"', false)
            ->assertSee('id="register-shop-video"', false)
            ->assertSee('How to Register Your Shop')
            ->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0', false)
            ->assertSee('https://youtube.com/@eazyprynt', false)
            ->assertSee('https://instagram.com/eazyprynt', false)
            ->assertSee('https://facebook.com/eazyprynt', false)
            ->assertSee('https://x.com/eazyprynt', false)
            ->assertSee('has-announcement', false)
            ->assertSee('Smart QR Printing.')
            ->assertSee('850+')
            ->assertSee('Active Cyber Cafes')
            ->assertSee('data-stat-target="850+"', false)
            ->assertSee('+91 90000 11111');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('ep-social-links', false)
            ->assertSee('https://youtube.com/@eazyprynt', false)
            ->assertSee('https://instagram.com/eazyprynt', false)
            ->assertSee('https://facebook.com/eazyprynt', false)
            ->assertSee('https://x.com/eazyprynt', false)
            ->assertSee('https://wa.me/919000011111', false)
            ->assertSee('bi-whatsapp', false);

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

    public function test_admin_auto_sync_extracts_onedir_delta_zip_safely(): void
    {
        $fakeExe = str_repeat('MZ', 1024);
        $tempZipPath = storage_path('framework/testing/fake-onedir.zip');
        @unlink($tempZipPath);
        @mkdir(dirname($tempZipPath), 0755, true);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tempZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $manifestJson = json_encode([
            'version' => '1.1.5',
            'total_files' => 1,
            'total_bytes' => strlen($fakeExe),
            'files' => [
                ['path' => 'EazyPrynt-Agent.exe', 'size' => strlen($fakeExe), 'sha256' => hash('sha256', $fakeExe)],
            ],
        ]);
        $zip->addFromString('EazyPrynt-Agent.exe', $fakeExe);
        $zip->addFromString('onedir-manifest.json', (string) $manifestJson);
        $zip->close();
        $zipBytes = (string) file_get_contents($tempZipPath);

        Http::fake([
            'https://api.github.com/repos/sonusagarcse/prinkaro/releases/latest' => Http::response([
                'tag_name' => 'v1.1.5',
                'assets' => [
                    [
                        'name' => 'EazyPrynt-Agent-Setup-v1.1.5.exe',
                        'browser_download_url' => 'https://objects.githubusercontent.com/fake/EazyPrynt-Agent-Setup-v1.1.5.exe',
                    ],
                    [
                        'name' => 'EazyPrynt-Agent-v1.1.5-onedir.zip',
                        'browser_download_url' => 'https://objects.githubusercontent.com/fake/EazyPrynt-Agent-v1.1.5-onedir.zip',
                    ],
                ],
            ], 200),
            'https://objects.githubusercontent.com/fake/EazyPrynt-Agent-Setup-v1.1.5.exe' => Http::response($fakeExe, 200),
            'https://objects.githubusercontent.com/fake/EazyPrynt-Agent-v1.1.5-onedir.zip' => Http::response($zipBytes, 200),
        ]);

        $tempExeDest = storage_path('framework/testing/EazyPrynt-Setup-test.exe');
        $tempOnedir = storage_path('framework/testing/EazyPrynt-Onedir-test');
        @unlink($tempExeDest);

        $res = app(\App\Services\AgentReleaseSyncService::class)->syncFromGitHub(true, $tempExeDest, $tempOnedir);

        $this->assertTrue($res['updated']);
        $this->assertTrue($res['delta_synced']);
        $this->assertSame('1.1.5', $res['version']);
        $this->assertFileExists($tempOnedir . DIRECTORY_SEPARATOR . 'onedir-manifest.json');
        $this->assertFileExists($tempOnedir . DIRECTORY_SEPARATOR . 'EazyPrynt-Agent.exe');

        @unlink($tempZipPath);
        @unlink($tempExeDest);
        @unlink($tempOnedir . DIRECTORY_SEPARATOR . 'onedir-manifest.json');
        @unlink($tempOnedir . DIRECTORY_SEPARATOR . 'EazyPrynt-Agent.exe');
        @rmdir($tempOnedir);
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
            ->followingRedirects()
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
            ->followingRedirects()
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

    public function test_admin_can_configure_encrypted_smtp_settings_and_send_test_email(): void
    {
        $admin = $this->createSuperAdmin();

        // When SMTP is not enabled/configured, PlatformMailer returns false safely
        $this->assertFalse(SiteSettingsService::isMailConfigured());
        $this->assertFalse(PlatformMailer::sendSafely(
            'shop@example.com',
            new SystemNotificationMail('Sub', 'Heading', 'Body')
        ));

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('SMTP &amp; Email Configuration', false)
            ->assertSee('Send Test Email');

        // Save SMTP credentials with SSL (Port 465 -> smtps scheme)
        $this->actingAs($admin)
            ->put(route('admin.settings.mail.update'), [
                'mail_enabled' => '1',
                'mail_host' => 'smtp.hostinger.com',
                'mail_port' => 465,
                'mail_encryption' => 'ssl',
                'mail_username' => 'noreply@eazyprynt.in',
                'mail_password' => 'super-secret-smtp-pass-987',
                'mail_from_address' => 'noreply@eazyprynt.in',
                'mail_from_name' => 'EazyPrynt Mailer',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $storedRow = SystemSetting::where('key', 'mail_password')->firstOrFail();
        $this->assertTrue($storedRow->is_encrypted);
        $this->assertNotSame('super-secret-smtp-pass-987', $storedRow->value);
        $this->assertSame('super-secret-smtp-pass-987', Crypt::decryptString($storedRow->value));

        // Password must never leak in HTML output or platform general loop
        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('SMTP Active')
            ->assertSee('Saved Encrypted')
            ->assertDontSee('super-secret-smtp-pass-987')
            ->assertDontSee('MAIL HOST');

        // Updating other SMTP fields with blank password keeps existing encrypted secret intact
        $this->actingAs($admin)
            ->put(route('admin.settings.mail.update'), [
                'mail_enabled' => '1',
                'mail_host' => 'smtp.gmail.com',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => 'alerts@eazyprynt.in',
                'mail_password' => '',
                'mail_from_address' => 'alerts@eazyprynt.in',
                'mail_from_name' => 'EazyPrynt Alerts',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('super-secret-smtp-pass-987', SystemSetting::getValue('mail_password'));

        // Verify runtime sync maps TLS + Port 587 to smtp scheme with auto_tls=true
        SiteSettingsService::syncRuntimeMailConfig(true);
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertTrue((bool) config('mail.mailers.smtp.auto_tls'));
        $this->assertSame('alerts@eazyprynt.in', config('mail.mailers.smtp.username'));
        $this->assertSame('super-secret-smtp-pass-987', config('mail.mailers.smtp.password'));
        $this->assertSame('alerts@eazyprynt.in', config('mail.from.address'));
        $this->assertSame('EazyPrynt Alerts', config('mail.from.name'));

        // Test email endpoint sends branded SystemNotificationMail
        Mail::fake();

        $this->actingAs($admin)
            ->post(route('admin.settings.mail.test'), [
                'test_email' => 'owner@cybercafe.in',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(SystemNotificationMail::class, function (SystemNotificationMail $mail) {
            return $mail->hasTo('owner@cybercafe.in')
                && str_contains($mail->emailSubject, 'SMTP Test Email')
                && str_contains($mail->render(), 'SMTP Email Configuration Verified');
        });

        // PlatformMailer helper dispatches cleanly when configured
        $this->assertTrue(PlatformMailer::sendSafely(
            'shopowner@example.com',
            new SystemNotificationMail(
                emailSubject: 'Welcome Shop',
                heading: 'Shop Activated',
                introLine: 'Your shop QR portal is live.',
                details: ['Plan' => 'Pro Monthly'],
                actionText: 'Go to Dashboard',
                actionUrl: 'https://eazyprynt.in/shop/dashboard',
            )
        ));

        Mail::assertSent(SystemNotificationMail::class, fn (SystemNotificationMail $m) => $m->hasTo('shopowner@example.com'));

        $audit = AuditLog::where('event', 'admin.mail_settings.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertArrayNotHasKey('mail_password', $audit->new_values ?? []);
        $this->assertSame('smtp.gmail.com', $audit->new_values['host'] ?? null);

        // Clearing saved password leaves it blank safely
        $this->actingAs($admin)
            ->put(route('admin.settings.mail.update'), [
                'mail_enabled' => '1',
                'mail_host' => 'smtp.gmail.com',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => '',
                'clear_mail_password' => '1',
                'mail_from_address' => 'alerts@eazyprynt.in',
                'mail_from_name' => 'EazyPrynt Alerts',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('', (string) SystemSetting::getValue('mail_password'));
    }

    public function test_admin_can_manage_monthly_yearly_lifetime_plans_and_save_percent(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = \App\Models\LicensePlan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'description' => 'Starter test plan',
            'price_monthly' => 299,
            'price_quarterly' => 799,
            'price_half_yearly' => 1499,
            'price_annual' => 2999,
            'price_lifetime' => 6999,
            'max_devices' => 1,
            'max_printers' => 2,
            'max_storage_mb' => 1024,
            'max_monthly_orders' => 500,
            'is_active' => true,
            'is_demo' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.plans.index'))
            ->assertOk()
            ->assertSee('Billing Cycle Tabs &amp; Yearly Discount Badge', false)
            ->assertSee('Lifetime (₹)');

        $this->actingAs($admin)
            ->put(route('admin.plans.display.update'), [
                'plan_show_monthly' => '1',
                'plan_show_yearly' => '1',
                'plan_show_lifetime' => '1',
                'plan_yearly_save_percent' => 25,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->put(route('admin.plans.update', $plan), [
                'price_monthly' => 349,
                'price_annual' => 3149,
                'price_lifetime' => 7999,
                'max_devices' => 1,
                'max_printers' => 2,
                'max_storage_mb' => 1024,
                'max_monthly_orders' => 500,
                'is_active' => '1',
                'is_popular' => '1',
                'features_included_text' => "Auto Print Software\nPersonalized Shop QR\nQR Poster Generator",
                'features_excluded_text' => "Multi-Branch Support\nPriority WhatsApp Support",
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $plan->refresh();
        $this->assertEquals(3149.0, (float) $plan->price_annual);
        $this->assertEquals(7999.0, (float) $plan->price_lifetime);
        $this->assertTrue((bool) $plan->is_popular);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Monthly')
            ->assertSee('Yearly')
            ->assertSee('Save 25%')
            ->assertSee('Lifetime')
            ->assertSee('data-lifetime="₹7,999"', false)
            ->assertSee('MOST POPULAR')
            ->assertSee('Auto Print Software')
            ->assertSee('QR Poster Generator')
            ->assertSee('Priority WhatsApp Support');
    }

    public function test_admin_can_reset_shop_online_transactions_after_email_otp_verification(): void
    {
        $admin = $this->createSuperAdmin();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Demo Reset Cafe',
            'slug' => 'demo-reset-cafe',
            'mobile' => '9876501234',
            'address' => 'Main Market',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);

        $onlineOrder = \App\Models\Order::create([
            'order_number' => 'ORD-ONLINE-001',
            'shop_id' => $shop->id,
            'payment_mode' => 'online',
            'payment_method' => 'online',
            'payment_status' => 'paid',
            'status' => 'completed',
            'subtotal' => 20,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 20,
            'currency' => 'INR',
        ]);

        $cashOrder = \App\Models\Order::create([
            'order_number' => 'ORD-CASH-001',
            'shop_id' => $shop->id,
            'payment_mode' => 'cash',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'status' => 'completed',
            'subtotal' => 15,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 15,
            'currency' => 'INR',
        ]);

        \App\Models\Payment::create([
            'order_id' => $onlineOrder->id,
            'shop_id' => $shop->id,
            'gateway_order_id' => 'rzp_order_demo_1',
            'gateway_payment_id' => 'pay_demo_1',
            'amount' => 20,
            'currency' => 'INR',
            'status' => \App\Models\Payment::STATUS_SUCCESS,
        ]);

        \App\Models\ShopRevenueEntry::create([
            'shop_id' => $shop->id,
            'order_id' => $onlineOrder->id,
            'payment_mode' => 'online',
            'revenue_event' => 'online_print_authorized',
            'amount' => 20,
            'recorded_at' => now(),
        ]);

        \App\Models\ShopRevenueEntry::create([
            'shop_id' => $shop->id,
            'order_id' => $cashOrder->id,
            'payment_mode' => 'cash',
            'revenue_event' => 'cash_print_approved',
            'amount' => 15,
            'recorded_at' => now(),
        ]);

        Mail::fake();
        $capturedOtp = null;

        $this->actingAs($admin)
            ->postJson(route('admin.shops.reset-online.send-otp', $shop))
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertSent(SystemNotificationMail::class, function (SystemNotificationMail $mail) use (&$capturedOtp) {
            if (!$mail->hasTo('sonusagarpoly@gmail.com')) {
                return false;
            }
            $capturedOtp = $mail->details['Verification OTP'] ?? null;

            return is_string($capturedOtp) && preg_match('/^\d{6}$/', $capturedOtp) === 1;
        });

        $this->assertNotNull($capturedOtp);

        // Wrong OTP must fail and preserve all online records
        $this->actingAs($admin)
            ->post(route('admin.shops.reset-online.confirm', $shop), [
                'otp' => '000000',
                'reset_reason' => 'Test wrong otp',
            ])
            ->assertSessionHasErrors('otp');

        $this->assertDatabaseHas('orders', ['id' => $onlineOrder->id]);

        // Valid OTP clears online records while preserving cash records
        $this->actingAs($admin)
            ->post(route('admin.shops.reset-online.confirm', $shop), [
                'otp' => $capturedOtp,
                'reset_reason' => 'Onboarding live demo cleanup',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('orders', ['id' => $onlineOrder->id]);
        $this->assertDatabaseHas('orders', ['id' => $cashOrder->id]);
        $this->assertSame(0, \App\Models\Payment::where('shop_id', $shop->id)->count());
        $this->assertSame(0, \App\Models\ShopRevenueEntry::where('shop_id', $shop->id)->where('payment_mode', 'online')->count());
        $this->assertSame(1, \App\Models\ShopRevenueEntry::where('shop_id', $shop->id)->where('payment_mode', 'cash')->count());
    }

    public function test_admin_shops_displays_glassmorphic_plan_cards_and_filters_demo_vs_paid_shops(): void
    {
        $adminRole = \App\Models\Role::where('slug', \App\Models\Role::SUPER_ADMIN)->firstOrFail();
        $ownerRole = \App\Models\Role::where('slug', \App\Models\Role::SHOP_OWNER)->firstOrFail();
        $admin = \App\Models\User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $this->seed(\Database\Seeders\LicensePlanSeeder::class);
        $paidPlan = \App\Models\LicensePlan::where('slug', 'starter')->firstOrFail();
        $demoPlan = \App\Models\LicensePlan::activeDemoPlan()
            ?: \App\Models\LicensePlan::where('is_demo', true)->firstOrFail();

        $paidOwner = \App\Models\User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $paidShop = \App\Models\Shop::create([
            'owner_id' => $paidOwner->id,
            'name' => 'Paid Print Hub',
            'mobile' => '9000000001',
            'address' => 'Road 1',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => \App\Models\Shop::STATUS_ACTIVE,
        ]);
        app(\App\Services\LicenseService::class)->issueLicense($paidShop, $paidPlan, 'monthly');

        $demoOwner = \App\Models\User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $demoShop = \App\Models\Shop::create([
            'owner_id' => $demoOwner->id,
            'name' => 'Demo Trial Cafe',
            'mobile' => '9000000002',
            'address' => 'Road 2',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => \App\Models\Shop::STATUS_ACTIVE,
        ]);
        app(\App\Services\LicenseService::class)->claimDemoPlan($demoShop, $demoPlan);

        $freeOwner = \App\Models\User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        \App\Models\Shop::create([
            'owner_id' => $freeOwner->id,
            'name' => 'Unlicensed Desk',
            'mobile' => '9000000003',
            'address' => 'Road 3',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => \App\Models\Shop::STATUS_ACTIVE,
        ]);

        // All view shows glass summary cards and all 3 shops
        $this->actingAs($admin)
            ->get(route('admin.shops.index'))
            ->assertOk()
            ->assertSee('Plan Purchased')
            ->assertSee('Demo Plan')
            ->assertSee('No Plan Yet')
            ->assertSee('Paid Print Hub')
            ->assertSee('Demo Trial Cafe')
            ->assertSee('Unlicensed Desk');

        // Filter: paid
        $this->actingAs($admin)
            ->get(route('admin.shops.index', ['plan_filter' => 'paid']))
            ->assertOk()
            ->assertSee('Paid Print Hub')
            ->assertDontSee('Demo Trial Cafe')
            ->assertDontSee('Unlicensed Desk');

        // Filter: demo
        $this->actingAs($admin)
            ->get(route('admin.shops.index', ['plan_filter' => 'demo']))
            ->assertOk()
            ->assertSee('Demo Trial Cafe')
            ->assertDontSee('Paid Print Hub')
            ->assertDontSee('Unlicensed Desk');

        // Filter: none
        $this->actingAs($admin)
            ->get(route('admin.shops.index', ['plan_filter' => 'none']))
            ->assertOk()
            ->assertSee('Unlicensed Desk')
            ->assertDontSee('Paid Print Hub')
            ->assertDontSee('Demo Trial Cafe');

        // Incomplete registration user (registered on /register, dropped off on /shop/onboarding)
        $dropOffUser = \App\Models\User::factory()->create([
            'name' => 'Ramesh Dropoff',
            'email' => 'ramesh.dropoff@example.com',
            'phone' => '9876501234',
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        // Total shops remains 3 (strictly onboarded shops only), while pending_onboarding count = 1
        $this->actingAs($admin)
            ->get(route('admin.shops.index'))
            ->assertOk()
            ->assertViewHas('summaryCounts', fn ($counts) => $counts['total'] === 3 && $counts['pending_onboarding'] === 1)
            ->assertSee('Pending Setup')
            ->assertDontSee('ramesh.dropoff@example.com');

        // Filter: pending_onboarding shows drop-off user's contact & follow-up actions, excludes onboarded owners
        $this->actingAs($admin)
            ->get(route('admin.shops.index', ['plan_filter' => 'pending_onboarding']))
            ->assertOk()
            ->assertSee('Ramesh Dropoff')
            ->assertSee('ramesh.dropoff@example.com')
            ->assertSee('9876501234')
            ->assertSee('https://wa.me/919876501234')
            ->assertSee(route('admin.shops.pending-users.show', $dropOffUser))
            ->assertDontSee($paidOwner->email);

        // Open pending user details & reset password
        $this->actingAs($admin)
            ->get(route('admin.shops.pending-users.show', $dropOffUser))
            ->assertOk()
            ->assertSee('Ramesh Dropoff')
            ->assertSee('Set / Reset Login Password');

        $this->actingAs($admin)
            ->post(route('admin.shops.pending-users.reset-password', $dropOffUser), [
                'new_password' => 'ResetPass123!',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('ResetPass123!', $dropOffUser->fresh()->password));

        // Cannot access or reset password for an onboarded owner via pending-users routes
        $this->actingAs($admin)
            ->get(route('admin.shops.pending-users.show', $paidOwner))
            ->assertRedirect(route('admin.shops.index', ['plan_filter' => 'pending_onboarding']));

        $this->actingAs($admin)
            ->post(route('admin.shops.pending-users.reset-password', $paidOwner), [
                'new_password' => 'ResetPass123!',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Cannot delete an onboarded shop owner via pending-users cleanup
        $this->actingAs($admin)
            ->delete(route('admin.shops.pending-users.destroy', $paidOwner))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $paidOwner->id]);

        // Can cleanly remove incomplete registration lead
        $this->actingAs($admin)
            ->delete(route('admin.shops.pending-users.destroy', $dropOffUser))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $dropOffUser->id]);
    }

    public function test_admin_inquiries_view_search_and_delete_with_otp_verification(): void
    {
        $adminRole = \App\Models\Role::where('slug', \App\Models\Role::SUPER_ADMIN)->firstOrFail();
        $admin = \App\Models\User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $inq = \App\Models\AuditLog::create([
            'event' => 'public.contact_inquiry',
            'new_values' => [
                'name' => 'Amit Verma',
                'phone' => '9876543210',
                'email' => 'amit@example.com',
                'message' => 'Need help installing EazyPrynt agent on two Windows PCs.',
            ],
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inquiries.index'))
            ->assertOk()
            ->assertSee('Website Contact Inquiries')
            ->assertSee('Amit Verma')
            ->assertSee('View')
            ->assertSee('Delete');

        \Illuminate\Support\Facades\Mail::fake();

        $this->actingAs($admin)
            ->postJson(route('admin.inquiries.delete.send-otp', $inq))
            ->assertOk()
            ->assertJsonPath('success', true);

        $capturedOtp = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SystemNotificationMail::class, function ($mail) use (&$capturedOtp) {
            $capturedOtp = $mail->details['Verification OTP'] ?? null;

            return $mail->hasTo(\App\Services\ShopOnlineResetService::CONFIRMATION_EMAIL)
                && is_string($capturedOtp)
                && strlen($capturedOtp) === 6;
        });

        $this->assertNotNull($capturedOtp);

        // Wrong OTP is rejected
        $wrongOtp = $capturedOtp === '000000' ? '111111' : '000000';
        $this->actingAs($admin)
            ->delete(route('admin.inquiries.destroy', $inq), ['otp' => $wrongOtp])
            ->assertSessionHasErrors('otp');

        $this->assertDatabaseHas('audit_logs', ['id' => $inq->id]);

        // Valid OTP deletes inquiry and records audit log
        $this->actingAs($admin)
            ->delete(route('admin.inquiries.destroy', $inq), ['otp' => $capturedOtp])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('audit_logs', ['id' => $inq->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.inquiry.deleted']);
    }

    public function test_admin_can_configure_per_mode_max_upload_limits_and_endpoints_enforce_them(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('Max File Upload Limits per Print Mode')
            ->assertSee('max_upload_mb_standard', false)
            ->assertSee('max_upload_mb_macro', false)
            ->assertSee('max_upload_mb_passport', false)
            ->assertSee('max_upload_mb_id_card', false);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'settings' => [
                    'file_retention_minutes' => 60,
                    'audit_log_retention_days' => 2,
                    'max_upload_mb_standard' => 2,
                    'max_upload_mb_macro' => 1,
                    'max_upload_mb_passport' => 5,
                    'max_upload_mb_id_card' => 1,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, SystemSetting::getMaxUploadMb('standard'));
        $this->assertSame(1, SystemSetting::getMaxUploadMb('macro'));
        $this->assertSame(5, SystemSetting::getMaxUploadMb('passport_photo'));
        $this->assertSame(1, SystemSetting::getMaxUploadMb('id_card'));

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Limit Test Shop',
            'mobile' => '9876543219',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        // Shop API exposes all 4 per-mode upload limits
        $this->getJson("/api/v1/shops/{$shop->slug}")
            ->assertOk()
            ->assertJsonPath('data.upload_limits_mb.standard', 2)
            ->assertJsonPath('data.upload_limits_mb.macro', 1)
            ->assertJsonPath('data.upload_limits_mb.passport', 5)
            ->assertJsonPath('data.upload_limits_mb.id_card', 1);

        // 3 MB valid PDF rejected in Standard (2 MB limit), accepted in Passport (5 MB limit)
        $pdfPrefix = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Count 1 /Kids [3 0 R] >>endobj\n3 0 obj<< /Type /Page >>endobj\n%%EOF\n";
        $bigPdfPayload = $pdfPrefix . str_repeat('0', (3 * 1024 * 1024) - strlen($pdfPrefix));
        $bigPdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('big.pdf', $bigPdfPayload);

        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'upload_mode' => 'standard',
            'file' => $bigPdf,
        ])->assertStatus(422)
            ->assertJsonFragment(['file' => ['File exceeds the maximum upload limit of 2 MB for this print mode.']]);

        $bigPdfForPassport = \Illuminate\Http\UploadedFile::fake()->createWithContent('big-passport.pdf', $bigPdfPayload);
        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'upload_mode' => 'passport_photo',
            'file' => $bigPdfForPassport,
        ])->assertStatus(201)
            ->assertJsonPath('success', true);

        // ID Card & Macro Print enforce 1 MB dynamic limit
        $bigImg = \Illuminate\Http\UploadedFile::fake()->image('card.jpg')->size(1500);
        $this->postJson('/api/v1/documents/upload-id-card', [
            'shop_slug' => $shop->slug,
            'front_image' => $bigImg,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('front_image');

        $this->postJson('/api/v1/documents/upload-macro-print', [
            'shop_slug' => $shop->slug,
            'images' => [$bigImg],
            'per_page' => 4,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('images.0');
    }
}
