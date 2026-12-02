<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LicenseDevice;
use App\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
    public function __construct(private readonly LicenseService $licenseService)
    {
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');
        $device->forceFill(['last_seen_at' => now()])->save();

        return response()->json([
            'success' => true,
            'data' => [
                'device_id' => $device->id,
                'status' => $device->status,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function refreshToken(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');
        $newToken = $this->licenseService->refreshDeviceToken($device);

        return response()->json([
            'success' => true,
            'message' => 'Device token rotated.',
            'data' => [
                'device_token' => $newToken,
            ],
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'integer', 'exists:license_devices,id'],
        ]);

        $device = LicenseDevice::with('shop')->findOrFail($validated['device_id']);
        $user = $request->user();

        if (!$user->isSuperAdmin() && (int) $device->shop?->owner_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: cannot revoke device from another shop.',
            ], Response::HTTP_FORBIDDEN);
        }

        $this->licenseService->revokeDevice($device, $user);

        return response()->json([
            'success' => true,
            'message' => 'Device revoked successfully.',
        ]);
    }
}
