<?php

namespace App\Http\Middleware;

use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $deviceUid = $request->header('X-Device-UID');
        $plainToken = $request->header('X-Device-Token') ?: $request->bearerToken();

        if (!$deviceUid || !$plainToken) {
            return response()->json([
                'success' => false,
                'message' => 'Missing device credentials (X-Device-UID and X-Device-Token).',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $tokenHash = hash('sha256', $plainToken);

        $device = LicenseDevice::with(['license.shop', 'license.plan'])
            ->where('device_uid', $deviceUid)
            ->where('token_hash', $tokenHash)
            ->first();

        if (!$device) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid device credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($device->status !== LicenseDevice::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => "Device is {$device->status}.",
            ], Response::HTTP_FORBIDDEN);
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

        if ($license->shop?->status === Shop::STATUS_SUSPENDED) {
            return response()->json([
                'success' => false,
                'message' => 'Shop is suspended.',
            ], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set('current_device', $device);
        $request->attributes->set('current_license', $license);
        $request->attributes->set('current_shop', $license->shop);

        return $next($request);
    }
}
