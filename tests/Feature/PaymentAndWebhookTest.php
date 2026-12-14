<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        Config::set('services.razorpay.key_id', 'rzp_test_printkaro123');
        Config::set('services.razorpay.key_secret', 'rzp_test_secret_abc');
        Config::set('services.razorpay.webhook_secret', 'whsec_test_xyz');
    }

    private function createShopAndDoc(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Razorpay Test Cafe',
            'mobile' => '9876500099',
            'address' => 'Test St',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'tax_percentage' => 0]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'test.pdf',
            'stored_path' => 'private/shops/1/test.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'file_hash' => hash('sha256', 'test'),
            'page_count' => 4,
            'status' => 'processed',
        ]);

        return [$owner, $shop, $doc];
    }

    public function test_order_creation_checkout_verification_and_idempotent_webhook(): void
    {
        [$owner, $shop, $doc] = $this->createShopAndDoc();

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpTest001',
                'amount' => 800,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        // 4 pages * 1 copy * ₹2 = ₹8.00 (800 paise)
        $orderRes = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('data.razorpay_order_id', 'order_RzpTest001')
            ->assertJsonPath('data.amount_paise', 800);

        $orderNumber = $orderRes->json('data.order_number');

        // Verify signature via /api/v1/payments/verify
        $paymentId = 'pay_RzpTest999';
        $sig = hash_hmac('sha256', "order_RzpTest001|{$paymentId}", 'rzp_test_secret_abc');

        $this->postJson('/api/v1/payments/verify', [
            'razorpay_order_id' => 'order_RzpTest001',
            'razorpay_payment_id' => $paymentId,
            'razorpay_signature' => $sig,
        ])->assertStatus(200)
            ->assertJsonPath('data.payment_status', Payment::STATUS_SUCCESS);

        $this->assertEquals(1, PrintJob::count());
        $this->assertDatabaseHas('orders', ['order_number' => $orderNumber, 'payment_status' => 'paid']);

        // Now send duplicate Razorpay webhook -> must be idempotent (still only 1 PrintJob)
        $webhookPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $paymentId,
                        'order_id' => 'order_RzpTest001',
                        'method' => 'upi',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $webhookPayload, 'whsec_test_xyz');

        $this->withHeaders([
            'X-Razorpay-Signature' => $whSig,
            'X-Razorpay-Event-Id' => 'evt_unique_001',
        ])->postJson('/api/v1/payments/webhook', json_decode($webhookPayload, true))
            ->assertStatus(200);

        // Send exact same event_id again -> duplicate = true
        $this->withHeaders([
            'X-Razorpay-Signature' => $whSig,
            'X-Razorpay-Event-Id' => 'evt_unique_001',
        ])->postJson('/api/v1/payments/webhook', json_decode($webhookPayload, true))
            ->assertStatus(200)
            ->assertJsonPath('data.duplicate', true);

        $this->assertEquals(1, PrintJob::count());
    }

    public function test_invalid_webhook_signature_is_rejected_and_refund_cancels_queued_job(): void
    {
        [$owner, $shop, $doc] = $this->createShopAndDoc();

        $this->withHeaders([
            'X-Razorpay-Signature' => 'invalid_sig',
        ])->postJson('/api/v1/payments/webhook', ['event' => 'payment.captured'])
            ->assertStatus(422);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_RzpRef002'], 200),
            'https://api.razorpay.com/v1/payments/pay_Ref002/refund' => Http::response(['id' => 'rfnd_002'], 200),
        ]);

        $service = app(PaymentService::class);
        $created = $service->createOrderAndRazorpayOrder($shop, $doc, [
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ]);

        $job = $service->markPaymentSuccessful($created['payment'], 'pay_Ref002', 'upi');
        $this->assertEquals(PrintJob::STATUS_QUEUED, $job->status);

        $refund = $service->refundPayment($created['payment']->fresh(), null, 'Customer requested cancel', $owner);
        $this->assertEquals('rfnd_002', $refund->gateway_refund_id);
        $this->assertEquals(PrintJob::STATUS_CANCELLED, $job->fresh()->status);
        $this->assertEquals(Payment::STATUS_REFUNDED, $created['payment']->fresh()->status);
    }

    public function test_shop_payments_history_displays_only_successful_paid_payments(): void
    {
        [$owner, $shop] = $this->createShopAndDoc();

        $statuses = [
            Payment::STATUS_SUCCESS => ['order' => 'PKO-PAID-01', 'gw' => 'pay_Success01'],
            Payment::STATUS_PENDING => ['order' => 'PKO-PEND-02', 'gw' => 'pay_Pending02'],
            Payment::STATUS_FAILED => ['order' => 'PKO-FAIL-03', 'gw' => 'pay_Failed03'],
            Payment::STATUS_EXPIRED => ['order' => 'PKO-EXP-04', 'gw' => 'pay_Expired04'],
            Payment::STATUS_REFUNDED => ['order' => 'PKO-REF-05', 'gw' => 'pay_Refunded05'],
        ];

        foreach ($statuses as $status => $meta) {
            $order = \App\Models\Order::create([
                'order_number' => $meta['order'],
                'shop_id' => $shop->id,
                'subtotal' => 20,
                'total_amount' => 20,
                'currency' => 'INR',
                'status' => $status === Payment::STATUS_SUCCESS ? 'ready_to_print' : 'payment_pending',
                'payment_status' => $status === Payment::STATUS_SUCCESS ? 'paid' : 'pending',
                'payment_mode' => 'online',
            ]);

            Payment::create([
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'gateway' => 'razorpay',
                'gateway_order_id' => 'ord_' . $meta['order'],
                'gateway_payment_id' => $meta['gw'],
                'amount' => 20,
                'currency' => 'INR',
                'status' => $status,
                'paid_at' => $status === Payment::STATUS_SUCCESS ? now() : null,
            ]);
        }

        $this->actingAs($owner)
            ->get(route('shop.payments.index'))
            ->assertOk()
            ->assertSee('PKO-PAID-01')
            ->assertSee('pay_Success01')
            ->assertDontSee('PKO-PEND-02')
            ->assertDontSee('PKO-FAIL-03')
            ->assertDontSee('PKO-EXP-04')
            ->assertDontSee('PKO-REF-05');
    }

    public function test_shop_refund_requires_email_otp_sent_to_shop_email(): void
    {
        [$owner, $shop] = $this->createShopAndDoc();
        $shop->update(['email' => 'counter@patnaprint.in']);

        $order = \App\Models\Order::create([
            'order_number' => 'PKO-OTP-REF-01',
            'shop_id' => $shop->id,
            'subtotal' => 40,
            'total_amount' => 40,
            'currency' => 'INR',
            'status' => 'ready_to_print',
            'payment_status' => 'paid',
            'payment_mode' => 'online',
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => 'ord_otp_ref_01',
            'gateway_payment_id' => 'pay_otp_ref_01',
            'amount' => 40,
            'currency' => 'INR',
            'status' => Payment::STATUS_SUCCESS,
            'paid_at' => now(),
        ]);

        \Illuminate\Support\Facades\Mail::fake();
        $capturedOtp = null;

        $this->actingAs($owner)
            ->postJson(route('shop.payments.refund.send-otp', $payment))
            ->assertOk()
            ->assertJsonPath('success', true);

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\SystemNotificationMail::class, function ($mail) use (&$capturedOtp) {
            if (!$mail->hasTo('counter@patnaprint.in')) {
                return false;
            }
            $capturedOtp = $mail->details['Verification OTP'] ?? null;

            return is_string($capturedOtp) && preg_match('/^\d{6}$/', $capturedOtp) === 1;
        });

        $this->assertNotNull($capturedOtp);

        // Wrong OTP rejected
        $this->actingAs($owner)
            ->post(route('shop.payments.refund', $payment), [
                'otp' => '000000',
                'reason' => 'Wrong code check',
            ])
            ->assertSessionHasErrors('otp');
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->fresh()->status);

        // Valid OTP processes refund
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_otp_ref_01/refund' => Http::response(['id' => 'rfnd_otp_01'], 200),
        ]);

        $this->actingAs($owner)
            ->post(route('shop.payments.refund', $payment), [
                'otp' => $capturedOtp,
                'reason' => 'Verified customer refund',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_REFUNDED, $payment->fresh()->status);
    }
}
