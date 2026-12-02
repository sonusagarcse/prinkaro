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
        $this->get('/')->assertStatus(200)->assertSee('PrintKaro');
        $this->get('/about')->assertStatus(200)->assertSee('About PrintKaro');
        $this->get('/contact')->assertStatus(200)->assertSee('Contact PrintKaro Support');
        $this->get('/login')->assertStatus(200)->assertSee('Sign in to your account');
        $this->get('/register')->assertStatus(200)->assertSee('Create PrintKaro Account');
    }

    public function test_user_can_register_as_shop_owner_and_is_redirected_to_shop_dashboard(): void
    {
        $response = $this->post('/register', [
            'account_type' => 'shop_owner',
            'name' => 'Ramesh Kumar',
            'email' => 'ramesh@imamganj.in',
            'phone' => '9876543210',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
        ]);

        $response->assertRedirect(route('shop.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'ramesh@imamganj.in')->first();
        $this->assertNotNull($user);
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
        $this->actingAs($shopOwner)->get(route('shop.dashboard'))->assertStatus(200);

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
