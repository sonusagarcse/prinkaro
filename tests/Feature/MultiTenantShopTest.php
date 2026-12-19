<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_shop_owner_without_shop_is_redirected_to_onboarding_and_can_register_shop(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $this->actingAs($owner)
            ->get(route('shop.dashboard'))
            ->assertRedirect(route('shop.onboarding.create'));

        $response = $this->actingAs($owner)->post(route('shop.onboarding.store'), [
            'name' => 'Imamganj Digital Cafe',
            'mobile' => '9876543210',
            'email' => 'cafe@imamganj.in',
            'address' => 'Main Road, Imamganj',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
        ]);

        $response->assertRedirect(route('shop.setup-guide'));

        $shop = Shop::where('name', 'Imamganj Digital Cafe')->first();
        $this->assertNotNull($shop);
        $this->assertEquals('imamganj-digital-cafe', $shop->slug);
        $this->assertDatabaseHas('shop_settings', ['shop_id' => $shop->id]);
        $this->assertDatabaseHas('shop_staff', ['shop_id' => $shop->id, 'user_id' => $owner->id]);

        $this->actingAs($owner->fresh())
            ->followingRedirects()
            ->get(route('shop.dashboard'))
            ->assertStatus(200)
            ->assertSee('Imamganj Digital Cafe');
    }

    public function test_shop_owner_can_manage_profile_and_staff(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Bharat Print Hub',
            'mobile' => '9998887776',
            'address' => 'Station Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        $this->actingAs($owner)->get(route('shop.profile.edit'))
            ->assertOk()
            ->assertDontSee('name="retention_hours"', false);

        $this->actingAs($owner)->put(route('shop.profile.update'), [
            'name' => 'Bharat Print Hub Pro',
            'mobile' => '9998887776',
            'email' => 'bharat@print.in',
            'address' => 'Station Road, Gate 2',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'max_file_size_mb' => 50,
            'minimum_order_amount' => 10,
            'tax_percentage' => 18,
            'auto_approve_jobs' => 1,
            'auto_print_enabled' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'name' => 'Bharat Print Hub Pro']);
        $this->assertDatabaseHas('shop_settings', ['shop_id' => $shop->id, 'max_file_size_mb' => 50]);

        $this->actingAs($owner)->post(route('shop.staff.store'), [
            'name' => 'Suresh Operator',
            'email' => 'suresh@bharatprint.in',
            'role_slug' => Role::SHOP_OPERATOR,
            'password' => 'Operator@123',
        ])->assertRedirect();

        $staffUser = User::where('email', 'suresh@bharatprint.in')->first();
        $this->assertNotNull($staffUser);
        $this->assertDatabaseHas('shop_staff', [
            'shop_id' => $shop->id,
            'user_id' => $staffUser->id,
        ]);
    }

    public function test_strict_tenant_isolation_blocks_cross_shop_access_web_and_api(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $operatorRole = Role::where('slug', Role::SHOP_OPERATOR)->first();

        $ownerA = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $ownerB = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shopA = Shop::create([
            'owner_id' => $ownerA->id,
            'name' => 'Shop Alpha',
            'mobile' => '9000000001',
            'address' => 'Alpha Street',
            'city' => 'Delhi',
            'district' => 'New Delhi',
            'state' => 'Delhi',
            'pin_code' => '110001',
        ]);
        $ownerA->update(['current_shop_id' => $shopA->id]);

        $shopB = Shop::create([
            'owner_id' => $ownerB->id,
            'name' => 'Shop Beta',
            'mobile' => '9000000002',
            'address' => 'Beta Street',
            'city' => 'Mumbai',
            'district' => 'Mumbai',
            'state' => 'Maharashtra',
            'pin_code' => '400001',
        ]);
        $ownerB->update(['current_shop_id' => $shopB->id]);

        $staffUserA = User::factory()->create(['role_id' => $operatorRole->id, 'is_active' => true]);
        $staffA = ShopStaff::create([
            'shop_id' => $shopA->id,
            'user_id' => $staffUserA->id,
            'role_id' => $operatorRole->id,
            'is_active' => true,
        ]);

        // Owner B cannot switch to Shop A
        $this->actingAs($ownerB)->post(route('shop.switch', $shopA))->assertStatus(403);

        // Owner B cannot delete Shop A's staff
        $this->actingAs($ownerB)->delete(route('shop.staff.destroy', $staffA))->assertStatus(403);

        // Owner B cannot view Shop A via API
        $tokenB = $ownerB->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $tokenB)
            ->getJson('/api/v1/my-shops/' . $shopA->id)
            ->assertStatus(403);

        // Suspended shop blocks access
        $shopB->update(['status' => Shop::STATUS_SUSPENDED]);
        $this->actingAs($ownerB)->get(route('shop.dashboard'))->assertStatus(403);
    }
}
