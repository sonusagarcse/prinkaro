<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CashfreeGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, AdminUserSeeder::class, LicensePlanSeeder::class]);
    }

    public function test_admin_can_select_cashfree_and_test_connection(): void
    {
        $admin = User::whereHas('role', fn ($q) => $q->where('slug', Role::SUPER_ADMIN))->firstOrFail();

        $this->actingAs($admin)->put(route('admin.razorpay.update'), [
            'payment_gateway' => 'cashfree',
            'razorpay_enabled' => '1',
            'razorpay_mode' => 'test',
            'cashfree_app_id' => 'CF_APP_TEST_123',
            'cashfree_secret_key' => 'cfsk_ma_test_secret_456',
            'default_commission_type' => 'zero',
            'default_commission_value' => 0,
        ])->assertRedirect();

        $this->assertSame('cashfree', SystemSetting::getValue('payment_gateway'));
        $this->assertSame('CF_APP_TEST_123', config('services.cashfree.app_id'));
        $this->assertSame('cfsk_ma_test_secret_456', config('services.cashfree.secret_key'));

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/pk_ping_check' => Http::response(['message' => 'Order not found'], 404),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.razorpay.test'))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_customer_order_and_shop_plan_purchase_work_with_cashfree(): void
    {
        SystemSetting::setValue('payment_gateway', 'cashfree', 'razorpay', false);
        SystemSetting::setValue('razorpay_enabled', '1', 'razorpay', false);
        SystemSetting::setValue('razorpay_mode', 'test', 'razorpay', false);
        SystemSetting::setValue('cashfree_app_id', 'CF_APP_TEST_123', 'razorpay', false);
        SystemSetting::setValue('cashfree_secret_key', 'cfsk_ma_test_secret_456', 'razorpay', true);
        SystemSetting::setValue('cashfree_webhook_secret', 'cf_wh_secret_789', 'razorpay', true);

        config([
            'services.cashfree.app_id' => 'CF_APP_TEST_123',
            'services.cashfree.secret_key' => 'cfsk_ma_test_secret_456',
            'services.cashfree.webhook_secret' => 'cf_wh_secret_789',
        ]);

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::create([
            'name' => 'CF Owner',
            'email' => 'cf@shop.in',
            'password' => Hash::make('Password123!'),
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'EasyPrint CF',
            'mobile' => '9876543210',
            'email' => 'cf@shop.in',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'online_payment_enabled' => true]);
        ShopStaff::create(['shop_id' => $shop->id, 'user_id' => $owner->id, 'role_id' => $ownerRole->id, 'is_active' => true]);
        $owner->forceFill(['current_shop_id' => $shop->id])->save();

        $starter = LicensePlan::where('slug', 'starter')->firstOrFail();

        // 1. Shop Plan Purchase via Cashfree
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => '999001',
                'order_id' => 'SUB-1',
                'payment_session_id' => 'session_cf_plan_123',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/SUB-*' => Http::response([
                'cf_order_id' => '999001',
                'order_status' => 'PAID',
                'order_amount' => (float) $starter->price_monthly,
                'order_currency' => 'INR',
            ], 200),
        ]);

        $planOrderResp = $this->actingAs($owner)->postJson(route('shop.plans.order'), [
            'plan_id' => $starter->id,
            'billing_cycle' => 'monthly',
        ])->assertOk()
            ->assertJsonPath('data.gateway', 'cashfree')
            ->assertJsonPath('data.cashfree_payment_session_id', 'session_cf_plan_123');

        $cfSubOrderId = $planOrderResp->json('data.cashfree_order_id');
        $this->actingAs($owner)->postJson(route('shop.plans.verify'), [
            'gateway' => 'cashfree',
            'cashfree_order_id' => $cfSubOrderId,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertNotNull(License::where('shop_id', $shop->id)->first());
    }

    public function test_customer_order_and_webhook_work_with_cashfree(): void
    {
        SystemSetting::setValue('payment_gateway', 'cashfree', 'razorpay', false);
        SystemSetting::setValue('razorpay_enabled', '1', 'razorpay', false);
        SystemSetting::setValue('razorpay_mode', 'test', 'razorpay', false);
        SystemSetting::setValue('cashfree_app_id', 'CF_APP_TEST_123', 'razorpay', false);
        SystemSetting::setValue('cashfree_secret_key', 'cfsk_ma_test_secret_456', 'razorpay', true);
        SystemSetting::setValue('cashfree_webhook_secret', 'cf_wh_secret_789', 'razorpay', true);

        config([
            'services.cashfree.app_id' => 'CF_APP_TEST_123',
            'services.cashfree.secret_key' => 'cfsk_ma_test_secret_456',
            'services.cashfree.webhook_secret' => 'cf_wh_secret_789',
        ]);

        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::create([
            'name' => 'CF Owner 2',
            'email' => 'cf2@shop.in',
            'password' => Hash::make('Password123!'),
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'EasyPrint CF 2',
            'mobile' => '9876543210',
            'email' => 'cf2@shop.in',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'online_payment_enabled' => true]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'print.pdf',
            'stored_path' => 'documents/print.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'print'),
            'page_count' => 2,
            'status' => 'ready',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => '888001',
                'payment_session_id' => 'session_cf_order_456',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/PKO-*' => Http::response([
                'cf_order_id' => '888001',
                'order_status' => 'PAID',
                'order_amount' => 4.00,
                'order_currency' => 'INR',
            ], 200),
        ]);

        $orderResp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'online',
        ])->assertCreated()
            ->assertJsonPath('data.gateway', 'cashfree')
            ->assertJsonPath('data.cashfree_payment_session_id', 'session_cf_order_456');

        $cfOrderId = $orderResp->json('data.cashfree_order_id');

        $this->postJson('/api/v1/payments/verify', [
            'gateway' => 'cashfree',
            'cashfree_order_id' => $cfOrderId,
        ])->assertOk()->assertJsonPath('data.payment_status', 'success');

        $this->assertSame(1, PrintJob::where('shop_id', $shop->id)->count());

        // 3. Cashfree Webhook signature verification
        $webhookPayload = json_encode([
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => ['order_id' => $cfOrderId],
                'payment' => ['cf_payment_id' => 'cf_pay_webhook_1'],
            ],
        ]);
        $ts = (string) now()->timestamp;
        $sig = base64_encode(hash_hmac('sha256', $ts . $webhookPayload, 'cf_wh_secret_789', true));

        $this->postJson('/api/v1/payments/cashfree/webhook', json_decode($webhookPayload, true), [
            'x-webhook-timestamp' => $ts,
            'x-webhook-signature' => $sig,
        ])->assertOk()->assertJsonPath('data.processed', true);
    }
}
