<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderSetting;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Models\PrintJob;
use App\Models\PrintJobLog;
use App\Models\Refund;
use App\Models\Shop;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly SmartPrinterRoutingService $routingService,
        private readonly RouteTransferAndSettlementService $routeService
    ) {
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{order: Order, payment: Payment, razorpay_order_id: string, razorpay_key_id: string, amount_paise: int}
     */
    public function createOrderAndRazorpayOrder(
        Shop $shop,
        Document $document,
        array $config,
        ?Customer $customer = null,
        string $source = 'qr_portal'
    ): array {
        app(PlanQuotaService::class)->assertCanCreateOrder($shop);

        $calc = $this->pricingService->calculate($shop, $document, $config);
        $gatewayEnabled = SiteSettingsService::isGatewayEnabled();

        if ($gatewayEnabled) {
            $keyId = (string) config('services.razorpay.key_id');
            $keySecret = (string) config('services.razorpay.key_secret');
            if ($keyId === '' || $keySecret === '') {
                throw new RuntimeException('Razorpay credentials (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET) are not configured.');
            }
        } else {
            $keyId = '';
            $keySecret = '';
        }

        [$order, $payment] = DB::transaction(function () use ($shop, $document, $config, $customer, $calc, $source, $gatewayEnabled) {
            $orderNumber = 'PKO-' . date('Ymd') . '-' . strtoupper(Str::random(6));

            $order = Order::create([
                'order_number' => $orderNumber,
                'shop_id' => $shop->id,
                'customer_id' => $customer?->id,
                'coupon_id' => $calc['coupon_id'],
                'subtotal' => $calc['subtotal'],
                'discount_amount' => $calc['discount_amount'],
                'tax_amount' => $calc['tax_amount'],
                'total_amount' => $calc['total_amount'],
                'currency' => $calc['currency'],
                'status' => 'payment_pending',
                'payment_status' => Payment::STATUS_PENDING,
                'source' => $source,
            ]);

            $item = OrderItem::create([
                'order_id' => $order->id,
                'document_id' => $document->id,
                'printer_id' => $config['printer_id'] ?? null,
                'service_id' => $config['service_id'] ?? null,
                'pages_count' => $calc['selected_pages'],
                'copies' => $calc['copies'],
                'sheets_count' => $calc['sheets_count'],
                'printed_sides_count' => $calc['printed_sides_count'],
                'unit_price' => $calc['unit_price'],
                'total_price' => $calc['subtotal'],
            ]);

            OrderSetting::create([
                'order_item_id' => $item->id,
                'paper_size' => $config['paper_size'] ?? 'A4',
                'print_mode' => $config['print_mode'] ?? 'bw',
                'print_side' => $config['print_side'] ?? 'single',
                'page_range' => $config['page_range'] ?? 'all',
                'orientation' => $config['orientation'] ?? 'auto',
                'scaling' => $config['scaling'] ?? 'fit_to_page',
                'copies' => $calc['copies'],
            ]);

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'payment_pending',
                'note' => 'Order created awaiting Razorpay payment.',
                'created_at' => now(),
            ]);

            $payment = Payment::create([
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'gateway' => $gatewayEnabled ? 'razorpay' : 'bypass',
                'amount' => $order->total_amount,
                'currency' => $order->currency,
                'status' => Payment::STATUS_PENDING,
            ]);

            return [$order, $payment];
        });

        $amountPaise = (int) round(((float) $order->total_amount) * 100);
        $payment->update(['amount_paise' => $amountPaise, 'net_amount_paise' => $amountPaise]);

        if (!$gatewayEnabled) {
            $bypassOrderId = 'bypass_ord_' . strtoupper(Str::random(12));
            $payment->update(['gateway_order_id' => $bypassOrderId]);
            $this->markPaymentSuccessful($payment, 'bypass_pay_' . strtoupper(Str::random(12)), 'test_bypass');

            return [
                'order' => $order->fresh(),
                'payment' => $payment->fresh(),
                'razorpay_order_id' => $bypassOrderId,
                'razorpay_key_id' => '',
                'amount_paise' => $amountPaise,
                'bypassed' => true,
            ];
        }

        $orderPayload = [
            'amount' => $amountPaise,
            'currency' => $order->currency,
            'receipt' => $order->order_number,
            'notes' => [
                'shop_id' => (string) $shop->id,
                'order_id' => (string) $order->id,
            ],
        ];

        $transfers = $this->routeService->buildRouteOrderTransfers($shop, $amountPaise, $order);
        if (!empty($transfers)) {
            $orderPayload['transfers'] = $transfers;
        }

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', $orderPayload);

        if (!$response->successful()) {
            $payment->update(['status' => Payment::STATUS_FAILED]);
            $order->update(['payment_status' => Payment::STATUS_FAILED, 'status' => 'failed']);
            throw new RuntimeException('Failed to create Razorpay order: ' . ($response->json('error.description') ?? $response->body()));
        }

        $razorpayOrderId = (string) $response->json('id');
        $payment->update(['gateway_order_id' => $razorpayOrderId]);

        return [
            'order' => $order->fresh(['items.settings']),
            'payment' => $payment->fresh(),
            'razorpay_order_id' => $razorpayOrderId,
            'razorpay_key_id' => $keyId,
            'amount_paise' => $amountPaise,
        ];
    }

    public function verifyCheckoutSignature(string $gatewayOrderId, string $gatewayPaymentId, string $signature): Payment
    {
        $keySecret = (string) config('services.razorpay.key_secret');
        if ($keySecret === '') {
            throw new RuntimeException('Razorpay secret is not configured.');
        }

        $expected = hash_hmac('sha256', "{$gatewayOrderId}|{$gatewayPaymentId}", $keySecret);
        if (!hash_equals($expected, $signature)) {
            throw ValidationException::withMessages([
                'razorpay_signature' => 'Invalid Razorpay payment signature.',
            ]);
        }

        $payment = Payment::where('gateway_order_id', $gatewayOrderId)->firstOrFail();
        $this->markPaymentSuccessful($payment, $gatewayPaymentId);

        return $payment->fresh(['order.printJobs']);
    }

    /**
     * @return array{processed: bool, duplicate: bool, event_type: string}
     */
    public function handleWebhook(string $rawBody, string $signature, ?string $headerEventId = null): array
    {
        $webhookSecret = (string) config('services.razorpay.webhook_secret');
        if ($webhookSecret === '') {
            throw new RuntimeException('Razorpay webhook secret is not configured.');
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if (!hash_equals($expected, $signature)) {
            throw ValidationException::withMessages(['signature' => 'Invalid Razorpay webhook signature.']);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw ValidationException::withMessages(['payload' => 'Invalid JSON webhook payload.']);
        }

        $eventType = (string) ($payload['event'] ?? 'unknown');
        $entity = $payload['payload']['payment']['entity'] ?? [];
        $eventId = $headerEventId ?: hash('sha256', $rawBody);

        $existing = PaymentWebhook::where('event_id', $eventId)->first();
        if ($existing && $existing->processed) {
            return ['processed' => true, 'duplicate' => true, 'event_type' => $eventType];
        }

        $webhook = $existing ?: PaymentWebhook::create([
            'gateway' => 'razorpay',
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => $payload,
            'signature' => $signature,
            'processed' => false,
            'created_at' => now(),
        ]);

        $gatewayOrderId = $entity['order_id'] ?? ($payload['payload']['order']['entity']['id'] ?? null);
        $gatewayPaymentId = $entity['id'] ?? null;
        $method = $entity['method'] ?? null;

        if ($gatewayOrderId) {
            $payment = Payment::where('gateway_order_id', $gatewayOrderId)->first();
            if ($payment) {
                if (in_array($eventType, ['payment.captured', 'order.paid'], true) && $gatewayPaymentId) {
                    $this->markPaymentSuccessful($payment, (string) $gatewayPaymentId, $method);
                } elseif ($eventType === 'payment.failed') {
                    $this->markPaymentFailed($payment);
                }
            }
        }

        $this->routeService->handleRouteWebhookEvent($eventType, $payload);

        $webhook->update([
            'processed' => true,
            'processed_at' => now(),
        ]);

        return ['processed' => true, 'duplicate' => false, 'event_type' => $eventType];
    }

    public function markPaymentSuccessful(Payment $payment, string $gatewayPaymentId, ?string $method = null): PrintJob
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId, $method) {
            /** @var Payment $locked */
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            $order = Order::with('items.settings')->lockForUpdate()->findOrFail($locked->order_id);

            $existingJob = PrintJob::where('order_id', $order->id)->first();
            if ($locked->status === Payment::STATUS_SUCCESS && $existingJob) {
                return $existingJob;
            }

            $locked->update([
                'gateway_payment_id' => $gatewayPaymentId,
                'status' => Payment::STATUS_SUCCESS,
                'method' => $method ?? $locked->method,
                'signature_verified' => true,
                'paid_at' => $locked->paid_at ?? now(),
            ]);

            $oldStatus = $order->status;
            $order->update([
                'payment_status' => 'paid',
                'status' => 'paid',
            ]);

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => $oldStatus,
                'to_status' => 'paid',
                'note' => "Payment verified ({$gatewayPaymentId}).",
                'created_at' => now(),
            ]);

            if ($order->coupon_id) {
                Coupon::where('id', $order->coupon_id)->increment('used_count');
            }

            if ($order->customer_id) {
                Customer::where('id', $order->customer_id)->increment('total_orders');
                Customer::where('id', $order->customer_id)->increment('total_spent', (float) $order->total_amount);
            }

            Invoice::firstOrCreate(
                ['order_id' => $order->id],
                [
                    'invoice_number' => 'INV-' . date('Ymd') . '-' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT),
                    'shop_id' => $order->shop_id,
                    'subtotal' => $order->subtotal,
                    'tax_amount' => $order->tax_amount,
                    'total_amount' => $order->total_amount,
                    'issued_at' => now(),
                ]
            );

            Transaction::create([
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'payment_id' => $locked->id,
                'type' => 'credit',
                'amount' => $locked->amount,
                'description' => "Order {$order->order_number} payment",
                'created_at' => now(),
            ]);

            if ($existingJob) {
                return $existingJob;
            }

            $item = $order->items->first();
            $settings = $item?->settings;

            $job = PrintJob::create([
                'job_uid' => 'PJ-' . date('Ymd') . '-' . strtoupper(Str::random(6)),
                'shop_id' => $order->shop_id,
                'order_id' => $order->id,
                'order_item_id' => $item?->id,
                'customer_id' => $order->customer_id,
                'document_id' => $item->document_id,
                'printer_id' => $item->printer_id,
                'payment_id' => $locked->id,
                'status' => PrintJob::STATUS_QUEUED,
                'pages_count' => $item->pages_count,
                'copies' => $item->copies,
                'configuration' => [
                    'paper_size' => $settings?->paper_size ?? 'A4',
                    'print_mode' => $settings?->print_mode ?? 'bw',
                    'print_side' => $settings?->print_side ?? 'single',
                    'page_range' => $settings?->page_range ?? 'all',
                    'orientation' => $settings?->orientation ?? 'auto',
                    'scaling' => $settings?->scaling ?? 'fit_to_page',
                ],
                'queued_at' => now(),
            ]);

            PrintJobLog::create([
                'print_job_id' => $job->id,
                'status' => PrintJob::STATUS_QUEUED,
                'message' => 'Print job queued automatically after verified payment.',
                'created_at' => now(),
            ]);

            $this->routeService->recordTransferForPayment($locked->fresh());
            $this->routingService->routeJob($job);

            return $job->fresh();
        });
    }

    public function markPaymentFailed(Payment $payment): void
    {
        if ($payment->status === Payment::STATUS_SUCCESS) {
            return;
        }

        $payment->update(['status' => Payment::STATUS_FAILED]);
        $payment->order?->update(['payment_status' => 'failed', 'status' => 'failed']);
    }

    public function refundPayment(Payment $payment, ?float $amount = null, ?string $reason = null, ?User $actor = null): Refund
    {
        if ($payment->status !== Payment::STATUS_SUCCESS || !$payment->gateway_payment_id) {
            throw ValidationException::withMessages(['payment' => 'Only successful verified payments can be refunded.']);
        }

        $refundAmount = $amount ?? (float) $payment->amount;
        $keyId = (string) config('services.razorpay.key_id');
        $keySecret = (string) config('services.razorpay.key_secret');
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay credentials are not configured.');
        }

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post("https://api.razorpay.com/v1/payments/{$payment->gateway_payment_id}/refund", [
                'amount' => (int) round($refundAmount * 100),
                'notes' => ['reason' => $reason ?? 'PrintKaro refund'],
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('Razorpay refund failed: ' . ($response->json('error.description') ?? $response->body()));
        }

        $gatewayRefundId = (string) $response->json('id');

        return DB::transaction(function () use ($payment, $refundAmount, $reason, $actor, $gatewayRefundId) {
            $refund = Refund::create([
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'shop_id' => $payment->shop_id,
                'gateway_refund_id' => $gatewayRefundId,
                'amount' => $refundAmount,
                'reason' => $reason,
                'status' => 'completed',
                'initiated_by' => $actor?->id,
                'processed_at' => now(),
            ]);

            $payment->update(['status' => Payment::STATUS_REFUNDED]);
            $payment->order?->update(['payment_status' => 'refunded', 'status' => 'refunded']);

            PrintJob::where('order_id', $payment->order_id)
                ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_FAILED])
                ->update(['status' => PrintJob::STATUS_CANCELLED]);

            Transaction::create([
                'shop_id' => $payment->shop_id,
                'order_id' => $payment->order_id,
                'payment_id' => $payment->id,
                'type' => 'refund',
                'amount' => $refundAmount,
                'description' => $reason ?? 'Order refunded',
                'created_at' => now(),
            ]);

            AuditLog::record('payment.refunded', $actor, $refund, null, ['amount' => $refundAmount]);

            return $refund;
        });
    }
}
