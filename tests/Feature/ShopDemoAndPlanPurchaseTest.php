<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopDemoAndPlanPurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createShopOwnerWithShop(string $email = 'owner@demo-test.in'): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $user = User::create([
            'name' => 'Test Owner',
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $shop = Shop::create([
            'owner_id' => $user->id,
            'name' => 'Demo Cafe ' . rand(100, 999),
            'mobile' => '9876543210',
            'email' => $email,
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);

        ShopSetting::create(['shop_id' => $shop->id]);
        ShopStaff::create([
            'shop_id' => $shop->id,
            'user_id' => $user->id,
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);
        $user->forceFill(['current_shop_id' => $shop->id])->save();

        return [$user, $shop];
    }

    public function test_new_shop_sees_demo_claim_on_dashboard_and_generates_demo_license_code(): void
    {
        [$user, $shop] = $this->createShopOwnerWithShop();

        $this->actingAs($user)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('Claim Your Free Free Demo Plan')
            ->assertSee('Claim Free Demo');

        $this->actingAs($user)
            ->post(route('shop.plans.claim-demo'))
            ->assertRedirect(route('shop.plans.index'));

        $license = License::where('shop_id', $shop->id)->first();
        $this->assertNotNull($license);
        $this->assertSame('trial', $license->type);
        $this->assertNotEmpty($license->license_code);
        $this->assertNotNull($license->decryptPlainKey());

        $this->actingAs($user)
            ->get(route('shop.plans.index'))
            ->assertOk()
            ->assertSee($license->license_code)
            ->assertSee($license->decryptPlainKey())
            ->assertDontSee('Claim Free Demo &amp; Get License', false);

        // Second claim attempt must fail
        $this->actingAs($user)
            ->post(route('shop.plans.claim-demo'))
            ->assertSessionHasErrors('plan');
        $this->assertSame(1, License::where('shop_id', $shop->id)->count());
    }

    public function test_dashboard_shows_purchase_plan_cta_when_no_demo_plan_is_available(): void
    {
        LicensePlan::where('is_demo', true)->update(['is_active' => false]);
        [$user] = $this->createShopOwnerWithShop('nodemo@demo-test.in');

        $this->actingAs($user)
            ->get(route('shop.dashboard'))
            ->assertOk()
            ->assertSee('No Active Plan / License Yet')
            ->assertSee('Purchase Plan')
            ->assertDontSee('Claim Free Demo');
    }

    public function test_shop_can_purchase_paid_plan_and_see_generated_license_code(): void
    {
        LicensePlan::where('is_demo', true)->update(['is_active' => false]);
        [$user, $shop] = $this->createShopOwnerWithShop('buyer@demo-test.in');
        $starter = LicensePlan::where('slug', 'starter')->firstOrFail();

        config([
            'services.razorpay.key_id' => 'rzp_test_key',
            'services.razorpay.key_secret' => 'rzp_test_secret_123',
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_sub_12345',
                'amount' => 29900,
                'currency' => 'INR',
            ], 200),
        ]);

        $orderResp = $this->actingAs($user)
            ->postJson(route('shop.plans.order'), [
                'plan_id' => $starter->id,
                'billing_cycle' => 'monthly',
            ]);

        $orderResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.razorpay_order_id', 'order_sub_12345');

        $paymentId = 'pay_sub_98765';
        $sig = hash_hmac('sha256', 'order_sub_12345|' . $paymentId, 'rzp_test_secret_123');

        $verifyResp = $this->actingAs($user)
            ->postJson(route('shop.plans.verify'), [
                'razorpay_order_id' => 'order_sub_12345',
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $sig,
            ]);

        $verifyResp->assertOk()
            ->assertJsonPath('success', true);

        $license = License::where('shop_id', $shop->id)->first();
        $this->assertNotNull($license);
        $this->assertSame($starter->id, $license->plan_id);
        $this->assertSame('monthly', $license->type);
        $verifyResp->assertJsonPath('data.license_code', $license->license_code);

        $this->actingAs($user)
            ->get(route('shop.plans.index'))
            ->assertOk()
            ->assertSee($license->license_code)
            ->assertSee($license->decryptPlainKey());
    }

    public function test_admin_can_extend_trial_license_by_custom_15_days(): void
    {
        [$owner, $shop] = $this->createShopOwnerWithShop('trial-extend@demo-test.in');
        $starter = LicensePlan::where('slug', 'starter')->firstOrFail();

        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $issued = app(\App\Services\LicenseService::class)->issueLicense($shop, $starter, 'trial', null, $admin);
        /** @var License $license */
        $license = $issued['license'];
        $originalExpiry = $license->expires_at->copy();

        $this->actingAs($admin)
            ->get(route('admin.licenses.index'))
            ->assertOk()
            ->assertSee('Extend / Renew')
            ->assertSee('renewLicenseModal');

        // Empty custom_days rejected when billing_cycle=custom
        $this->actingAs($admin)
            ->post(route('admin.licenses.renew', $license), [
                'plan_id' => $starter->id,
                'billing_cycle' => 'custom',
            ])
            ->assertSessionHasErrors('custom_days');

        // Extend by 15 custom days
        $this->actingAs($admin)
            ->post(route('admin.licenses.renew', $license), [
                'plan_id' => $starter->id,
                'billing_cycle' => 'custom',
                'custom_days' => 15,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $license->refresh();
        $this->assertSame(License::STATUS_ACTIVE, $license->status);
        $this->assertEquals($originalExpiry->addDays(15)->timestamp, $license->expires_at->timestamp);
    }
}
