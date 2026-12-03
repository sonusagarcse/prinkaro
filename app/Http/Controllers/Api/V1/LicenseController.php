<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LicenseDevice;
use App\Services\LicenseCryptoService;
use App\Services\LicenseService;
use App\Services\LicenseTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly LicenseTransferService $transferService,
        private readonly LicenseCryptoService $cryptoService
    ) {
    }

    public function publicKeys(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'active_signing_key_id' => $this->cryptoService->activeSigningKeyId(),
                'public_keys' => $this->cryptoService->publicVerificationKeys(),
            ],
        ]);
    }

    public function activate(Request $request): JsonResponse
    {
        if (config('license.require_https_api') && !$request->secure()) {
            return response()->json([
                'success' => false,
                'message' => 'HTTPS is required for license activation.',
            ], 403);
        }

        $validated = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'device_uid' => ['required', 'string', 'max:128'],
            'device_name' => ['required', 'string', 'max:150'],
            'os_info' => ['nullable', 'string', 'max:150'],
            'device_public_key' => ['nullable', 'string', 'max:4096'],
            'key_protection_mode' => ['nullable', 'string', 'in:tpm_cng,dpapi,software,legacy'],
            'hardware_fingerprint' => ['nullable', 'string', 'max:128'],
        ]);

        $result = $this->licenseService->activateDevice(
            $validated['license_key'],
            $validated['device_uid'],
            $validated['device_name'],
            $validated['os_info'] ?? null,
            $request->ip(),
            $validated['device_public_key'] ?? null,
            $validated['key_protection_mode'] ?? null,
            $validated['hardware_fingerprint'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'License activated successfully.',
            'data' => [
                'device_token' => $result['device_token'],
                'certificate' => $result['certificate'],
                'offline_lease' => $result['offline_lease'],
                'offline_grace_until' => $result['offline_grace_until'],
                'public_keys' => $result['public_keys'],
                'license' => [
                    'license_code' => $result['license']->license_code,
                    'status' => $result['license']->status,
                    'plan' => $result['license']->plan?->name,
                    'plan_version' => (int) ($result['license']->plan_version ?? 1),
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
                    'key_protection_mode' => $result['device']->key_protection_mode,
                    'public_key_fingerprint' => $result['device']->public_key_fingerprint,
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

        // Enforce PoP challenge-response if device has an asymmetric public key bound
        if (!empty($device->public_key) && str_contains((string) $device->public_key, 'BEGIN PUBLIC KEY')) {
            $challengeId = (string) ($request->header('X-Device-Challenge') ?: $request->input('challenge_id', ''));
            $signature = (string) ($request->header('X-Device-Signature') ?: $request->input('signature', ''));
            if ($challengeId === '' || $signature === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cryptographic challenge proof (X-Device-Challenge and X-Device-Signature) required to deactivate asymmetric device.',
                ], 401);
            }
        }

        $this->licenseService->deactivateDevice($device, $request->ip());

        return response()->json([
            'success' => true,
            'message' => 'Device deactivated from license.',
        ]);
    }

    public function transferActivate(Request $request): JsonResponse
    {
        $policy = $this->transferService->getPolicyConfig();
        if (($policy['require_https'] || config('license.require_https_api')) && !$request->secure()) {
            return response()->json([
                'success' => false,
                'message' => 'HTTPS is required for license transfer activation.',
            ], 403);
        }

        $validated = $request->validate([
            'transfer_token' => ['required', 'string', 'max:128'],
            'device_uid' => ['required', 'string', 'max:128'],
            'device_name' => ['required', 'string', 'max:150'],
            'device_public_key' => ['nullable', 'string', 'max:4096'],
            'key_protection_mode' => ['nullable', 'string', 'in:tpm_cng,dpapi,software,legacy'],
            'hardware_fingerprint' => ['nullable', 'string', 'max:128'],
            'os_info' => ['nullable', 'string', 'max:150'],
        ]);

        $result = $this->transferService->activateNewDeviceWithTransfer(
            $validated['transfer_token'],
            $validated['device_uid'],
            $validated['device_name'],
            $validated['device_public_key'] ?? null,
            $validated['os_info'] ?? null,
            $request->ip(),
            $validated['key_protection_mode'] ?? null,
            $validated['hardware_fingerprint'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'New device activated via approved transfer.',
            'data' => [
                'device_token' => $result['device_token'],
                'certificate' => $result['certificate'],
                'offline_lease' => $result['offline_lease'],
                'offline_grace_until' => $result['offline_grace_until'],
                'public_keys' => $result['public_keys'],
                'license' => [
                    'license_code' => $result['license']->license_code,
                    'status' => $result['license']->status,
                    'plan' => $result['license']->plan?->name,
                    'plan_version' => (int) ($result['license']->plan_version ?? 1),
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
                    'key_protection_mode' => $result['device']->key_protection_mode,
                    'public_key_fingerprint' => $result['device']->public_key_fingerprint,
                ],
                'transfer' => [
                    'uuid' => $result['transfer']->uuid,
                    'status' => $result['transfer']->status,
                ],
            ],
        ]);
    }
}
