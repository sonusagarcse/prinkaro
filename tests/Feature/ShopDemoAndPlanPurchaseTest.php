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

    public function test_branch_inherits_main_shop_plan_and_only_main_shop_can_purchase_or_renew(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $mainShop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Main HQ Shop',
            'mobile' => '9876500001',
            'email' => 'main@shop.in',
            'address' => 'Main Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $mainShop->id]);
        $owner->forceFill(['current_shop_id' => $mainShop->id])->save();

        $biz = LicensePlan::where('slug', 'business')->firstOrFail();
        $issued = app(\App\Services\LicenseService::class)->issueLicense($mainShop, $biz, 'monthly');
        $mainLicense = $issued['license'];

        // Create a branch shop under the same owner
        $this->actingAs($owner)->post(route('shop.onboarding.store'), [
            'name' => 'Branch 2 Shop',
            'mobile' => '9876500002',
            'email' => 'branch2@shop.in',
            'address' => 'Station Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
        ])->assertRedirect();

        $branchShop = Shop::where('name', 'Branch 2 Shop')->firstOrFail();
        $quota = app(\App\Services\PlanQuotaService::class);

        // Branch automatically gets its OWN separate conflict-free License & Activation Key synced to Main Shop
        $this->assertTrue($quota->isBranchShop($branchShop));
        $this->assertSame($mainShop->id, $quota->mainShopForOwner($branchShop)->id);
        $branchLicense = $quota->activeLicenseForShop($branchShop);
        $this->assertNotNull($branchLicense);
        $this->assertSame($branchShop->id, (int) $branchLicense->shop_id);
        $this->assertNotSame($mainLicense->id, $branchLicense->id);
        $this->assertNotSame($mainLicense->license_code, $branchLicense->license_code);
        $this->assertNotSame($mainLicense->decryptPlainKey(), $branchLicense->decryptPlainKey());
        $this->assertSame($mainLicense->expires_at?->toDateTimeString(), $branchLicense->expires_at?->toDateTimeString());

        // Calling ensureBranchLicense again keeps the EXACT SAME key (zero duplicate / zero key conflict!)
        $recheckedBranchLicense = app(\App\Services\LicenseService::class)->ensureBranchLicense($branchShop);
        $this->assertSame($branchLicense->id, $recheckedBranchLicense?->id);
        $this->assertSame($branchLicense->license_code, $recheckedBranchLicense?->license_code);
        $this->assertSame(1, License::where('shop_id', $branchShop->id)->count());

        // Branch Plans page shows inherited plan + Switch to Main Shop, hides purchase cards
        $this->actingAs($owner)
            ->get(route('shop.plans.index'))
            ->assertOk()
            ->assertSee('Managed by Main Shop (Main HQ Shop)')
            ->assertSee('Switch to Main Shop')
            ->assertDontSee('purchase-plan-btn');

        // Branch CANNOT purchase or claim demo directly
        $this->actingAs($owner)
            ->postJson(route('shop.plans.order'), [
                'plan_id' => $biz->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertStatus(403)
            ->assertJsonFragment(['success' => false]);

        $this->actingAs($owner)
            ->post(route('shop.plans.claim-demo'))
            ->assertSessionHas('error');

        // When Main Shop license expires, branch key AUTOMATICALLY expires too & blocks orders
        $mainLicense->update(['expires_at' => now()->subDay()]);
        app(\App\Services\LicenseService::class)->syncExpiredLicenses($mainShop->id);
        $this->assertSame(License::STATUS_EXPIRED, $branchLicense->fresh()->status);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $quota->assertShopLicenseAllowsOrders($branchShop);
    }

    public function test_main_shop_and_branches_share_single_pooled_storage_orders_and_printers_quota(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $mainShop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Pool Main Shop',
            'mobile' => '9876501111',
            'email' => 'poolmain@shop.in',
            'address' => 'Main Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        $branchShop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Pool Branch Shop',
            'mobile' => '9876502222',
            'email' => 'poolbranch@shop.in',
            'address' => 'Station Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $mainShop->id]);
        ShopSetting::create(['shop_id' => $branchShop->id]);

        $biz = LicensePlan::where('slug', 'business')->firstOrFail();
        $biz->update(['max_printers' => 2, 'max_storage_mb' => 10, 'max_monthly_orders' => 2]);
        app(\App\Services\LicenseService::class)->issueLicense($mainShop, $biz, 'monthly');

        $quota = app(\App\Services\PlanQuotaService::class);

        // 1 printer on Main + 1 printer on Branch = 2/2 pooled -> 3rd printer blocked
        \App\Models\Printer::create(['shop_id' => $mainShop->id, 'name' => 'Main P1', 'status' => 'online', 'is_enabled' => true]);
        \App\Models\Printer::create(['shop_id' => $branchShop->id, 'name' => 'Branch P1', 'status' => 'online', 'is_enabled' => true]);

        // 6 MB doc on Main + 3 MB doc on Branch = 9 MB / 10 MB pooled
        \App\Models\Document::create([
            'shop_id' => $mainShop->id, 'original_name' => 'm.pdf', 'stored_name' => 'm.pdf', 'stored_path' => 'p/m.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 6 * 1024 * 1024, 'page_count' => 1, 'file_hash' => hash('sha256', 'm'), 'status' => 'processed',
        ]);
        \App\Models\Document::create([
            'shop_id' => $branchShop->id, 'original_name' => 'b.pdf', 'stored_name' => 'b.pdf', 'stored_path' => 'p/b.pdf',
            'mime_type' => 'application/pdf', 'file_size_bytes' => 3 * 1024 * 1024, 'page_count' => 1, 'file_hash' => hash('sha256', 'b'), 'status' => 'processed',
        ]);

        // 1 order on Main + 1 order on Branch = 2/2 pooled orders
        \App\Models\Order::create(['order_number' => 'POOL-M1', 'shop_id' => $mainShop->id, 'subtotal' => 10, 'total_amount' => 10, 'status' => 'paid', 'payment_status' => 'paid']);
        \App\Models\Order::create(['order_number' => 'POOL-B1', 'shop_id' => $branchShop->id, 'subtotal' => 10, 'total_amount' => 10, 'status' => 'paid', 'payment_status' => 'paid']);

        $summary = $quota->getUsageSummary($branchShop);
        $this->assertTrue($summary['is_pooled']);
        $this->assertSame(2, $summary['pooled_shops_count']);
        $this->assertSame(2, $summary['printers_used']);
        $this->assertSame(9.0, $summary['storage_used_mb']);
        $this->assertSame(2, $summary['monthly_orders_used']);

        // Pooled printer limit blocks enabling another printer on branch
        $printerBlocked = false;
        try {
            $quota->assertCanEnablePrinter($branchShop);
        } catch (\Illuminate\Validation\ValidationException) {
            $printerBlocked = true;
        }
        $this->assertTrue($printerBlocked);

        // Pooled storage limit blocks 2 MB upload on branch (9 + 2 > 10 MB)
        $storageBlocked = false;
        try {
            $quota->assertCanStoreBytes($branchShop, 2 * 1024 * 1024);
        } catch (\Illuminate\Validation\ValidationException) {
            $storageBlocked = true;
        }
        $this->assertTrue($storageBlocked);

        // Pooled monthly orders limit blocks a 3rd order on branch
        $orderBlocked = false;
        try {
            $quota->assertCanCreateOrder($branchShop);
        } catch (\Illuminate\Validation\ValidationException) {
            $orderBlocked = true;
        }
        $this->assertTrue($orderBlocked);

        // Main Shop cannot delete itself, but CAN delete a secondary branch after Email OTP verification
        $this->actingAs($owner)
            ->delete(route('shop.branches.destroy', $mainShop), ['otp' => '123456'])
            ->assertSessionHas('error');
        $this->assertNotNull(Shop::find($mainShop->id));

        // Without valid OTP, branch deletion is blocked
        $this->actingAs($owner)
            ->delete(route('shop.branches.destroy', $branchShop), ['otp' => '000000'])
            ->assertSessionHasErrors('otp');
        $this->assertNotNull(Shop::find($branchShop->id));

        // Send verification OTP email
        \Illuminate\Support\Facades\Mail::fake();
        $this->actingAs($owner)
            ->postJson(route('shop.branches.delete.send-otp', $branchShop))
            ->assertOk()
            ->assertJsonPath('success', true);

        $sentOtp = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SystemNotificationMail::class, function ($mail) use (&$sentOtp) {
            if (preg_match('/\((\d{6})\)/', (string) $mail->emailSubject, $m)) {
                $sentOtp = $m[1];
                return true;
            }
            return false;
        });
        $this->assertNotNull($sentOtp);

        // Wrong OTP rejected
        $this->actingAs($owner)
            ->delete(route('shop.branches.destroy', $branchShop), ['otp' => $sentOtp === '111111' ? '222222' : '111111'])
            ->assertSessionHasErrors('otp');
        $this->assertNotNull(Shop::find($branchShop->id));

        // Valid OTP deletes branch cleanly and frees pooled quota back to Main Shop
        $this->actingAs($owner)
            ->delete(route('shop.branches.destroy', $branchShop), ['otp' => $sentOtp])
            ->assertRedirect(route('shop.dashboard'))
            ->assertSessionHas('success');
        $this->assertNull(Shop::find($branchShop->id));
        $this->assertSame($mainShop->id, (int) $owner->fresh()->current_shop_id);
        $postSummary = $quota->getUsageSummary($mainShop);
        $this->assertFalse($postSummary['is_pooled']);
        $this->assertSame(1, $postSummary['printers_used']);
    }
}
