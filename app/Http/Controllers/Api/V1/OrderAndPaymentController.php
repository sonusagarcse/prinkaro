<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\Shop;
use App\Services\CashOrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class OrderAndPaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly CashOrderService $cashOrderService
    ) {
    }

    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'document_id' => ['required_without:documents', 'nullable', 'integer', 'exists:documents,id'],
            'upload_token' => ['required_without:documents', 'nullable', 'string', 'size:64'],
            'documents' => ['nullable', 'array', 'min:1', 'max:24'],
            'documents.*.document_id' => ['required', 'integer', 'exists:documents,id'],
            'documents.*.upload_token' => ['required', 'string', 'size:64'],
            'documents.*.print_mode' => ['nullable', 'in:bw,grayscale,color'],
            'printer_id' => ['nullable', 'integer'],
            'print_category' => ['nullable', 'in:pdf,passport_photo,id_card'],
            'paper_size' => ['required', \App\Models\PricingRule::paperSizeValidationRule()],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double,double_long,double_short'],
            'duplex_edge' => ['nullable', 'in:long_edge,short_edge'],
            'page_range' => ['nullable', 'string', 'max:120'],
            'color_pages' => ['nullable', 'string', 'max:120'],
            'orientation' => ['nullable', 'in:portrait,landscape,auto'],
            'scaling' => ['nullable', 'in:fit_to_page,actual_size,fit_printable_area'],
            'copies' => ['required', 'integer', 'min:1', 'max:200'],
            'photo_count_per_sheet' => ['nullable', 'integer', 'min:1', 'max:48'],
            'passport_name' => ['nullable', 'string', 'max:40'],
            'passport_dob' => ['nullable', 'string', 'max:25'],
            'photo_dimensions' => ['nullable', 'array'],
            'service_id' => ['nullable', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_mobile' => ['nullable', 'string', 'max:20'],
            'payment_mode' => ['nullable', 'in:online,cash'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $normalizedDuplex = \App\Models\OrderSetting::normalizeDuplexSelection(
            $validated['print_side'],
            $validated['duplex_edge'] ?? null
        );
        $validated['print_side'] = $normalizedDuplex['print_side'];
        $validated['duplex_edge'] = $normalizedDuplex['duplex_edge'];

        $shop = Shop::with('settings')->where('slug', $validated['shop_slug'])->firstOrFail();
        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json(['success' => false, 'message' => 'Shop is not accepting orders.'], Response::HTTP_FORBIDDEN);
        }

        if ($shop->isCurrentlyClosed()) {
            return response()->json(['success' => false, 'message' => 'This shop is currently closed. Please visit again during working hours.'], Response::HTTP_FORBIDDEN);
        }

        try {
            app(\App\Services\PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Shop license is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        $paymentMode = $validated['payment_mode'] ?? Order::MODE_ONLINE;
        $onlineOn = (bool) ($shop->settings?->online_payment_enabled ?? true);
        $cashOn = (bool) ($shop->settings?->cash_payment_enabled ?? false);

        if (!$onlineOn && !$cashOn) {
            return response()->json(['success' => false, 'message' => 'Checkout is currently unavailable: no payment method is enabled by this shop.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($paymentMode === Order::MODE_ONLINE && !$onlineOn) {
            return response()->json(['success' => false, 'message' => 'Online payment is disabled for this shop.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($paymentMode === Order::MODE_ONLINE && $shop->isAgentOfflineForPrinting()) {
            return response()->json([
                'success' => false,
                'agent_offline' => true,
                'message' => 'Counter Print Agent is currently offline. Online payment is paused until the shop PC is online.' . ($cashOn ? ' Please choose Cash Payment at counter.' : ''),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($paymentMode === Order::MODE_CASH && !$cashOn) {
            return response()->json(['success' => false, 'message' => 'Cash payment is disabled for this shop.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $docPairs = !empty($validated['documents'])
            ? $validated['documents']
            : [['document_id' => $validated['document_id'], 'upload_token' => $validated['upload_token']]];

        $documentsList = [];
        $documentModeOverrides = [];
        foreach ($docPairs as $idx => $pair) {
            $doc = Document::where('id', $pair['document_id'])
                ->where('shop_id', $shop->id)
                ->firstOrFail();
            if (!$doc->verifyUploadToken($pair['upload_token'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid document upload token. Please re-upload your document.',
                ], Response::HTTP_FORBIDDEN);
            }
            $documentsList[] = $doc;
            $documentModeOverrides[$idx] = !empty($pair['print_mode']) ? (string) $pair['print_mode'] : null;
        }
        $document = $documentsList[0];

        $isPassportCategory = ($validated['print_category'] ?? 'pdf') === 'passport_photo';
        $needsPassportSheet = $isPassportCategory && !empty($validated['photo_count_per_sheet']);
        if ($isPassportCategory) {
            $pCfg = $shop->settings ? $shop->settings->effectivePassportConfig() : [];
            if (!empty($pCfg['passport_printer_id']) && empty($validated['printer_id'])) {
                $validated['printer_id'] = (int) $pCfg['passport_printer_id'];
            }
        }

        $customer = null;
        if (!empty($validated['customer_mobile']) || !empty($validated['customer_name'])) {
            $customer = Customer::firstOrCreate(
                ['shop_id' => $shop->id, 'mobile' => $validated['customer_mobile'] ?? null],
                ['name' => $validated['customer_name'] ?? 'Guest Customer', 'user_id' => $request->user()?->id]
            );
        }

        $idempotencyKey = $validated['idempotency_key'] ?? ($request->header('X-Idempotency-Key') ?: null);
        $safeIdem = $idempotencyKey ? mb_substr((string) $idempotencyKey, 0, 100) : null;

        $orderEntries = [];
        $pricingService = app(\App\Services\PricingService::class);
        $entryConfig = $validated;
        $entryConfig['clamp_color_pages'] = count($documentsList) > 1;
        foreach ($documentsList as $idx => $docItem) {
            $itemCfg = $entryConfig;
            $modeOverride = $documentModeOverrides[$idx] ?? null;
            if ($modeOverride !== null) {
                $itemCfg['print_mode'] = $modeOverride;
                if ((int) ($docItem->page_count ?? 1) <= 1) {
                    unset($itemCfg['color_pages']);
                }
            }
            foreach ($pricingService->buildSplitEntries($shop, $docItem, $itemCfg) as $splitEntry) {
                $orderEntries[] = $splitEntry;
            }
        }

        if ($paymentMode === Order::MODE_ONLINE) {
            /** @var \App\Services\SmartPrinterRoutingService $routingService */
            $routingService = app(\App\Services\SmartPrinterRoutingService::class);
            $missingModes = [];
            foreach ($orderEntries as $splitEntry) {
                $cfg = $splitEntry['config'] ?? $validated;
                if (!$routingService->hasCompatibleOnlinePrinter($shop, $cfg)) {
                    $modeLabel = match ($cfg['print_mode'] ?? 'bw') {
                        'color' => 'Color',
                        'grayscale' => 'Grayscale',
                        default => 'B&W',
                    };
                    if (($cfg['print_side'] ?? 'single') === 'double') {
                        $modeLabel .= ' (Double-Sided)';
                    }
                    $missingModes[$modeLabel] = true;
                }
            }

            if (!empty($missingModes)) {
                $isDedicatedPassportOffline = $isPassportCategory && !empty($validated['printer_id']);
                $isReservedPassportOnly = !$isPassportCategory
                    && (bool) ($shop->settings?->isPassportPrinterExclusive())
                    && !empty($missingModes['Color']);
                $offlineMsg = $isDedicatedPassportOffline
                    ? ('Dedicated Passport Photo printer is currently offline. Please ask the shopkeeper to turn ON the Passport printer' . ($cashOn ? ', or pay Cash at counter.' : '.'))
                    : ($isReservedPassportOnly
                        ? ('No normal Color printer is online right now (the Passport Printer is reserved for Passport Photos only). Please switch to B&W, ask the shopkeeper to turn ON another Color printer' . ($cashOn ? ', or pay Cash at counter.' : '.'))
                        : ('No compatible online printer for ' . implode(' + ', array_keys($missingModes)) . ' right now. Please switch print mode, ask the shopkeeper to turn ON the printer' . ($cashOn ? ', or pay Cash at counter.' : '.')));
                return response()->json([
                    'success' => false,
                    'printer_offline' => true,
                    'unavailable_modes' => array_keys($missingModes),
                    'message' => $offlineMsg,
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if ($needsPassportSheet) {
            app(\App\Services\PassportPhotoService::class)->generateSheet(
                $shop,
                $document,
                (string) $validated['paper_size'],
                (int) $validated['photo_count_per_sheet'],
                (string) ($validated['orientation'] ?? 'portrait'),
                [
                    'name' => $validated['passport_name'] ?? null,
                    'dob' => $validated['passport_dob'] ?? null,
                ]
            );
        }

        if ($paymentMode === Order::MODE_CASH) {
            $order = $this->cashOrderService->createCashOrder(
                $shop,
                count($orderEntries) > 1 ? $orderEntries : ($orderEntries[0] ?? $document),
                $validated,
                $customer,
                $safeIdem
            );

            return response()->json([
                'success' => true,
                'message' => 'Cash print order submitted! Show your Print Code to the shopkeeper.',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'payment_mode' => Order::MODE_CASH,
                    'print_code' => $order->print_code,
                    'approval_status' => $order->approval_status,
                    'payment_status' => $order->payment_status,
                    'print_authorized' => false,
                    'total_amount' => $order->total_amount,
                    'currency' => $order->currency,
                    'tracking_url' => route('customer.orders.track', $order->order_number),
                ],
            ], Response::HTTP_CREATED);
        }

        try {
            $result = $this->paymentService->createOrderAndRazorpayOrder(
                $shop,
                count($orderEntries) > 1 ? $orderEntries : ($orderEntries[0] ?? $document),
                $validated,
                $customer,
                'qr_portal',
                $safeIdem
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order created. Complete online payment to queue print job.',
            'data' => [
                'gateway' => $result['gateway'] ?? 'razorpay',
                'order_id' => $result['order']->id,
                'order_number' => $result['order']->order_number,
                'payment_mode' => Order::MODE_ONLINE,
                'total_amount' => $result['order']->total_amount,
                'currency' => $result['order']->currency,
                'razorpay_order_id' => $result['razorpay_order_id'],
                'razorpay_key_id' => $result['razorpay_key_id'],
                'cashfree_order_id' => $result['cashfree_order_id'] ?? '',
                'cashfree_payment_session_id' => $result['cashfree_payment_session_id'] ?? '',
                'cashfree_mode' => $result['cashfree_mode'] ?? '',
                'amount_paise' => $result['amount_paise'],
                'tracking_url' => route('customer.orders.track', $result['order']->order_number),
            ],
        ], Response::HTTP_CREATED);
    }

    public function showOrder(string $orderNumber): JsonResponse
    {
        $order = Order::with(['items.settings', 'printJobs.printer', 'invoice'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
                'print_code' => $order->print_code,
                'payment_mode' => $order->payment_mode ?: Order::MODE_ONLINE,
                'approval_status' => $order->approval_status,
                'print_authorized' => (bool) $order->print_authorized,
                'rejection_reason' => $order->rejection_reason,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total_amount' => $order->total_amount,
                'currency' => $order->currency,
                'invoice_number' => $order->invoice?->invoice_number,
                'print_jobs' => $order->printJobs->map(fn ($j) => [
                    'job_uid' => $j->job_uid,
                    'status' => $j->status,
                    'pages_count' => $j->pages_count,
                    'copies' => $j->copies,
                    'print_category' => (string) ($j->configuration['print_category'] ?? 'pdf'),
                    'passport_paper_confirmed' => (bool) ($j->configuration['passport_paper_confirmed'] ?? false),
                    'waiting_for_printer' => (bool) $j->waiting_for_printer,
                    'awaiting_confirmation' => (bool) $j->awaiting_confirmation,
                    'printer_name' => $j->printer?->name,
                    'failure_reason' => $j->failure_reason,
                ]),
            ],
        ]);
    }

    public function verifyPayment(Request $request): JsonResponse
    {
        if ($request->input('gateway') === 'cashfree' || $request->filled('cashfree_order_id')) {
            $validated = $request->validate([
                'cashfree_order_id' => ['required', 'string', 'max:120'],
            ]);

            $payment = $this->paymentService->verifyCashfreeOrder($validated['cashfree_order_id']);

            return response()->json([
                'success' => true,
                'message' => 'Payment verified and print job queued.',
                'data' => [
                    'order_number' => $payment->order->order_number,
                    'payment_status' => $payment->status,
                    'tracking_url' => route('customer.orders.track', $payment->order->order_number),
                ],
            ]);
        }

        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $payment = $this->paymentService->verifyCheckoutSignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        return response()->json([
            'success' => true,
            'message' => 'Payment verified and print job queued.',
            'data' => [
                'order_number' => $payment->order->order_number,
                'payment_status' => $payment->status,
                'tracking_url' => route('customer.orders.track', $payment->order->order_number),
            ],
        ]);
    }

    public function cashfreeWebhook(Request $request): JsonResponse
    {
        $signature = (string) $request->header('x-webhook-signature', '');
        $timestamp = (string) $request->header('x-webhook-timestamp', '');

        if ($signature === '' || $timestamp === '') {
            return response()->json(['success' => false, 'message' => 'Missing Cashfree webhook headers.'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->paymentService->handleCashfreeWebhook($request->getContent(), $signature, $timestamp);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function webhook(Request $request): JsonResponse
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $eventId = $request->header('X-Razorpay-Event-Id');

        if ($signature === '') {
            return response()->json(['success' => false, 'message' => 'Missing signature header.'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->paymentService->handleWebhook(
            $request->getContent(),
            $signature,
            $eventId ? (string) $eventId : null
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
