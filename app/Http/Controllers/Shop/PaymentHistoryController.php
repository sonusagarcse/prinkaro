<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Shop;
use App\Services\PaymentService;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentHistoryController extends Controller
{
    private const OTP_TTL_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $payments = Payment::with(['order', 'refunds'])
            ->where('shop_id', $shop->id)
            ->where('status', Payment::STATUS_SUCCESS)
            ->latest('paid_at')
            ->latest()
            ->paginate(20);

        $shopEmail = trim((string) ($shop->email ?: $shop->owner?->email ?: ''));

        return view('shop.payments.index', compact('shop', 'payments', 'shopEmail'));
    }

    public function sendRefundOtp(Request $request, Payment $payment): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        if ((int) $payment->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant refund is forbidden.');
        }

        if ($payment->status !== Payment::STATUS_SUCCESS) {
            return response()->json([
                'success' => false,
                'message' => 'Only successful payments can be refunded.',
            ], 422);
        }

        $recipient = trim((string) ($shop->email ?: $shop->owner?->email ?: ''));
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Shop email address is missing or invalid. Please update it in Shop Profile first.',
            ], 422);
        }

        $isFaked = Mail::getFacadeRoot() instanceof MailFake;
        if (!SiteSettingsService::isMailConfigured() && !$isFaked) {
            return response()->json([
                'success' => false,
                'message' => 'SMTP email is not configured on the platform. Please contact Super Admin.',
            ], 422);
        }

        try {
            SiteSettingsService::syncRuntimeMailConfig(true);
            $otp = (string) random_int(100000, 999999);
            $key = $this->otpCacheKey($shop->id, $payment->id, $request->user()->id);

            Cache::put($key, [
                'hash' => Hash::make($otp),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp,
            ], now()->addMinutes(self::OTP_TTL_MINUTES));

            $brandName = SiteSettingsService::brandName();
            Mail::to($recipient)->send(new SystemNotificationMail(
                emailSubject: "{$brandName} — Refund Verification OTP ({$otp})",
                heading: 'Confirm Customer Payment Refund',
                introLine: "A refund was requested from {$shop->name} by {$request->user()->name}. Enter the 6-digit OTP below to authorize and process this refund.",
                details: [
                    'Shop' => $shop->name,
                    'Order Number' => (string) ($payment->order?->order_number ?? ('#' . $payment->order_id)),
                    'Payment ID' => (string) ($payment->gateway_payment_id ?? ('#' . $payment->id)),
                    'Refund Amount' => '₹' . number_format((float) $payment->amount, 2),
                    'Verification OTP' => $otp,
                    'Valid For' => self::OTP_TTL_MINUTES . ' minutes',
                ],
                outroLine: 'If you did not request this refund, do not share this OTP and review your shop staff activity.',
                badgeText: 'Refund OTP',
            ));

            AuditLog::record('shop.refund_otp_sent', $request->user(), $payment, null, [
                'shop_id' => $shop->id,
                'recipient' => $recipient,
            ], $request);

            return response()->json([
                'success' => true,
                'message' => "6-digit refund OTP sent to {$recipient} (valid for " . self::OTP_TTL_MINUTES . ' minutes).',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not send refund OTP: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        if ((int) $payment->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant refund is forbidden.');
        }

        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $key = $this->otpCacheKey($shop->id, $payment->id, $request->user()->id);
        $payload = Cache::get($key);

        if (!is_array($payload) || empty($payload['hash']) || now()->timestamp > (int) ($payload['expires_at'] ?? 0)) {
            Cache::forget($key);
            throw ValidationException::withMessages([
                'otp' => 'Refund OTP has expired or was not requested. Please send a new OTP to your shop email.',
            ]);
        }

        $attempts = (int) ($payload['attempts'] ?? 0) + 1;
        if ($attempts > self::MAX_ATTEMPTS) {
            Cache::forget($key);
            throw ValidationException::withMessages([
                'otp' => 'Too many invalid OTP attempts. Please request a fresh refund OTP.',
            ]);
        }

        if (!Hash::check(trim((string) $validated['otp']), (string) $payload['hash'])) {
            $payload['attempts'] = $attempts;
            Cache::put($key, $payload, now()->addMinutes(self::OTP_TTL_MINUTES));
            throw ValidationException::withMessages([
                'otp' => 'Invalid refund OTP. Please check your shop email and try again.',
            ]);
        }

        Cache::forget($key);

        $this->paymentService->refundPayment($payment, null, $validated['reason'] ?? 'Shop initiated refund', $request->user());

        return back()->with('success', 'Refund verified via email OTP and processed successfully.');
    }

    private function otpCacheKey(int $shopId, int $paymentId, int $userId): string
    {
        return "shop_refund_otp:{$shopId}:{$paymentId}:{$userId}";
    }
}
