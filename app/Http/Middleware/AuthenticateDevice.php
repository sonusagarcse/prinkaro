<?php

namespace App\Http\Middleware;

use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Shop;
use App\Models\Subscription;
use App\Services\LicenseCryptoService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('license.require_https_api') && !$request->secure()) {
            return response()->json([
                'success' => false,
                'message' => 'HTTPS is required for device API requests.',
            ], Response::HTTP_FORBIDDEN);
        }

        $deviceUid = trim((string) $request->header('X-Device-UID', ''));
        $plainToken = trim((string) ($request->header('X-Device-Token') ?: $request->bearerToken() ?: ''));

        if ($deviceUid === '' || $plainToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing device credentials (X-Device-UID and X-Device-Token).',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $rateKey = 'device-auth-fail:' . $request->ip() . ':' . sha1($deviceUid);
        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many failed device authentication attempts. Please retry shortly.',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $crypto = app(LicenseCryptoService::class);
        $pepperedHash = $crypto->hashSecretWithPepper($plainToken);
        $legacyHash = hash('sha256', $plainToken);

        $device = LicenseDevice::with(['license.shop', 'license.plan', 'license.subscription'])
            ->where('device_uid', $deviceUid)
            ->whereIn('token_hash', [$pepperedHash, $legacyHash])
            ->first();

        if (!$device) {
            RateLimiter::hit($rateKey, 300);

            return response()->json([
                'success' => false,
                'message' => 'Invalid device credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        RateLimiter::clear($rateKey);

        if ($device->status !== LicenseDevice::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => "Device is {$device->status}.",
            ], Response::HTTP_FORBIDDEN);
        }

        if ($device->token_expires_at && $device->token_expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'Device bearer token has expired. Refresh or re-activate device.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $license = $device->license;
        if (!$license || $license->status !== License::STATUS_ACTIVE || $license->isExpired()) {
            if ($license && $license->isExpired() && $license->status !== License::STATUS_EXPIRED) {
                $license->update(['status' => License::STATUS_EXPIRED]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Shop license is inactive or expired.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($license->subscription && $license->subscription->status !== Subscription::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Shop subscription is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($license->shop?->status === Shop::STATUS_SUSPENDED) {
            return response()->json([
                'success' => false,
                'message' => 'Shop is suspended.',
            ], Response::HTTP_FORBIDDEN);
        }

        // Proof-of-Possession challenge signature verification via headers
        $challengeId = trim((string) $request->header('X-Device-Challenge', ''));
        $signatureB64 = trim((string) $request->header('X-Device-Signature', ''));

        if ($challengeId !== '' || $signatureB64 !== '') {
            if ($challengeId === '' || $signatureB64 === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Both X-Device-Challenge and X-Device-Signature must be provided together.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            try {
                $crypto->verifyAndConsumeDeviceChallenge($device, $challengeId, $signatureB64);
                $request->attributes->set('device_pop_verified', true);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first() ?: 'Invalid device challenge proof.',
                ], Response::HTTP_UNAUTHORIZED);
            }
        }

        $request->attributes->set('current_device', $device);
        $request->attributes->set('current_license', $license);
        $request->attributes->set('current_shop', $license->shop);

        return $next($request);
    }
}
