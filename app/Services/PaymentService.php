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
        Document|array $documents,
        array $config,
        ?Customer $customer = null,
        string $source = 'qr_portal',
        ?string $idempotencyKey = null
    ): array {
        $shop->loadMissing('settings');
        app(PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        if (!($shop->settings?->online_payment_enabled ?? true)) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Online payment is not enabled for this shop.',
            ]);
        }

        $idempotencyKey = $idempotencyKey ?: ($config['idempotency_key'] ?? null);
        if ($idempotencyKey) {
            $existingOrder = Order::where('shop_id', $shop->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingOrder) {
                $existingPayment = Payment::where('order_id', $existingOrder->id)->latest('id')->first();
                return [
                    'order' => $existingOrder->fresh(['items.settings']),
                    'payment' => $existingPayment,
                    'razorpay_order_id' => (string) ($existingPayment?->gateway_order_id ?? ''),
                    'razorpay_key_id' => SiteSettingsService::isGatewayEnabled() ? (string) config('services.razorpay.key_id') : '',
                    'amount_paise' => (int) ($existingPayment?->amount_paise ?? round(((float) $existingOrder->total_amount) * 100)),
                    'bypassed' => ($existingPayment?->gateway === 'bypass'),
                    'idempotent_replay' => true,
                ];
            }
        }

        $rawDocs = is_array($documents) ? array_values($documents) : [$documents];
        $entries = [];
        foreach ($rawDocs as $entry) {
            if ($entry instanceof Document) {
                $entries[] = ['doc' => $entry, 'config' => $config];
            } elseif (is_array($entry) && isset($entry['doc']) && $entry['doc'] instanceof Document) {
                $entries[] = ['doc' => $entry['doc'], 'config' => array_merge($config, $entry['config'] ?? [])];
            }
        }
        $agg = $this->pricingService->aggregateCalculations($shop, $entries, $config);
        $calc = $agg['summary'];
        $itemCalcs = $agg['items'];
        if (!SiteSettingsService::isGatewayEnabled()) {
            throw new RuntimeException('Online payment gateway is currently disabled. Please choose Cash Payment or try again later.');
        }

        $activeGateway = SiteSettingsService::getActiveGateway();
        if ($activeGateway === 'cashfree') {
            $cfAppId = trim((string) config('services.cashfree.app_id'));
            $cfSecret = trim((string) config('services.cashfree.secret_key'));
            if ($cfAppId === '' || $cfSecret === '') {
                throw new RuntimeException('Cashfree credentials (CASHFREE_APP_ID / CASHFREE_SECRET_KEY) are not configured.');
            }
        } else {
            $keyId = trim((string) config('services.razorpay.key_id'));
            $keySecret = trim((string) config('services.razorpay.key_secret'));
            if ($keyId === '' || $keySecret === '') {
                throw new RuntimeException('Razorpay credentials (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET) are not configured.');
            }
        }

        [$order, $payment] = DB::transaction(function () use ($shop, $itemCalcs, $customer, $calc, $source, $idempotencyKey, $activeGateway) {
            app(PlanQuotaService::class)->reserveMonthlyOrderSlot($shop);

            $orderNumber = 'PKO-' . date('Ymd') . '-' . strtoupper(Str::random(6));
            $printCode = app(CashOrderService::class)->generateUniquePrintCode($shop);

            $order = Order::create([
                'order_number' => $orderNumber,
                'print_code' => $printCode,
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
                'payment_mode' => Order::MODE_ONLINE,
                'payment_method' => 'razorpay',
                'approval_status' => Order::APPROVAL_NOT_REQUIRED,
                'print_authorized' => false,
                'source' => $source,
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($itemCalcs as $entry) {
                $entryDoc = $entry['doc'];
                $entryCfg = $entry['config'];
                $entryCalc = $entry['calc'];

                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'document_id' => $entryDoc->id,
                    'printer_id' => $entryCfg['printer_id'] ?? null,
                    'service_id' => $entryCfg['service_id'] ?? null,
                    'pages_count' => $entryCalc['selected_pages'],
                    'copies' => $entryCalc['copies'],
                    'sheets_count' => $entryCalc['sheets_count'],
                    'printed_sides_count' => $entryCalc['printed_sides_count'],
                    'unit_price' => $entryCalc['unit_price'],
                    'total_price' => $entryCalc['subtotal'],
                ]);

                OrderSetting::create([
                    'order_item_id' => $item->id,
                    'print_category' => $entryCfg['print_category'] ?? 'pdf',
                    'paper_size' => $entryCfg['paper_size'] ?? 'A4',
                    'print_mode' => $entryCfg['print_mode'] ?? 'bw',
                    'print_side' => $entryCfg['print_side'] ?? 'single',
                    'duplex_edge' => $this->pricingService->resolveEffectiveDuplexEdge(
                        $shop,
                        $entryDoc,
                        $entryCfg['print_side'] ?? 'single',
                        $entryCfg['duplex_edge'] ?? null,
                        $entryCfg['orientation'] ?? null
                    ),
                    'page_range' => $entryCfg['page_range'] ?? 'all',
                    'orientation' => $entryCfg['orientation'] ?? 'auto',
                    'scaling' => $entryCfg['scaling'] ?? 'fit_to_page',
                    'copies' => $entryCalc['copies'],
                    'photo_count_per_sheet' => $entryCfg['photo_count_per_sheet'] ?? null,
                    'photo_dimensions' => $entryCfg['photo_dimensions'] ?? null,
                    'print_configuration_snapshot' => $entryCfg,
                ]);
            }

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
                'gateway' => $activeGateway,
                'amount' => $order->total_amount,
                'currency' => $order->currency,
                'status' => Payment::STATUS_PENDING,
            ]);

            return [$order, $payment];
        });

        $amountPaise = (int) round(((float) $order->total_amount) * 100);
        $payment->update(['amount_paise' => $amountPaise, 'net_amount_paise' => $amountPaise]);

        if ($activeGateway === 'cashfree') {
            $cfAppId = trim((string) config('services.cashfree.app_id'));
            $cfSecret = trim((string) config('services.cashfree.secret_key'));
            $cfOrderId = $order->order_number;

            $cfResp = Http::withHeaders([
                'x-client-id' => $cfAppId,
                'x-client-secret' => $cfSecret,
                'x-api-version' => '2023-08-01',
            ])->timeout(15)->post(SiteSettingsService::getCashfreeBaseUrl() . '/orders', [
                'order_id' => $cfOrderId,
                'order_amount' => round((float) $order->total_amount, 2),
                'order_currency' => $order->currency ?: 'INR',
                'customer_details' => [
                    'customer_id' => 'cust_' . ($customer?->id ?? ('guest_' . $order->id)),
                    'customer_name' => $customer?->name ?: (SiteSettingsService::brandName() . ' Customer'),
                    'customer_email' => $customer?->email ?: ($shop->email ?: 'customer@eazyprynt.in'),
                    'customer_phone' => preg_replace('/\D+/', '', (string) ($customer?->phone ?: $shop->mobile ?: '9999999999')) ?: '9999999999',
                ],
                'order_meta' => [
                    'return_url' => route('customer.orders.track', $order->order_number) . '?cf_order_id={order_id}',
                ],
            ]);

            if (!$cfResp->successful()) {
                $payment->update(['status' => Payment::STATUS_FAILED]);
                $order->update(['payment_status' => Payment::STATUS_FAILED, 'status' => 'failed']);
                throw new RuntimeException('Failed to create Cashfree order: ' . ($cfResp->json('message') ?? $cfResp->body()));
            }

            $sessionId = (string) $cfResp->json('payment_session_id');
            $payment->update(['gateway_order_id' => $cfOrderId]);

            return [
                'gateway' => 'cashfree',
                'order' => $order->fresh(['items.settings']),
                'payment' => $payment->fresh(),
                'razorpay_order_id' => '',
                'razorpay_key_id' => '',
                'cashfree_order_id' => $cfOrderId,
                'cashfree_payment_session_id' => $sessionId,
                'cashfree_mode' => SiteSettingsService::getCashfreeCheckoutMode(),
                'amount_paise' => $amountPaise,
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
            'gateway' => 'razorpay',
            'order' => $order->fresh(['items.settings']),
            'payment' => $payment->fresh(),
            'razorpay_order_id' => $razorpayOrderId,
            'razorpay_key_id' => $keyId,
            'cashfree_order_id' => '',
            'cashfree_payment_session_id' => '',
            'cashfree_mode' => '',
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

    public function verifyCashfreeOrder(string $cashfreeOrderId): Payment
    {
        $cfAppId = trim((string) config('services.cashfree.app_id'));
        $cfSecret = trim((string) config('services.cashfree.secret_key'));
        if ($cfAppId === '' || $cfSecret === '') {
            throw new RuntimeException('Cashfree credentials are not configured.');
        }

        $resp = Http::withHeaders([
            'x-client-id' => $cfAppId,
            'x-client-secret' => $cfSecret,
            'x-api-version' => '2023-08-01',
        ])->timeout(15)->get(SiteSettingsService::getCashfreeBaseUrl() . '/orders/' . urlencode($cashfreeOrderId));

        if (!$resp->successful()) {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Unable to verify Cashfree order status.',
            ]);
        }

        if (strtoupper((string) $resp->json('order_status')) !== 'PAID') {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree payment is not completed yet.',
            ]);
        }

        $payment = Payment::where('gateway_order_id', $cashfreeOrderId)->firstOrFail();
        $expectedPaise = (int) ($payment->amount_paise ?: round(((float) $payment->amount) * 100));
        $reportedAmount = $resp->json('order_amount');
        if ($reportedAmount === null || $reportedAmount === '' || abs((int) round(((float) $reportedAmount) * 100) - $expectedPaise) > 1) {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree order amount mismatch.',
            ]);
        }

        $reportedCurrency = strtoupper((string) ($resp->json('order_currency') ?: 'INR'));
        $expectedCurrency = strtoupper((string) ($payment->currency ?: 'INR'));
        if ($reportedCurrency !== $expectedCurrency) {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree order currency mismatch.',
            ]);
        }

        $cfPaymentId = (string) ($resp->json('cf_order_id') ?: ('CF-' . $cashfreeOrderId));
        $this->markPaymentSuccessful($payment, $cfPaymentId, 'cashfree');

        return $payment->fresh(['order.printJobs']);
    }

    /**
     * @return array{processed: bool, duplicate: bool, event_type: string}
     */
    public function handleCashfreeWebhook(string $rawBody, string $signature, string $timestamp): array
    {
        $secret = trim((string) (config('services.cashfree.webhook_secret') ?: config('services.cashfree.secret_key')));
        if ($secret === '') {
            throw new RuntimeException('Cashfree webhook secret is not configured.');
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $secret, true));
        if (!hash_equals($expected, $signature)) {
            throw ValidationException::withMessages(['signature' => 'Invalid Cashfree webhook signature.']);
        }

        if ($timestamp !== '' && ctype_digit($timestamp)) {
            $tsSec = strlen($timestamp) > 10 ? (int) floor(((int) $timestamp) / 1000) : (int) $timestamp;
            if (abs(now()->timestamp - $tsSec) > 86400) {
                throw ValidationException::withMessages(['signature' => 'Stale Cashfree webhook timestamp.']);
            }
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw ValidationException::withMessages(['payload' => 'Invalid JSON webhook payload.']);
        }

        $eventType = (string) ($payload['type'] ?? 'unknown');
        $orderId = (string) ($payload['data']['order']['order_id'] ?? '');
        $cfPaymentId = (string) ($payload['data']['payment']['cf_payment_id'] ?? '');
        $eventId = hash('sha256', 'cashfree|' . $timestamp . '|' . $rawBody);

        return DB::transaction(function () use ($eventType, $orderId, $cfPaymentId, $eventId, $payload, $signature): array {
            $existing = PaymentWebhook::where('event_id', $eventId)->lockForUpdate()->first();
            if ($existing && $existing->processed) {
                return ['processed' => true, 'duplicate' => true, 'event_type' => $eventType];
            }

            $webhook = $existing ?: PaymentWebhook::create([
                'gateway' => 'cashfree',
                'event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $payload,
                'signature' => $signature,
                'processed' => false,
                'created_at' => now(),
            ]);

            if ($orderId !== '') {
                $gwAmount = $payload['data']['payment']['payment_amount'] ?? ($payload['data']['order']['order_amount'] ?? null);
                $gwCurrency = strtoupper((string) ($payload['data']['payment']['payment_currency'] ?? ($payload['data']['order']['order_currency'] ?? 'INR')));

                $payment = Payment::where('gateway_order_id', $orderId)->first();
                if ($payment) {
                    if ($eventType === 'PAYMENT_SUCCESS_WEBHOOK' && $cfPaymentId !== '') {
                        $expectedPaise = (int) ($payment->amount_paise ?: round(((float) $payment->amount) * 100));
                        if ($gwAmount !== null && abs((int) round(((float) $gwAmount) * 100) - $expectedPaise) > 1) {
                            throw ValidationException::withMessages(['amount' => 'Cashfree webhook payment amount mismatch.']);
                        }
                        if ($gwCurrency !== strtoupper((string) ($payment->currency ?: 'INR'))) {
                            throw ValidationException::withMessages(['currency' => 'Cashfree webhook currency mismatch.']);
                        }
                        $this->markPaymentSuccessful($payment, $cfPaymentId, 'cashfree');
                    } elseif (in_array($eventType, ['PAYMENT_FAILED_WEBHOOK', 'PAYMENT_USER_DROPPED_WEBHOOK'], true)) {
                        $this->markPaymentFailed($payment);
                    }
                } else {
                    $subPayment = \App\Models\SubscriptionPayment::where('gateway_order_id', $orderId)->first();
                    if ($subPayment && $eventType === 'PAYMENT_SUCCESS_WEBHOOK' && $cfPaymentId !== '') {
                        $expectedPaise = (int) ($subPayment->amount_paise ?: round(((float) $subPayment->amount) * 100));
                        if ($gwAmount !== null && abs((int) round(((float) $gwAmount) * 100) - $expectedPaise) > 1) {
                            throw ValidationException::withMessages(['amount' => 'Cashfree subscription webhook amount mismatch.']);
                        }
                        if ($gwCurrency !== strtoupper((string) ($subPayment->currency ?: 'INR'))) {
                            throw ValidationException::withMessages(['currency' => 'Cashfree subscription webhook currency mismatch.']);
                        }
                        app(SaasSubscriptionBillingService::class)->markSubscriptionPaid($subPayment, $cfPaymentId);
                    } elseif ($subPayment && $eventType === 'PAYMENT_FAILED_WEBHOOK' && $subPayment->status !== 'success') {
                        $subPayment->update(['status' => 'failed']);
                    }
                }
            }

            $webhook->update(['processed' => true, 'processed_at' => now()]);

            return ['processed' => true, 'duplicate' => false, 'event_type' => $eventType];
        });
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

        return DB::transaction(function () use ($eventType, $entity, $eventId, $payload, $signature): array {
            $existing = PaymentWebhook::where('event_id', $eventId)->lockForUpdate()->first();
            if ($existing && $existing->processed) {
                return ['processed' => true, 'duplicate' => true, 'event_type' => $eventType];
            }

            if (!$existing) {
                try {
                    $webhook = PaymentWebhook::create([
                        'gateway' => 'razorpay',
                        'event_id' => $eventId,
                        'event_type' => $eventType,
                        'payload' => $payload,
                        'signature' => $signature,
                        'processed' => false,
                        'created_at' => now(),
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    $existing = PaymentWebhook::where('event_id', $eventId)->lockForUpdate()->first();
                    if ($existing && $existing->processed) {
                        return ['processed' => true, 'duplicate' => true, 'event_type' => $eventType];
                    }
                    $webhook = $existing;
                }
            } else {
                $webhook = $existing;
            }

            $gatewayOrderId = $entity['order_id'] ?? ($payload['payload']['order']['entity']['id'] ?? null);
            $gatewayPaymentId = $entity['id'] ?? null;
            $method = $entity['method'] ?? null;

            if ($gatewayOrderId) {
                $gwAmountPaise = isset($entity['amount']) ? (int) $entity['amount'] : null;
                $gwCurrency = strtoupper((string) ($entity['currency'] ?? 'INR'));

                $payment = Payment::where('gateway_order_id', $gatewayOrderId)->first();
                if ($payment) {
                    if (in_array($eventType, ['payment.captured', 'order.paid'], true) && $gatewayPaymentId) {
                        $expectedPaise = (int) ($payment->amount_paise ?: round(((float) $payment->amount) * 100));
                        if ($gwAmountPaise !== null && abs($gwAmountPaise - $expectedPaise) > 1) {
                            throw ValidationException::withMessages(['amount' => 'Razorpay webhook amount mismatch.']);
                        }
                        if ($gwCurrency !== strtoupper((string) ($payment->currency ?: 'INR'))) {
                            throw ValidationException::withMessages(['currency' => 'Razorpay webhook currency mismatch.']);
                        }
                        $this->markPaymentSuccessful($payment, (string) $gatewayPaymentId, $method);
                    } elseif ($eventType === 'payment.failed') {
                        $this->markPaymentFailed($payment);
                    }
                } else {
                    // Check SaaS SubscriptionPayment (collected cleanly into platform revenue)
                    $subPayment = \App\Models\SubscriptionPayment::where('gateway_order_id', $gatewayOrderId)->first();
                    if ($subPayment && in_array($eventType, ['payment.captured', 'order.paid'], true) && $gatewayPaymentId) {
                        $expectedPaise = (int) ($subPayment->amount_paise ?: round(((float) $subPayment->amount) * 100));
                        if ($gwAmountPaise !== null && abs($gwAmountPaise - $expectedPaise) > 1) {
                            throw ValidationException::withMessages(['amount' => 'Razorpay subscription webhook amount mismatch.']);
                        }
                        if ($gwCurrency !== strtoupper((string) ($subPayment->currency ?: 'INR'))) {
                            throw ValidationException::withMessages(['currency' => 'Razorpay subscription webhook currency mismatch.']);
                        }
                        app(SaasSubscriptionBillingService::class)->markSubscriptionPaid($subPayment, (string) $gatewayPaymentId);
                    } elseif ($subPayment && $eventType === 'payment.failed' && $subPayment->status !== 'success') {
                        $subPayment->update(['status' => 'failed']);
                    }
                }
            }

            $this->routeService->handleRouteWebhookEvent($eventType, $payload);

            if ($webhook) {
                $webhook->update([
                    'processed' => true,
                    'processed_at' => now(),
                ]);
            }

            return ['processed' => true, 'duplicate' => false, 'event_type' => $eventType];
        });
    }

    public function markPaymentSuccessful(Payment $payment, string $gatewayPaymentId, ?string $method = null): PrintJob
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId, $method) {
            /** @var Payment $locked */
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            $order = Order::with('items.settings', 'items.document', 'shop')->lockForUpdate()->findOrFail($locked->order_id);

            $existingJob = PrintJob::where('order_id', $order->id)->first();
            if ($locked->status === Payment::STATUS_SUCCESS && $existingJob) {
                app(RevenueLedgerService::class)->recordOnlinePrintAuthorized($order, $existingJob);
                return $existingJob;
            }

            if ((int) $locked->shop_id !== (int) $order->shop_id) {
                throw ValidationException::withMessages(['payment' => 'Payment shop mismatch.']);
            }

            $expectedPaise = (int) round(((float) $order->total_amount) * 100);
            if ($locked->amount_paise > 0 && $expectedPaise > 0 && (int) $locked->amount_paise !== $expectedPaise) {
                throw ValidationException::withMessages(['payment' => 'Payment amount mismatch against order total.']);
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
                'payment_mode' => Order::MODE_ONLINE,
                'payment_method' => $method ?? ($locked->gateway === 'bypass' ? 'bypass' : 'razorpay'),
                'approval_status' => Order::APPROVAL_NOT_REQUIRED,
                'print_authorized' => true,
                'print_authorized_at' => $order->print_authorized_at ?? now(),
            ]);

            app(PrintAuthorizationService::class)->assertOrderAuthorizedForPrint($order->fresh(['items.document', 'shop']), $order->shop);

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

            $firstJob = null;
            foreach ($order->items as $item) {
                $settings = $item->settings;

                $job = PrintJob::firstOrCreate(
                    ['order_id' => $order->id, 'order_item_id' => $item->id],
                    [
                        'job_uid' => 'PJ-' . date('Ymd') . '-' . strtoupper(Str::random(6)),
                        'shop_id' => $order->shop_id,
                        'order_item_id' => $item->id,
                        'customer_id' => $order->customer_id,
                        'document_id' => $item->document_id,
                        'printer_id' => $item->printer_id,
                        'payment_id' => $locked->id,
                        'status' => PrintJob::STATUS_QUEUED,
                        'pages_count' => $item->pages_count,
                        'copies' => $item->copies,
                        'configuration' => [
                            'print_category' => $settings?->print_category ?? 'pdf',
                            'paper_size' => $settings?->paper_size ?? 'A4',
                            'print_mode' => $settings?->print_mode ?? 'bw',
                            'print_side' => $settings?->print_side ?? 'single',
                            'duplex_edge' => $settings?->duplex_edge ?? (($settings?->print_side ?? 'single') === 'double' ? 'long_edge' : null),
                            'page_range' => $settings?->page_range ?? 'all',
                            'orientation' => $settings?->orientation ?? 'auto',
                            'scaling' => $settings?->scaling ?? 'fit_to_page',
                        ],
                        'queued_at' => now(),
                    ]
                );

                if ($job->wasRecentlyCreated) {
                    PrintJobLog::create([
                        'print_job_id' => $job->id,
                        'status' => PrintJob::STATUS_QUEUED,
                        'message' => 'Print job queued automatically after verified payment.',
                        'created_at' => now(),
                    ]);
                    $this->routingService->routeJob($job);
                }
                if (!$firstJob) {
                    $firstJob = $job;
                }
            }

            $this->routeService->recordTransferForPayment($locked->fresh());
            app(RevenueLedgerService::class)->recordOnlinePrintAuthorized($order->fresh(), $firstJob);

            return $firstJob->fresh();
        });
    }

    public function markPaymentFailed(Payment $payment): void
    {
        if ($payment->status === Payment::STATUS_SUCCESS) {
            return;
        }

        DB::transaction(function () use ($payment): void {
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);
            if ($locked->status === Payment::STATUS_SUCCESS || $locked->status === Payment::STATUS_FAILED) {
                return;
            }
            $locked->update(['status' => Payment::STATUS_FAILED]);
            if ($locked->order) {
                $locked->order->update(['payment_status' => 'failed', 'status' => 'failed']);
                app(PlanQuotaService::class)->releaseMonthlyOrderSlot($locked->order->shop);
            }
        });
    }

    public function refundPayment(Payment $payment, ?float $amount = null, ?string $reason = null, ?User $actor = null): Refund
    {
        $refundAmount = $amount ?? (float) $payment->amount;
        if ($refundAmount <= 0 || $refundAmount > ((float) $payment->amount + 0.01)) {
            throw ValidationException::withMessages(['amount' => 'Invalid refund amount requested.']);
        }

        // Atomically claim refund lock on the DB row before invoking external gateway API
        $lockedPayment = DB::transaction(function () use ($payment): ?Payment {
            /** @var Payment|null $row */
            $row = Payment::where('id', $payment->id)->lockForUpdate()->first();
            if (!$row || $row->status !== Payment::STATUS_SUCCESS || !$row->gateway_payment_id) {
                return null;
            }
            $row->update(['status' => 'refund_pending']);
            return $row;
        });

        if (!$lockedPayment) {
            throw ValidationException::withMessages(['payment' => 'Payment is already being refunded or is not eligible for refund.']);
        }

        try {
            if ($lockedPayment->gateway === 'cashfree') {
                $cfAppId = trim((string) config('services.cashfree.app_id'));
                $cfSecret = trim((string) config('services.cashfree.secret_key'));
                if ($cfAppId === '' || $cfSecret === '') {
                    throw new RuntimeException('Cashfree credentials are not configured.');
                }

                $cfRefundId = 'rfnd_' . $lockedPayment->id . '_' . \Illuminate\Support\Str::random(8);
                $response = Http::withHeaders([
                    'x-client-id' => $cfAppId,
                    'x-client-secret' => $cfSecret,
                    'x-api-version' => '2023-08-01',
                ])->timeout(15)->post(SiteSettingsService::getCashfreeBaseUrl() . '/orders/' . urlencode((string) $lockedPayment->gateway_order_id) . '/refunds', [
                    'refund_amount' => round($refundAmount, 2),
                    'refund_id' => $cfRefundId,
                    'refund_note' => $reason ?? (SiteSettingsService::brandName() . ' refund'),
                ]);

                if (!$response->successful()) {
                    throw new RuntimeException('Cashfree refund failed: ' . ($response->json('message') ?? $response->body()));
                }

                $gatewayRefundId = (string) ($response->json('cf_refund_id') ?: $cfRefundId);
            } else {
                $keyId = (string) config('services.razorpay.key_id');
                $keySecret = (string) config('services.razorpay.key_secret');
                if ($keyId === '' || $keySecret === '') {
                    throw new RuntimeException('Razorpay credentials are not configured.');
                }

                $response = Http::withBasicAuth($keyId, $keySecret)
                    ->timeout(15)
                    ->post("https://api.razorpay.com/v1/payments/{$lockedPayment->gateway_payment_id}/refund", [
                        'amount' => (int) round($refundAmount * 100),
                        'notes' => ['reason' => $reason ?? (SiteSettingsService::brandName() . ' refund')],
                    ]);

                if (!$response->successful()) {
                    throw new RuntimeException('Razorpay refund failed: ' . ($response->json('error.description') ?? $response->body()));
                }

                $gatewayRefundId = (string) $response->json('id');
            }
        } catch (\Throwable $e) {
            Payment::where('id', $lockedPayment->id)
                ->where('status', 'refund_pending')
                ->update(['status' => Payment::STATUS_SUCCESS]);
            throw $e;
        }

        return DB::transaction(function () use ($lockedPayment, $refundAmount, $reason, $actor, $gatewayRefundId) {
            $refund = Refund::create([
                'payment_id' => $lockedPayment->id,
                'order_id' => $lockedPayment->order_id,
                'shop_id' => $lockedPayment->shop_id,
                'gateway_refund_id' => $gatewayRefundId,
                'amount' => $refundAmount,
                'reason' => $reason,
                'status' => 'completed',
                'initiated_by' => $actor?->id,
                'processed_at' => now(),
            ]);

            $lockedPayment->update(['status' => Payment::STATUS_REFUNDED]);
            if ($lockedPayment->order) {
                $lockedPayment->order->update(['payment_status' => 'refunded', 'status' => 'refunded', 'print_authorized' => false]);
                app(PlanQuotaService::class)->releaseMonthlyOrderSlot($lockedPayment->order->shop);
                app(RevenueLedgerService::class)->recordRefundReversal($lockedPayment->order, (float) $refundAmount, $gatewayRefundId);
            }

            PrintJob::where('order_id', $lockedPayment->order_id)
                ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_FAILED])
                ->update(['status' => PrintJob::STATUS_CANCELLED]);

            Transaction::create([
                'shop_id' => $lockedPayment->shop_id,
                'order_id' => $lockedPayment->order_id,
                'payment_id' => $lockedPayment->id,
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
