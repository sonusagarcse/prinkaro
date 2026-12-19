<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\Subscription;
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
            ->assertRedirect(route('shop.setup-guide'));

        $this->actingAs($user)
            ->get(route('shop.setup-guide'))
            ->assertOk()
            ->assertSee('Free Demo Now');

        $this->actingAs($user)
            ->post(route('shop.plans.claim-demo'), ['redirect_to' => 'setup_guide'])
            ->assertRedirect(route('shop.setup-guide'))
            ->assertSessionHas('plan_activated_popup');

        $license = License::where('shop_id', $shop->id)->first();
        $this->assertNotNull($license);
        $this->assertSame('trial', $license->type);
        $this->assertNotEmpty($license->license_code);
        $this->assertNotNull($license->decryptPlainKey());

        $this->actingAs($user)
            ->get(route('shop.setup-guide'))
            ->assertOk()
            ->assertSee($license->decryptPlainKey())
            ->assertDontSee('Free Demo Now');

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
            ->assertRedirect(route('shop.setup-guide'));

        $this->actingAs($user)
            ->get(route('shop.setup-guide'))
            ->assertOk()
            ->assertSee('Choose a Subscription Plan')
            ->assertDontSee('Free Demo Now');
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

    public function test_homepage_plan_selection_flows_through_register_and_onboarding_to_preselected_checkout(): void
    {
        $pro = LicensePlan::updateOrCreate(['slug' => 'professional'], [
            'name' => 'Professional',
            'description' => 'For growing cyber cafes',
            'price_monthly' => 499,
            'price_quarterly' => 1399,
            'price_half_yearly' => 2699,
            'price_annual' => 4999,
            'price_lifetime' => 11999,
            'max_devices' => 2,
            'max_printers' => 5,
            'max_storage_mb' => 2048,
            'max_monthly_orders' => 5000,
            'is_active' => true,
            'is_demo' => false,
        ]);

        // 1. Guest clicks Yearly CTA from homepage
        $this->get(route('plans.select', ['slug' => 'professional', 'cycle' => 'yearly']))
            ->assertRedirect(route('register', ['plan' => 'professional', 'cycle' => 'annual']));

        $this->get(route('register', ['plan' => 'professional', 'cycle' => 'annual']))
            ->assertOk()
            ->assertSee('Selected Plan:')
            ->assertSee('Professional')
            ->assertSee('Yearly');

        // 2. Registering as shop owner routes straight to onboarding keeping intent
        $this->post(route('register.submit'), [
            'name' => 'Rohan Cyber Cafe',
            'email' => 'rohan@cybercafe.in',
            'phone' => '9876543210',
            'account_type' => 'shop_owner',
            'password' => 'SecretPass@123',
            'password_confirmation' => 'SecretPass@123',
            'terms' => '1',
            'plan' => 'professional',
            'cycle' => 'annual',
        ])->assertRedirect(route('shop.onboarding.create'));

        // 3. Completing shop onboarding routes straight to preselected /shop/plans checkout
        $this->post(route('shop.onboarding.store'), [
            'name' => 'Rohan Digital Cafe',
            'mobile' => '9876543210',
            'email' => 'rohan@cybercafe.in',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
        ])->assertRedirect(route('shop.plans.index', ['plan' => 'professional', 'cycle' => 'annual']));

        $this->get(route('shop.plans.index', ['plan' => 'professional', 'cycle' => 'annual']))
            ->assertOk()
            ->assertSee('SELECTED PLAN READY')
            ->assertSee('Yearly (365 days)')
            ->assertSee('4,999');

        // 4. Logged-in shop owner selecting Lifetime goes directly to checkout with Lifetime preselected
        $this->get(route('plans.select', ['slug' => $pro->slug, 'cycle' => 'lifetime']))
            ->assertRedirect(route('shop.plans.index', ['plan' => 'professional', 'cycle' => 'lifetime']));
    }

    public function test_lifetime_purchase_links_subscription_cleanly_and_scheduled_expiry_marks_overdue_licenses(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Expiry & Lifetime Cafe',
            'slug' => 'expiry-lifetime-cafe',
            'mobile' => '9998887776',
            'email' => 'expiry@cafe.in',
            'address' => 'Station Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id]);
        $owner->forceFill(['current_shop_id' => $shop->id])->save();

        $pro = LicensePlan::updateOrCreate(['slug' => 'professional'], [
            'name' => 'Professional',
            'description' => 'Pro plan',
            'price_monthly' => 499,
            'price_quarterly' => 1399,
            'price_half_yearly' => 2699,
            'price_annual' => 4999,
            'price_lifetime' => 11999,
            'max_devices' => 2,
            'max_printers' => 5,
            'max_storage_mb' => 2048,
            'max_monthly_orders' => 5000,
            'is_active' => true,
            'is_demo' => false,
        ]);

        // 1. Issue a monthly license and backdate expiry to test auto-expiration
        $licenseService = app(\App\Services\LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $pro, 'monthly', null, $owner);
        /** @var License $monthlyLicense */
        $monthlyLicense = $issued['license'];
        $monthlyLicense->update([
            'status' => License::STATUS_ACTIVE,
            'expires_at' => now()->subMinute(),
        ]);
        Subscription::where('id', $monthlyLicense->subscription_id)->update([
            'ends_at' => now()->subMinute(),
        ]);

        $this->artisan('licenses:security-maintenance')->assertExitCode(0);

        $monthlyLicense->refresh();
        $this->assertSame(License::STATUS_EXPIRED, $monthlyLicense->status);
        $this->assertTrue($monthlyLicense->isExpired());
        $this->assertFalse($monthlyLicense->isValidForUse());
        $this->assertSame(Subscription::STATUS_EXPIRED, $monthlyLicense->subscription->fresh()->status);

        // 2. Purchase Lifetime upgrade via Razorpay checkout verification
        config([
            'services.razorpay.key_id' => 'rzp_test_key',
            'services.razorpay.key_secret' => 'rzp_test_secret',
        ]);
        \Illuminate\Support\Facades\Http::fake([
            'https://api.razorpay.com/v1/orders' => \Illuminate\Support\Facades\Http::response([
                'id' => 'order_lifetime_123',
                'amount' => 1199900,
            ], 200),
        ]);

        $this->actingAs($owner)
            ->postJson(route('shop.plans.order'), [
                'plan_id' => $pro->id,
                'billing_cycle' => 'lifetime',
            ])
            ->assertOk()
            ->assertJsonPath('data.billing_cycle', 'lifetime')
            ->assertJsonPath('data.amount_paise', 1199900);

        $sig = hash_hmac('sha256', 'order_lifetime_123|pay_lifetime_999', 'rzp_test_secret');
        $this->actingAs($owner)
            ->postJson(route('shop.plans.verify'), [
                'razorpay_order_id' => 'order_lifetime_123',
                'razorpay_payment_id' => 'pay_lifetime_999',
                'razorpay_signature' => $sig,
            ])
            ->assertOk();

        $monthlyLicense->refresh();
        $this->assertSame('lifetime', $monthlyLicense->type);
        $this->assertNull($monthlyLicense->expires_at);
        $this->assertTrue($monthlyLicense->isLifetime());
        $this->assertFalse($monthlyLicense->isExpired());
        $this->assertTrue($monthlyLicense->isValidForUse());

        $activeSub = Subscription::findOrFail($monthlyLicense->subscription_id);
        $this->assertSame('lifetime', $activeSub->billing_cycle);
        $this->assertSame(Subscription::STATUS_ACTIVE, $activeSub->status);
        $this->assertNull($activeSub->ends_at);

        // 3. Running maintenance again never expires a Lifetime license
        $this->artisan('licenses:security-maintenance')->assertExitCode(0);
        $this->assertSame(License::STATUS_ACTIVE, $monthlyLicense->fresh()->status);
    }
}
