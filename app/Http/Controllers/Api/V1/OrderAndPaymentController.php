<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\Shop;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class OrderAndPaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'document_id' => ['required', 'integer', 'exists:documents,id'],
            'printer_id' => ['nullable', 'integer'],
            'paper_size' => ['required', 'in:A4,A3,Legal,Letter,Custom'],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double'],
            'page_range' => ['nullable', 'string', 'max:120'],
            'orientation' => ['nullable', 'in:portrait,landscape,auto'],
            'scaling' => ['nullable', 'in:fit_to_page,actual_size,fit_printable_area'],
            'copies' => ['required', 'integer', 'min:1', 'max:200'],
            'service_id' => ['nullable', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_mobile' => ['nullable', 'string', 'max:20'],
        ]);

        $shop = Shop::with('settings')->where('slug', $validated['shop_slug'])->firstOrFail();
        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json(['success' => false, 'message' => 'Shop is not accepting orders.'], Response::HTTP_FORBIDDEN);
        }

        $document = Document::where('id', $validated['document_id'])
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $customer = null;
        if (!empty($validated['customer_mobile']) || !empty($validated['customer_name'])) {
            $customer = Customer::firstOrCreate(
                ['shop_id' => $shop->id, 'mobile' => $validated['customer_mobile'] ?? null],
                ['name' => $validated['customer_name'] ?? 'Guest Customer', 'user_id' => $request->user()?->id]
            );
        }

        try {
            $result = $this->paymentService->createOrderAndRazorpayOrder($shop, $document, $validated, $customer);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->json([
            'success' => true,
            'message' => !empty($result['bypassed'])
                ? 'Gateway bypassed (Test Mode). Print job queued directly!'
                : 'Order created. Complete Razorpay payment to queue print job.',
            'data' => [
                'order_id' => $result['order']->id,
                'order_number' => $result['order']->order_number,
                'total_amount' => $result['order']->total_amount,
                'currency' => $result['order']->currency,
                'gateway_bypassed' => !empty($result['bypassed']),
                'razorpay_order_id' => $result['razorpay_order_id'],
                'razorpay_key_id' => $result['razorpay_key_id'],
                'amount_paise' => $result['amount_paise'],
                'tracking_url' => route('customer.orders.track', $result['order']->order_number),
            ],
        ], Response::HTTP_CREATED);
    }

    public function showOrder(string $orderNumber): JsonResponse
    {
        $order = Order::with(['items.settings', 'printJobs', 'invoice'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'order_number' => $order->order_number,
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
                    'failure_reason' => $j->failure_reason,
                ]),
            ],
        ]);
    }

    public function verifyPayment(Request $request): JsonResponse
    {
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
