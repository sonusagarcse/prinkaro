<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\LicenseDevice;
use App\Models\LicenseEvent;
use App\Models\LicensePlan;
use App\Models\LicenseRenewal;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LicenseService
{
    public function generatePlainKey(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $segments = [];
        for ($s = 0; $s < 4; $s++) {
            $seg = '';
            for ($i = 0; $i < 4; $i++) {
                $seg .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $segments[] = $seg;
        }

        return 'PKR-' . implode('-', $segments);
    }

    public function generateLicenseCode(): string
    {
        $year = date('Y');
        $prefix = "PK-{$year}-";
        $latest = License::where('license_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('license_code');

        $nextNumber = 1;
        if ($latest) {
            $parts = explode('-', $latest);
            $nextNumber = ((int) end($parts)) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{license: License, plain_key: string}
     */
    public function issueLicense(
        Shop $shop,
        LicensePlan $plan,
        string $billingCycle = 'monthly',
        ?int $customDays = null,
        ?User $actor = null
    ): array {
        $plainKey = $this->generatePlainKey();
        $days = $customDays ?? LicensePlan::daysForCycle($billingCycle);
        $now = now();
        $expiresAt = $now->copy()->addDays($days);

        $license = DB::transaction(function () use ($shop, $plan, $billingCycle, $plainKey, $now, $expiresAt, $actor) {
            $subscription = Subscription::create([
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $billingCycle,
                'amount' => $plan->priceForCycle($billingCycle),
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $now,
                'ends_at' => $expiresAt,
                'auto_renew' => false,
            ]);

            $license = License::create([
                'license_code' => $this->generateLicenseCode(),
                'license_key_hash' => hash('sha256', strtoupper($plainKey)),
                'license_key_encrypted' => Crypt::encryptString(strtoupper($plainKey)),
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'subscription_id' => $subscription->id,
                'type' => $billingCycle,
                'status' => License::STATUS_PENDING_ACTIVATION,
                'max_devices' => $plan->max_devices,
                'max_printers' => $plan->max_printers,
                'max_storage_mb' => $plan->max_storage_mb,
                'max_monthly_orders' => $plan->max_monthly_orders,
                'offline_grace_hours' => 48,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            LicenseEvent::create([
                'license_id' => $license->id,
                'event_type' => 'license.issued',
                'actor_id' => $actor?->id,
                'metadata' => ['plan' => $plan->slug, 'cycle' => $billingCycle],
                'created_at' => $now,
            ]);

            AuditLog::record('license.issued', $actor, $license, null, [
                'license_code' => $license->license_code,
                'shop_id' => $shop->id,
                'plan' => $plan->slug,
            ]);

            return $license;
        });

        return [
            'license' => $license,
            'plain_key' => $plainKey,
        ];
    }

    /**
     * @return array{license: License, device: LicenseDevice, device_token: string, offline_grace_until: string}
     */
    public function activateDevice(
        string $plainKey,
        string $deviceUid,
        string $deviceName,
        ?string $osInfo = null,
        ?string $ipAddress = null
    ): array {
        $keyHash = hash('sha256', strtoupper(trim($plainKey)));
        $license = License::with('shop', 'plan')->where('license_key_hash', $keyHash)->first();

        if (!$license) {
            throw ValidationException::withMessages(['license_key' => 'Invalid license key.']);
        }

        if ($license->shop?->status === Shop::STATUS_SUSPENDED) {
            throw ValidationException::withMessages(['license_key' => 'Shop account is suspended.']);
        }

        if (in_array($license->status, [License::STATUS_SUSPENDED, License::STATUS_REVOKED], true)) {
            throw ValidationException::withMessages(['license_key' => "License is {$license->status}."]);
        }

        if ($license->status === License::STATUS_TRANSFER_PENDING_ACTIVATION) {
            throw ValidationException::withMessages([
                'license_key' => 'License is pending device transfer. Activate the new device using your Transfer Authorization Token.',
            ]);
        }

        if ($license->isExpired()) {
            $license->update(['status' => License::STATUS_EXPIRED]);
            throw ValidationException::withMessages(['license_key' => 'License has expired.']);
        }

        $plainDeviceToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainDeviceToken);

        $device = DB::transaction(function () use ($license, $deviceUid, $deviceName, $osInfo, $tokenHash, $ipAddress) {
            $existing = LicenseDevice::where('license_id', $license->id)
                ->where('device_uid', $deviceUid)
                ->first();

            if ($existing && $existing->status === LicenseDevice::STATUS_REVOKED) {
                throw ValidationException::withMessages([
                    'device_uid' => 'This device has been permanently revoked and cannot re-activate this license.',
                ]);
            }

            if (!$existing) {
                $activeCount = $license->activeDevices()->count();
                if ($activeCount >= $license->max_devices) {
                    throw ValidationException::withMessages([
                        'device_uid' => "Device limit reached ({$license->max_devices} max). Deactivate an existing device first.",
                    ]);
                }
            }

            $device = LicenseDevice::updateOrCreate(
                ['license_id' => $license->id, 'device_uid' => $deviceUid],
                [
                    'shop_id' => $license->shop_id,
                    'device_name' => $deviceName,
                    'os_info' => $osInfo,
                    'token_hash' => $tokenHash,
                    'status' => LicenseDevice::STATUS_ACTIVE,
                    'activated_at' => now(),
                    'last_seen_at' => now(),
                ]
            );

            if ($license->status === License::STATUS_PENDING_ACTIVATION) {
                $license->update(['status' => License::STATUS_ACTIVE]);
            }

            LicenseActivation::create([
                'license_id' => $license->id,
                'device_id' => $device->id,
                'ip_address' => $ipAddress,
                'action' => 'activated',
                'details' => ['device_name' => $deviceName, 'os_info' => $osInfo],
                'created_at' => now(),
            ]);

            return $device;
        });

        return [
            'license' => $license->fresh(['shop', 'plan']),
            'device' => $device,
            'device_token' => $plainDeviceToken,
            'offline_grace_until' => now()->addHours($license->offline_grace_hours)->toIso8601String(),
        ];
    }

    public function verifyDevice(LicenseDevice $device, ?string $ipAddress = null): array
    {
        $license = $device->license()->with('shop', 'plan')->firstOrFail();

        if ($device->status !== LicenseDevice::STATUS_ACTIVE) {
            return ['valid' => false, 'reason' => "Device is {$device->status}."];
        }

        if ($license->isExpired()) {
            if ($license->status !== License::STATUS_EXPIRED) {
                $license->update(['status' => License::STATUS_EXPIRED]);
            }
            return ['valid' => false, 'reason' => 'License has expired.'];
        }

        if ($license->status !== License::STATUS_ACTIVE) {
            return ['valid' => false, 'reason' => "License is {$license->status}."];
        }

        if ($license->shop?->status === Shop::STATUS_SUSPENDED) {
            return ['valid' => false, 'reason' => 'Shop is suspended.'];
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        LicenseActivation::create([
            'license_id' => $license->id,
            'device_id' => $device->id,
            'ip_address' => $ipAddress,
            'action' => 'verified',
            'created_at' => now(),
        ]);

        return [
            'valid' => true,
            'license_code' => $license->license_code,
            'status' => $license->status,
            'expires_at' => $license->expires_at?->toIso8601String(),
            'offline_grace_until' => now()->addHours($license->offline_grace_hours)->toIso8601String(),
            'limits' => [
                'max_devices' => $license->max_devices,
                'max_printers' => $license->max_printers,
                'max_storage_mb' => $license->max_storage_mb,
                'max_monthly_orders' => $license->max_monthly_orders,
            ],
        ];
    }

    public function refreshDeviceToken(LicenseDevice $device): string
    {
        $plainDeviceToken = bin2hex(random_bytes(32));
        $device->forceFill([
            'token_hash' => hash('sha256', $plainDeviceToken),
            'last_seen_at' => now(),
        ])->save();

        LicenseEvent::create([
            'license_id' => $device->license_id,
            'event_type' => 'device.token_rotated',
            'metadata' => ['device_id' => $device->id, 'device_uid' => $device->device_uid],
            'created_at' => now(),
        ]);

        return $plainDeviceToken;
    }

    public function deactivateDevice(LicenseDevice $device, ?string $ipAddress = null): void
    {
        $device->update(['status' => LicenseDevice::STATUS_DEACTIVATED]);

        LicenseActivation::create([
            'license_id' => $device->license_id,
            'device_id' => $device->id,
            'ip_address' => $ipAddress,
            'action' => 'deactivated',
            'created_at' => now(),
        ]);
    }

    public function revokeDevice(LicenseDevice $device, ?User $actor = null): void
    {
        $device->update(['status' => LicenseDevice::STATUS_REVOKED]);

        LicenseEvent::create([
            'license_id' => $device->license_id,
            'event_type' => 'device.revoked',
            'actor_id' => $actor?->id,
            'metadata' => ['device_id' => $device->id, 'device_uid' => $device->device_uid],
            'created_at' => now(),
        ]);
    }

    public function renewLicense(
        License $license,
        LicensePlan $plan,
        string $billingCycle = 'monthly',
        ?int $customDays = null,
        ?User $actor = null
    ): License {
        $days = $customDays ?? LicensePlan::daysForCycle($billingCycle);
        $previousExpiry = $license->expires_at;
        $baseDate = ($previousExpiry && $previousExpiry->isFuture()) ? $previousExpiry->copy() : now();
        $newExpiry = $baseDate->addDays($days);
        $amount = $plan->priceForCycle($billingCycle);

        return DB::transaction(function () use ($license, $plan, $billingCycle, $previousExpiry, $newExpiry, $amount, $actor) {
            $license->update([
                'plan_id' => $plan->id,
                'type' => $billingCycle,
                'status' => License::STATUS_ACTIVE,
                'max_devices' => $plan->max_devices,
                'max_printers' => $plan->max_printers,
                'max_storage_mb' => $plan->max_storage_mb,
                'max_monthly_orders' => $plan->max_monthly_orders,
                'expires_at' => $newExpiry,
            ]);

            LicenseRenewal::create([
                'license_id' => $license->id,
                'plan_id' => $plan->id,
                'previous_expires_at' => $previousExpiry,
                'new_expires_at' => $newExpiry,
                'amount' => $amount,
                'renewed_by' => $actor?->id,
                'created_at' => now(),
            ]);

            LicenseEvent::create([
                'license_id' => $license->id,
                'event_type' => 'license.renewed',
                'actor_id' => $actor?->id,
                'metadata' => ['plan' => $plan->slug, 'cycle' => $billingCycle, 'new_expires_at' => $newExpiry->toIso8601String()],
                'created_at' => now(),
            ]);

            AuditLog::record('license.renewed', $actor, $license, null, [
                'new_expires_at' => $newExpiry->toIso8601String(),
            ]);

            return $license->fresh();
        });
    }

    public function setLicenseStatus(License $license, string $status, ?User $actor = null, ?string $reason = null): void
    {
        $oldStatus = $license->status;
        $license->update(['status' => $status]);

        LicenseEvent::create([
            'license_id' => $license->id,
            'event_type' => 'license.status_changed',
            'actor_id' => $actor?->id,
            'metadata' => ['from' => $oldStatus, 'to' => $status, 'reason' => $reason],
            'created_at' => now(),
        ]);

        AuditLog::record('license.status_changed', $actor, $license, ['status' => $oldStatus], ['status' => $status]);
    }
}
