<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LicenseDevice;
use App\Services\LicenseService;
use App\Services\LicenseTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly LicenseTransferService $transferService
    ) {
    }

    public function activate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'device_uid' => ['required', 'string', 'max:128'],
            'device_name' => ['required', 'string', 'max:150'],
            'os_info' => ['nullable', 'string', 'max:150'],
        ]);

        $result = $this->licenseService->activateDevice(
            $validated['license_key'],
            $validated['device_uid'],
            $validated['device_name'],
            $validated['os_info'] ?? null,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'License activated successfully.',
            'data' => [
                'device_token' => $result['device_token'],
                'offline_grace_until' => $result['offline_grace_until'],
                'license' => [
                    'license_code' => $result['license']->license_code,
                    'status' => $result['license']->status,
                    'plan' => $result['license']->plan?->name,
                    'expires_at' => $result['license']->expires_at?->toIso8601String(),
                    'max_devices' => $result['license']->max_devices,
                    'max_printers' => $result['license']->max_printers,
                ],
                'shop' => [
                    'id' => $result['license']->shop?->id,
                    'name' => $result['license']->shop?->name,
                    'slug' => $result['license']->shop?->slug,
                ],
                'device' => [
                    'id' => $result['device']->id,
                    'device_uid' => $result['device']->device_uid,
                    'device_name' => $result['device']->device_name,
                ],
            ],
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');
        $result = $this->licenseService->verifyDevice($device, $request->ip());

        return response()->json([
            'success' => $result['valid'],
            'data' => $result,
        ], $result['valid'] ? 200 : 403);
    }

    public function deactivate(Request $request): JsonResponse
    {
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');
        $this->licenseService->deactivateDevice($device, $request->ip());

        return response()->json([
            'success' => true,
            'message' => 'Device deactivated from license.',
        ]);
    }

    public function transferActivate(Request $request): JsonResponse
    {
        $policy = $this->transferService->getPolicyConfig();
        if ($policy['require_https'] && !$request->secure()) {
            return response()->json([
                'success' => false,
                'message' => 'HTTPS is required for license transfer activation.',
            ], 403);
        }

        $validated = $request->validate([
            'transfer_token' => ['required', 'string', 'max:128'],
            'device_uid' => ['required', 'string', 'max:128'],
            'device_name' => ['required', 'string', 'max:150'],
            'device_public_key' => ['nullable', 'string', 'max:2048'],
            'os_info' => ['nullable', 'string', 'max:150'],
        ]);

        $result = $this->transferService->activateNewDeviceWithTransfer(
            $validated['transfer_token'],
            $validated['device_uid'],
            $validated['device_name'],
            $validated['device_public_key'] ?? null,
            $validated['os_info'] ?? null,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'New device activated via approved transfer.',
            'data' => [
                'device_token' => $result['device_token'],
                'certificate' => $result['certificate'],
                'offline_grace_until' => $result['offline_grace_until'],
                'license' => [
                    'license_code' => $result['license']->license_code,
                    'status' => $result['license']->status,
                    'plan' => $result['license']->plan?->name,
                    'expires_at' => $result['license']->expires_at?->toIso8601String(),
                    'max_devices' => $result['license']->max_devices,
                    'max_printers' => $result['license']->max_printers,
                ],
                'shop' => [
                    'id' => $result['license']->shop?->id,
                    'name' => $result['license']->shop?->name,
                    'slug' => $result['license']->shop?->slug,
                ],
                'device' => [
                    'id' => $result['device']->id,
                    'device_uid' => $result['device']->device_uid,
                    'device_name' => $result['device']->device_name,
                ],
                'transfer' => [
                    'uuid' => $result['transfer']->uuid,
                    'status' => $result['transfer']->status,
                ],
            ],
        ]);
    }
}
