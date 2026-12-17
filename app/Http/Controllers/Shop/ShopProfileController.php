<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ShopProfileController extends Controller
{
    private const PASSWORD_OTP_TTL_MINUTES = 10;
    private const PASSWORD_OTP_MAX_ATTEMPTS = 5;

    public function edit(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);
        $shop->loadMissing(['settings', 'owner']);
        $shopEmail = trim((string) ($shop->email ?: $shop->owner?->email));
        $otpPayload = Cache::get($this->passwordOtpCacheKey($shop->id, (int) $request->user()->id));
        $otpVerified = is_array($otpPayload) && ! empty($otpPayload['verified']);
        $timezones = PaymentSettingsController::supportedTimezones();

        return view('shop.profile', compact('shop', 'shopEmail', 'otpVerified', 'timezones'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'string', 'max:15'],
            'gst_number' => ['nullable', 'string', 'max:30'],
            'opening_hours_text' => ['nullable', 'string', 'max:255'],
            'schedule_enabled' => ['nullable', 'boolean'],
            'sunday_open' => ['nullable', 'boolean'],
            'open_time' => ['nullable', 'date_format:H:i'],
            'close_time' => ['nullable', 'date_format:H:i'],
            'closed_note' => ['nullable', 'string', 'max:300'],
            'auto_approve_jobs' => ['nullable', 'boolean'],
            'auto_print_enabled' => ['nullable', 'boolean'],
            'max_file_size_mb' => ['required', 'integer', 'min:1', 'max:100'],
            'minimum_order_amount' => ['required', 'numeric', 'min:0', 'max:10000'],
            'tax_percentage' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);

        $old = $shop->only(['name', 'mobile', 'address', 'city', 'state']);

        $existingSchedule = $shop->getScheduleSettings();
        $openTime = $validated['open_time'] ?? $existingSchedule['open_time'];
        $closeTime = $validated['close_time'] ?? $existingSchedule['close_time'];
        $closedNote = trim((string) ($validated['closed_note'] ?? '')) ?: $existingSchedule['closed_note'];
        $displayHours = $validated['opening_hours_text'] ?? (Shop::formatTime12h($openTime) . ' - ' . Shop::formatTime12h($closeTime));

        $shop->update([
            'name' => $validated['name'],
            'mobile' => $validated['mobile'],
            'address' => $validated['address'],
            'city' => $validated['city'],
            'district' => $validated['district'],
            'state' => $validated['state'],
            'pin_code' => $validated['pin_code'],
            'gst_number' => $validated['gst_number'] ?? null,
            'opening_hours' => [
                'display' => $displayHours,
                'schedule_enabled' => $request->boolean('schedule_enabled'),
                'sunday_open' => $request->boolean('sunday_open'),
                'open_time' => $openTime,
                'close_time' => $closeTime,
                'closed_note' => $closedNote,
            ],
        ]);

        $shop->settings()->updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'auto_approve_jobs' => $request->boolean('auto_approve_jobs'),
                'auto_print_enabled' => $request->boolean('auto_print_enabled'),
                'max_file_size_mb' => $validated['max_file_size_mb'],
                'minimum_order_amount' => $validated['minimum_order_amount'],
                'tax_percentage' => $validated['tax_percentage'],
            ]
        );

        AuditLog::record('shop.profile_updated', $request->user(), $shop, $old, $shop->only(['name', 'mobile', 'address', 'city', 'state']), $request);

        return back()->with('success', 'Shop profile and settings updated successfully.');
    }

    public function sendPasswordResetOtp(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);
        $shop->loadMissing('owner');

        $shopEmail = trim((string) ($shop->email ?: $shop->owner?->email));
        if ($shopEmail === '' || ! filter_var($shopEmail, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'message' => 'A valid shop email address is required before sending an OTP.',
            ], 422);
        }

        $isMailFake = Mail::getFacadeRoot() instanceof MailFake;
        if (! $isMailFake && ! SiteSettingsService::isMailConfigured()) {
            return response()->json([
                'message' => 'SMTP email is not configured on the platform. Please contact support.',
            ], 422);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $cacheKey = $this->passwordOtpCacheKey($shop->id, (int) $request->user()->id);

        Cache::put($cacheKey, [
            'hash' => Hash::make($otp),
            'attempts' => 0,
            'verified' => false,
            'email' => $shopEmail,
        ], now()->addMinutes(self::PASSWORD_OTP_TTL_MINUTES));

        SiteSettingsService::syncRuntimeMailConfig(true);

        $brand = SiteSettingsService::brandName();

        try {
            Mail::to($shopEmail)->send(new SystemNotificationMail(
                emailSubject: "{$brand} Password Reset Verification OTP",
                heading: 'Shop Password Reset Verification',
                introLine: "Use the one-time verification code below to reset the password for {$shop->name}.",
                details: [
                    'Shop Name' => $shop->name,
                    'Verification OTP' => $otp,
                    'Expires In' => self::PASSWORD_OTP_TTL_MINUTES . ' minutes',
                    'Requested By' => $request->user()?->name ?? $shopEmail,
                ],
                outroLine: 'If you did not request this password reset, please ignore this email and secure your account.',
                badgeText: 'SECURITY OTP',
            ));
        } catch (\Throwable $e) {
            Cache::forget($cacheKey);

            return response()->json([
                'message' => 'Failed to send OTP email: ' . $e->getMessage(),
            ], 500);
        }

        AuditLog::record(
            'shop.password_reset_otp_sent',
            $request->user(),
            $shop,
            null,
            ['email' => $shopEmail],
            $request
        );

        return response()->json([
            'message' => 'A 6-digit verification OTP has been sent to ' . $shopEmail . '.',
            'email' => $shopEmail,
        ]);
    }

    public function verifyPasswordResetOtp(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $cacheKey = $this->passwordOtpCacheKey($shop->id, (int) $request->user()->id);
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || empty($payload['hash'])) {
            return response()->json([
                'message' => 'OTP has expired or was not requested. Please send a new OTP.',
            ], 422);
        }

        $attempts = (int) ($payload['attempts'] ?? 0);
        if ($attempts >= self::PASSWORD_OTP_MAX_ATTEMPTS) {
            Cache::forget($cacheKey);

            return response()->json([
                'message' => 'Too many invalid OTP attempts. Please request a new OTP.',
            ], 422);
        }

        if (! Hash::check((string) $validated['otp'], (string) $payload['hash'])) {
            $payload['attempts'] = $attempts + 1;
            Cache::put($cacheKey, $payload, now()->addMinutes(self::PASSWORD_OTP_TTL_MINUTES));

            return response()->json([
                'message' => 'Invalid verification OTP. Please check your shop email and try again.',
            ], 422);
        }

        $payload['verified'] = true;
        Cache::put($cacheKey, $payload, now()->addMinutes(self::PASSWORD_OTP_TTL_MINUTES));

        return response()->json([
            'message' => 'OTP verified! Now enter your new password below.',
            'verified' => true,
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $validated = $request->validate([
            'otp' => ['nullable', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        $cacheKey = $this->passwordOtpCacheKey($shop->id, (int) $user->id);
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || empty($payload['hash'])) {
            return back()->withErrors(['otp' => 'OTP has expired or was not requested. Please send a new OTP.']);
        }

        if (empty($payload['verified'])) {
            $attempts = (int) ($payload['attempts'] ?? 0);
            if ($attempts >= self::PASSWORD_OTP_MAX_ATTEMPTS) {
                Cache::forget($cacheKey);

                return back()->withErrors(['otp' => 'Too many invalid OTP attempts. Please request a new OTP.']);
            }

            $otpInput = (string) ($validated['otp'] ?? '');
            if ($otpInput === '' || ! Hash::check($otpInput, (string) $payload['hash'])) {
                $payload['attempts'] = $attempts + 1;
                Cache::put($cacheKey, $payload, now()->addMinutes(self::PASSWORD_OTP_TTL_MINUTES));

                return back()->withErrors(['otp' => 'Please verify your email OTP first before setting a new password.']);
            }
        }

        $user->forceFill([
            'password' => Hash::make((string) $validated['password']),
        ])->save();

        Cache::forget($cacheKey);

        AuditLog::record(
            'shop.password_reset_verified',
            $user,
            $shop,
            null,
            ['user_id' => $user->id, 'email' => $payload['email'] ?? null],
            $request
        );

        return back()->with('success', 'Password updated successfully after email OTP verification.');
    }

    private function passwordOtpCacheKey(int $shopId, int $userId): string
    {
        return "shop_password_reset_otp:{$shopId}:{$userId}";
    }
}
