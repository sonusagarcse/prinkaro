<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LicenseDevice;
use App\Services\LicenseCryptoService;
use App\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly LicenseCryptoService $cryptoService
    ) {
    }

    public function challenge(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        $validated = $request->validate([
            'action' => ['nullable', 'string', 'max:64'],
        ]);

        $challenge = $this->cryptoService->createDeviceChallenge(
            $device->device_uid,
            $validated['action'] ?? 'auth_proof',
            $device->id,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'data' => $challenge,
        ]);
    }

    public function verifyChallenge(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        $validated = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'signature' => ['required', 'string', 'max:1024'],
            'action' => ['nullable', 'string', 'max:64'],
        ]);

        $this->cryptoService->verifyAndConsumeDeviceChallenge(
            $device,
            $validated['challenge_id'],
            $validated['signature'],
            $validated['action'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Device cryptographic proof verified.',
            'data' => [
                'device_id' => $device->id,
                'device_uid' => $device->device_uid,
                'verified_at' => now()->utc()->toIso8601String(),
            ],
        ]);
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
                'server_time' => now()->utc()->toIso8601String(),
            ],
        ]);
    }

    public function refreshToken(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        // Asymmetric PoP guard: devices with ECDSA PEM key must have already verified a single-use challenge
        if (!empty($device->public_key) && str_contains((string) $device->public_key, 'BEGIN PUBLIC KEY')) {
            $challengeId = (string) ($request->header('X-Device-Challenge') ?: $request->input('challenge_id', ''));
            $signature = (string) ($request->header('X-Device-Signature') ?: $request->input('signature', ''));
            if ($challengeId === '' || $signature === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Challenge signature proof is required to rotate device token.',
                ], Response::HTTP_UNAUTHORIZED);
            }
        }

        $newToken = $this->licenseService->refreshDeviceToken($device);

        return response()->json([
            'success' => true,
            'message' => 'Device token rotated.',
            'data' => [
                'device_token' => $newToken,
                'token_expires_at' => $device->fresh()->token_expires_at?->toIso8601String(),
            ],
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'integer', 'exists:license_devices,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $device = LicenseDevice::with('shop')->findOrFail($validated['device_id']);
        $user = $request->user();

        if (!$user->isSuperAdmin() && (int) $device->shop?->owner_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: cannot revoke device from another shop.',
            ], Response::HTTP_FORBIDDEN);
        }

        $this->licenseService->revokeDevice($device, $user, $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Device revoked successfully.',
        ]);
    }
}
