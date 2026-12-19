<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use App\Services\LicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanFeatureGatingTest extends TestCase
{
    use RefreshDatabase;

    private function createShopOwnerWithPlan(string $slug): array
    {
        $this->seed();

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['is_active' => true, 'role_id' => $ownerRole->id]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Gated Print Cafe',
            'slug' => 'gated-cafe-' . uniqid(),
            'mobile' => '9876543210',
            'email' => $owner->email,
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopStaff::create(['shop_id' => $shop->id, 'user_id' => $owner->id, 'role_id' => $ownerRole->id, 'is_active' => true]);

        $plan = LicensePlan::where('slug', $slug)->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly', 30, $owner);
        $issued['license']->update(['status' => License::STATUS_ACTIVE]);

        return [$owner, $shop, $plan, $issued['license']];
    }

    public function test_starter_plan_blocks_staff_csv_and_second_branch(): void
    {
        [$owner, $shop] = $this->createShopOwnerWithPlan('starter');

        // 1. Adding staff is blocked on Starter (max_staff = 0)
        $this->actingAs($owner)
            ->post('/shop/staff', [
                'name' => 'Counter Staff',
                'email' => 'staff1@example.com',
                'role_slug' => Role::SHOP_OPERATOR,
                'password' => 'SecretPass123!',
            ])
            ->assertSessionHasErrors('staff');

        // 2. CSV export is blocked on Starter (allow_advanced_reports = false)
        $this->actingAs($owner)
            ->get('/shop/reports/export')
            ->assertStatus(403);

        // 3. Creating a 2nd branch is blocked on Starter (max_branches = 1)
        $this->actingAs($owner)
            ->post('/shop/onboarding', [
                'name' => 'Branch Two Cafe',
                'mobile' => '9876500000',
                'address' => 'Station Road',
                'city' => 'Patna',
                'district' => 'Patna',
                'state' => 'Bihar',
                'pin_code' => '800001',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_professional_and_business_plans_unlock_gated_features(): void
    {
        [$proOwner] = $this->createShopOwnerWithPlan('professional');

        // Professional allows staff & CSV export
        $this->actingAs($proOwner)
            ->post('/shop/staff', [
                'name' => 'Pro Operator',
                'email' => 'prostaff@example.com',
                'role_slug' => Role::SHOP_OPERATOR,
                'password' => 'SecretPass123!',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($proOwner)
            ->get('/shop/reports/export')
            ->assertStatus(200);

        // Business allows 2nd branch & displays Priority Support badge
        [$bizOwner, $bizShop] = $this->createShopOwnerWithPlan('business');
        \App\Models\Printer::create(['shop_id' => $bizShop->id, 'name' => 'Biz Printer', 'status' => 'online', 'is_enabled' => true]);
        \App\Models\PrintAgent::create(['shop_id' => $bizShop->id, 'name' => 'Biz PC', 'status' => \App\Models\PrintAgent::STATUS_ONLINE, 'last_heartbeat_at' => now()]);
        app(\App\Services\PricingService::class)->ensureDefaultRules($bizShop);

        $this->actingAs($bizOwner)
            ->get('/shop/dashboard')
            ->assertStatus(200)
            ->assertSee('Priority Support');

        $this->actingAs($bizOwner)
            ->post('/shop/onboarding', [
                'name' => 'Business Branch Two',
                'mobile' => '9876511111',
                'address' => 'Bazar Chowk',
                'city' => 'Gaya',
                'district' => 'Gaya',
                'state' => 'Bihar',
                'pin_code' => '823001',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(2, Shop::where('owner_id', $bizOwner->id)->count());
    }
}
