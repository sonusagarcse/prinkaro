<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_public_and_auth_pages_render_successfully(): void
    {
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('<title>EazyPrynt – QR Print Ordering &amp; Online Printing Platform</title>', false)
            ->assertSee('EazyPrynt is an online print ordering platform for local print shops.', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('"@type":"SoftwareApplication"', false)
            ->assertDontSee('EasyPrint')
            ->assertDontSee('EazyPrint')
            ->assertDontSee('Easy Prynt');

        $this->get('/about')->assertStatus(200)->assertSee('About EazyPrynt');
        $this->get('/contact')->assertStatus(200)->assertSee('Contact EazyPrynt Support');
        $this->get('/login')->assertStatus(200)->assertSee('Sign in to your account');
        $this->get('/register')->assertStatus(200)->assertSee('Create EazyPrynt Account');
    }

    public function test_sitemap_and_legal_compliance_pages_render_properly(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $activeShop = \App\Models\Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Public QR Print Shop',
            'slug' => 'public-qr-shop',
            'mobile' => '9876543210',
            'address' => 'Main Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => \App\Models\Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        $disabledShop = \App\Models\Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Disabled QR Shop',
            'slug' => 'disabled-qr-shop',
            'mobile' => '9876543211',
            'address' => 'Side Lane',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => \App\Models\Shop::STATUS_ACTIVE,
            'qr_enabled' => false,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Terms &amp; Conditions', false)
            ->assertSee('Privacy Policy')
            ->assertSee('Refund &amp; Return Policy', false)
            ->assertSee('Delivery Policy')
            ->assertSee('Sitemap');

        $this->get(route('terms'))->assertOk()->assertSee('Terms &amp; Conditions', false);
        $this->get(route('privacy'))->assertOk()->assertSee('Privacy Policy');
        $this->get(route('refund'))->assertOk()->assertSee('Refund, Cancellation &amp; Return Policy', false);
        $this->get(route('shipping'))->assertOk()->assertSee('Shipping, Delivery &amp; Pickup Policy', false);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee('Public QR Print Shop')
            ->assertDontSee('Disabled QR Shop');

        $xml = $this->get(route('sitemap.xml'));
        $xml->assertOk();
        $this->assertStringContainsString('application/xml', (string) $xml->headers->get('Content-Type'));
        $xml->assertSee('<urlset', false)
            ->assertSee(route('terms'), false)
            ->assertSee(route('privacy'), false)
            ->assertSee(route('refund'), false)
            ->assertSee(route('shipping'), false)
            ->assertSee('/shop/' . $activeShop->slug, false)
            ->assertDontSee('/shop/' . $disabledShop->slug, false);

        // Dynamic robots.txt serves absolute sitemap URL and blocks admin/private URLs
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /admin/')
            ->assertSee('Sitemap: ' . route('sitemap.xml'));

        // Homepage SEO meta tags, Open Graph, Canonical, and JSON-LD (SoftwareApplication + Organization + FAQPage)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<meta name="description"', false)
            ->assertSee('<link rel="canonical" href="' . route('home') . '"', false)
            ->assertSee('<meta property="og:title"', false)
            ->assertSee('SoftwareApplication', false)
            ->assertSee('FAQPage', false);

        // Secondary page BreadcrumbList schema & LocalBusiness schema on active shop QR portal
        $this->get(route('about'))
            ->assertOk()
            ->assertSee('BreadcrumbList', false);

        $this->get(route('customer.portal', $activeShop->slug))
            ->assertOk()
            ->assertSee('LocalBusiness', false)
            ->assertSee('Patna, Bihar');

        // Admin dashboard enforces noindex
        $admin = User::where('email', 'admin@printkaro.in')->first();
        if ($admin) {
            $this->actingAs($admin)->get(route('admin.dashboard'))
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }
    }

    public function test_user_can_register_as_shop_owner_and_is_redirected_to_shop_dashboard(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('name="country_code"', false)
            ->assertSee('value="+91" selected', false)
            ->assertSee('name="terms"', false)
            ->assertSee(route('terms'), false)
            ->assertSee(route('privacy'), false);

        $this->post('/register', [
            'account_type' => 'shop_owner',
            'name' => 'Ramesh Kumar',
            'email' => 'ramesh@imamganj.in',
            'country_code' => '+91',
            'phone' => '9876543210',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
        ])->assertSessionHasErrors('terms');

        $response = $this->post('/register', [
            'account_type' => 'shop_owner',
            'name' => 'Ramesh Kumar',
            'email' => 'ramesh@imamganj.in',
            'country_code' => '+91',
            'phone' => '9876543210',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('shop.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'ramesh@imamganj.in')->first();
        $this->assertNotNull($user);
        $this->assertSame('+919876543210', $user->phone);
        $this->assertTrue($user->hasRole(Role::SHOP_OWNER));
        $this->assertTrue($user->hasPermission('shop.pricing.manage'));
        $this->assertFalse($user->hasPermission('admin.shops.manage'));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->id,
            'event' => 'auth.register',
        ]);
    }

    public function test_role_based_access_control_enforces_dashboard_boundaries(): void
    {
        $superAdminRole = Role::where('slug', Role::SUPER_ADMIN)->first();
        $shopOwnerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $customerRole = Role::where('slug', Role::CUSTOMER)->first();

        $admin = User::factory()->create(['role_id' => $superAdminRole->id, 'is_active' => true]);
        $shopOwner = User::factory()->create(['role_id' => $shopOwnerRole->id, 'is_active' => true]);
        $shop = \App\Models\Shop::create([
            'owner_id' => $shopOwner->id,
            'name' => 'Test RBAC Shop',
            'mobile' => '9999999990',
            'address' => 'Test Addr',
            'city' => 'Delhi',
            'district' => 'Delhi',
            'state' => 'Delhi',
            'pin_code' => '110001',
        ]);
        $shopOwner->update(['current_shop_id' => $shop->id]);
        $customer = User::factory()->create(['role_id' => $customerRole->id, 'is_active' => true]);

        $this->actingAs($customer)->get(route('admin.dashboard'))->assertStatus(403);
        $this->actingAs($customer)->get(route('shop.dashboard'))->assertStatus(403);
        $this->actingAs($customer)->get(route('customer.dashboard'))->assertStatus(200);

        $this->actingAs($shopOwner)->get(route('admin.dashboard'))->assertStatus(403);
        $this->actingAs($shopOwner)->followingRedirects()->get(route('shop.dashboard'))->assertStatus(200);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertStatus(200);
    }

    public function test_suspended_user_cannot_login_or_access_protected_routes(): void
    {
        $customerRole = Role::where('slug', Role::CUSTOMER)->first();
        $user = User::factory()->create([
            'email' => 'blocked@example.com',
            'password' => Hash::make('Secret@123'),
            'role_id' => $customerRole->id,
            'is_active' => false,
        ]);

        $response = $this->post('/login', [
            'email' => 'blocked@example.com',
            'password' => 'Secret@123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get(route('customer.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_api_auth_register_login_me_and_logout_flow(): void
    {
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'API Customer',
            'email' => 'apicust@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'account_type' => 'customer',
        ]);

        $reg->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', Role::CUSTOMER);

        $token = $reg->json('data.token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('data.email', 'apicust@example.com');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }
}
