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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LicenseService
{
    public function __construct(private readonly ?LicenseCryptoService $crypto = null)
    {
    }

    private function crypto(): LicenseCryptoService
    {
        return $this->crypto ?? app(LicenseCryptoService::class);
    }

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
            ->lockForUpdate()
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
        ?User $actor = null,
        ?Subscription $existingSubscription = null
    ): array {
        $plainKey = $this->generatePlainKey();
        $now = now();
        $isLifetime = $billingCycle === 'lifetime' && $customDays === null;
        $days = $customDays ?? LicensePlan::daysForCycle($billingCycle);
        $expiresAt = $isLifetime ? null : $now->copy()->addDays($days);
        $crypto = $this->crypto();
        $normalizedKey = strtoupper($plainKey);

        $entitlementsSnapshot = [
            'plan_slug' => $plan->slug,
            'plan_version' => (int) ($plan->version ?? 1),
            'max_devices' => (int) $plan->max_devices,
            'max_printers' => (int) $plan->max_printers,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'max_monthly_orders' => (int) $plan->max_monthly_orders,
            'features' => $plan->features ?? [],
            'entitlements' => $plan->effectiveEntitlements(),
        ];

        $license = DB::transaction(function () use ($shop, $plan, $billingCycle, $normalizedKey, $now, $expiresAt, $actor, $crypto, $entitlementsSnapshot, $existingSubscription) {
            $subscription = $existingSubscription ?? Subscription::create([
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'plan_version' => (int) ($plan->version ?? 1),
                'entitlements_snapshot' => $entitlementsSnapshot,
                'billing_cycle' => $billingCycle,
                'amount' => $plan->priceForCycle($billingCycle),
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $now,
                'ends_at' => $expiresAt,
                'auto_renew' => false,
            ]);

            $license = License::create([
                'license_code' => $this->generateLicenseCode(),
                'license_key_hash' => $crypto->hashSecretWithPepper($normalizedKey),
                'license_key_encrypted' => $crypto->encryptActivationKey($normalizedKey),
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'plan_version' => (int) ($plan->version ?? 1),
                'subscription_id' => $subscription->id,
                'type' => $billingCycle,
                'status' => License::STATUS_PENDING_ACTIVATION,
                'max_devices' => $plan->max_devices,
                'max_printers' => $plan->max_printers,
                'max_storage_mb' => $plan->max_storage_mb,
                'max_monthly_orders' => $plan->max_monthly_orders,
                'features_snapshot' => $plan->features ?? [],
                'entitlements_snapshot' => $plan->effectiveEntitlements(),
                'offline_grace_hours' => (int) config('license.default_offline_grace_hours', 48),
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            LicenseEvent::create([
                'license_id' => $license->id,
                'event_type' => 'license.issued',
                'actor_id' => $actor?->id,
                'metadata' => [
                    'plan' => $plan->slug,
                    'plan_version' => (int) ($plan->version ?? 1),
                    'cycle' => $billingCycle,
                ],
                'created_at' => $now,
            ]);

            AuditLog::record('license.issued', $actor, $license, null, [
                'license_code' => $license->license_code,
                'shop_id' => $shop->id,
                'plan' => $plan->slug,
                'plan_version' => (int) ($plan->version ?? 1),
            ]);

            return $license;
        });

        $this->syncBranchLicensesForMainShop($shop, $license);

        return [
            'license' => $license,
            'plain_key' => $plainKey,
        ];
    }

    /**
     * Concurrency-safe device activation using SELECT ... FOR UPDATE on License & LicenseDevice.
     *
     * @return array{license: License, device: LicenseDevice, device_token: string, certificate: array<string, mixed>, offline_lease: array<string, mixed>, offline_grace_until: string, public_keys: array<string, string>}
     */
    public function activateDevice(
        string $plainKey,
        string $deviceUid,
        string $deviceName,
        ?string $osInfo = null,
        ?string $ipAddress = null,
        ?string $publicKey = null,
        ?string $keyProtectionMode = null,
        ?string $hardwareFingerprint = null
    ): array {
        $crypto = $this->crypto();
        $normalizedKey = strtoupper(trim($plainKey));
        $pepperedHash = $crypto->hashSecretWithPepper($normalizedKey);
        $legacyHash = hash('sha256', $normalizedKey);

        $keyInspection = $crypto->inspectDevicePublicKey($publicKey);
        $plainDeviceToken = bin2hex(random_bytes(32));
        $tokenHash = $crypto->hashSecretWithPepper($plainDeviceToken);
        $tokenExpiresAt = now()->addDays((int) config('license.token_ttl_days', 90));

        return DB::transaction(function () use (
            $pepperedHash,
            $legacyHash,
            $deviceUid,
            $deviceName,
            $osInfo,
            $ipAddress,
            $keyInspection,
            $keyProtectionMode,
            $hardwareFingerprint,
            $plainDeviceToken,
            $tokenHash,
            $tokenExpiresAt,
            $crypto
        ) {
            /** @var License|null $license */
            $license = License::with('shop', 'plan', 'subscription')
                ->whereIn('license_key_hash', [$pepperedHash, $legacyHash])
                ->lockForUpdate()
                ->first();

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

            if ($license->isExpired() || $license->status === License::STATUS_EXPIRED) {
                if ($license->status !== License::STATUS_EXPIRED) {
                    $license->update(['status' => License::STATUS_EXPIRED]);
                }
                throw ValidationException::withMessages(['license_key' => 'License has expired.']);
            }

            if ($license->subscription && $license->subscription->status !== Subscription::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['license_key' => 'Associated subscription is not active.']);
            }

            if ($license->subscription && $license->subscription->ends_at && $license->subscription->ends_at->isPast()) {
                throw ValidationException::withMessages(['license_key' => 'Associated subscription has expired.']);
            }

            $existing = LicenseDevice::where('license_id', $license->id)
                ->where('device_uid', $deviceUid)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status === LicenseDevice::STATUS_REVOKED) {
                throw ValidationException::withMessages([
                    'device_uid' => 'This device has been permanently revoked and cannot re-activate this license.',
                ]);
            }

            // Active count strictly inside locked transaction across the shared license pool (Main + branches)
            $pooledShopIds = app(PlanQuotaService::class)->pooledShopIdsForShop($license->shop, $license);
            $pooledLicenseIds = License::whereIn('shop_id', $pooledShopIds)->pluck('id')->all();
            if (!in_array($license->id, $pooledLicenseIds, true)) {
                $pooledLicenseIds[] = $license->id;
            }
            $activeCount = LicenseDevice::whereIn('license_id', $pooledLicenseIds)
                ->where('status', LicenseDevice::STATUS_ACTIVE)
                ->lockForUpdate()
                ->count();

            $isAlreadyActiveSameDevice = $existing && $existing->status === LicenseDevice::STATUS_ACTIVE;
            if (!$isAlreadyActiveSameDevice && $activeCount >= (int) $license->max_devices) {
                $scopeLabel = count($pooledShopIds) > 1 ? ' across your Main Shop and branches' : '';
                throw ValidationException::withMessages([
                    'device_uid' => "Device limit reached ({$license->max_devices} max{$scopeLabel}). Deactivate an existing device first.",
                ]);
            }

            // Protect against silent public-key swap or downgrade on an active device
            if ($isAlreadyActiveSameDevice
                && !empty($existing->public_key)
                && str_contains((string) $existing->public_key, 'BEGIN PUBLIC KEY')
                && !$keyInspection['is_asymmetric']
            ) {
                throw ValidationException::withMessages([
                    'device_public_key' => 'Asymmetric public key cannot be downgraded on an active device.',
                ]);
            }

            if ($isAlreadyActiveSameDevice
                && !empty($existing->public_key_fingerprint)
                && !empty($keyInspection['fingerprint'])
                && $keyInspection['is_asymmetric']
                && !hash_equals($existing->public_key_fingerprint, $keyInspection['fingerprint'])
            ) {
                throw ValidationException::withMessages([
                    'device_public_key' => 'Public key mismatch for already bound device UID. Request a license transfer to replace keys.',
                ]);
            }

            $device = LicenseDevice::updateOrCreate(
                ['license_id' => $license->id, 'device_uid' => $deviceUid],
                [
                    'shop_id' => $license->shop_id,
                    'device_name' => $deviceName,
                    'os_info' => $osInfo,
                    'hardware_fingerprint' => $hardwareFingerprint,
                    'public_key' => $keyInspection['pem'] ?? $existing?->public_key,
                    'public_key_fingerprint' => $keyInspection['fingerprint'] ?? $existing?->public_key_fingerprint,
                    'key_protection_mode' => $keyProtectionMode ?: ($keyInspection['is_asymmetric'] ? 'dpapi' : ($existing?->key_protection_mode ?: 'legacy')),
                    'token_hash' => $tokenHash,
                    'token_expires_at' => $tokenExpiresAt,
                    'token_rotated_at' => now(),
                    'status' => LicenseDevice::STATUS_ACTIVE,
                    'activated_at' => now(),
                    'last_seen_at' => now(),
                ]
            );

            if ($license->status === License::STATUS_PENDING_ACTIVATION) {
                $license->update(['status' => License::STATUS_ACTIVE]);
            }

            $cert = $crypto->issueSignedCertificate($license, $device);
            $lease = $crypto->issueOfflineLease($license, $device);

            LicenseActivation::create([
                'license_id' => $license->id,
                'device_id' => $device->id,
                'ip_address' => $ipAddress,
                'action' => 'activated',
                'details' => [
                    'device_name' => $deviceName,
                    'os_info' => $osInfo,
                    'certificate_id' => $cert['certificate_id'],
                    'key_protection_mode' => $device->key_protection_mode,
                ],
                'created_at' => now(),
            ]);

            LicenseEvent::create([
                'license_id' => $license->id,
                'event_type' => 'device.activated',
                'metadata' => [
                    'device_id' => $device->id,
                    'device_uid' => $device->device_uid,
                    'certificate_id' => $cert['certificate_id'],
                ],
                'created_at' => now(),
            ]);

            return [
                'license' => $license->fresh(['shop', 'plan']),
                'device' => $device->fresh(),
                'device_token' => $plainDeviceToken,
                'certificate' => $cert['certificate'],
                'offline_lease' => $lease,
                'offline_grace_until' => $lease['expires_at'],
                'public_keys' => $crypto->publicVerificationKeys(),
            ];
        });
    }

    public function verifyDevice(LicenseDevice $device, ?string $ipAddress = null): array
    {
        $license = $device->license()->with('shop', 'plan', 'subscription')->firstOrFail();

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

        if ($license->subscription && $license->subscription->status !== Subscription::STATUS_ACTIVE) {
            return ['valid' => false, 'reason' => 'Subscription is inactive.'];
        }

        if ($license->shop?->status === Shop::STATUS_SUSPENDED) {
            return ['valid' => false, 'reason' => 'Shop is suspended.'];
        }

        $crypto = $this->crypto();
        $device->forceFill(['last_seen_at' => now()])->save();

        // Re-issue fresh signed offline lease & ensure certificate matches current license state/expiry
        $certPayload = $device->certificate_payload;
        if (empty($certPayload) || ($device->certificate_expires_at && $device->certificate_expires_at->isPast())) {
            $cert = $crypto->issueSignedCertificate($license, $device);
            $certPayload = $cert['certificate'];
        }
        $lease = $crypto->issueOfflineLease($license, $device);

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
            'server_time' => now()->utc()->toIso8601String(),
            'token_expires_at' => $device->token_expires_at?->toIso8601String(),
            'expires_at' => $license->expires_at?->toIso8601String(),
            'offline_grace_until' => $lease['expires_at'],
            'offline_lease' => $lease,
            'certificate' => $certPayload,
            'public_keys' => $crypto->publicVerificationKeys(),
            'limits' => [
                'max_devices' => $license->max_devices,
                'max_printers' => $license->max_printers,
                'max_storage_mb' => $license->max_storage_mb,
                'max_monthly_orders' => $license->max_monthly_orders,
                'plan_version' => (int) ($license->plan_version ?? 1),
            ],
        ];
    }

    public function refreshDeviceToken(LicenseDevice $device): string
    {
        $crypto = $this->crypto();
        $plainDeviceToken = bin2hex(random_bytes(32));
        $device->forceFill([
            'token_hash' => $crypto->hashSecretWithPepper($plainDeviceToken),
            'token_expires_at' => now()->addDays((int) config('license.token_ttl_days', 90)),
            'token_rotated_at' => now(),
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
        $device->update([
            'status' => LicenseDevice::STATUS_DEACTIVATED,
            'token_expires_at' => now(),
            'certificate_signature' => null,
            'certificate_payload' => null,
        ]);

        // Immediately mark the linked print agent offline so checkout & analytics reflect reality
        \App\Models\PrintAgent::where('license_device_id', $device->id)
            ->update(['status' => \App\Models\PrintAgent::STATUS_OFFLINE]);

        LicenseActivation::create([
            'license_id' => $device->license_id,
            'device_id' => $device->id,
            'ip_address' => $ipAddress,
            'action' => 'deactivated',
            'created_at' => now(),
        ]);

        LicenseEvent::create([
            'license_id' => $device->license_id,
            'event_type' => 'device.deactivated',
            'metadata' => ['device_id' => $device->id, 'device_uid' => $device->device_uid],
            'created_at' => now(),
        ]);
    }

    public function revokeDevice(LicenseDevice $device, ?User $actor = null, ?string $reason = null): void
    {
        $device->update([
            'status' => LicenseDevice::STATUS_REVOKED,
            'token_expires_at' => now(),
            'certificate_signature' => null,
            'certificate_payload' => null,
            'revoked_at' => now(),
            'revocation_reason' => $reason ?: 'Revoked by administrator or shop owner',
        ]);

        LicenseEvent::create([
            'license_id' => $device->license_id,
            'event_type' => 'device.revoked',
            'actor_id' => $actor?->id,
            'metadata' => ['device_id' => $device->id, 'device_uid' => $device->device_uid, 'reason' => $reason],
            'created_at' => now(),
        ]);

        AuditLog::record('device.revoked', $actor, $device, null, [
            'device_uid' => $device->device_uid,
            'shop_id' => $device->shop_id,
            'reason' => $reason,
        ]);
    }

    public function renewLicense(
        License $license,
        LicensePlan $plan,
        string $billingCycle = 'monthly',
        ?int $customDays = null,
        ?User $actor = null,
        ?int $newSubscriptionId = null
    ): License {
        $isLifetime = $billingCycle === 'lifetime' && $customDays === null;
        $days = $customDays ?? LicensePlan::daysForCycle($billingCycle);
        $previousExpiry = $license->expires_at;
        if ($isLifetime) {
            $newExpiry = null;
        } else {
            $baseDate = ($previousExpiry && $previousExpiry->isFuture()) ? $previousExpiry->copy() : now();
            $newExpiry = $baseDate->addDays($days);
        }
        $amount = $plan->priceForCycle($billingCycle);

        return DB::transaction(function () use ($license, $plan, $billingCycle, $previousExpiry, $newExpiry, $amount, $actor, $newSubscriptionId) {
            /** @var License $lockedLicense */
            $lockedLicense = License::lockForUpdate()->findOrFail($license->id);

            $lockedLicense->update([
                'plan_id' => $plan->id,
                'plan_version' => (int) ($plan->version ?? 1),
                'subscription_id' => $newSubscriptionId ?? $lockedLicense->subscription_id,
                'type' => $billingCycle,
                'status' => License::STATUS_ACTIVE,
                'max_devices' => $plan->max_devices,
                'max_printers' => $plan->max_printers,
                'max_storage_mb' => $plan->max_storage_mb,
                'max_monthly_orders' => $plan->max_monthly_orders,
                'features_snapshot' => $plan->features ?? [],
                'entitlements_snapshot' => $plan->effectiveEntitlements(),
                'expires_at' => $newExpiry,
            ]);

            $subIdToSync = $newSubscriptionId ?? $lockedLicense->subscription_id;
            if ($subIdToSync) {
                Subscription::where('id', $subIdToSync)->update([
                    'plan_id' => $plan->id,
                    'plan_version' => (int) ($plan->version ?? 1),
                    'billing_cycle' => $billingCycle,
                    'status' => Subscription::STATUS_ACTIVE,
                    'ends_at' => $newExpiry,
                ]);
            }

            LicenseRenewal::create([
                'license_id' => $lockedLicense->id,
                'plan_id' => $plan->id,
                'previous_expires_at' => $previousExpiry,
                'new_expires_at' => $newExpiry,
                'amount' => $amount,
                'renewed_by' => $actor?->id,
                'created_at' => now(),
            ]);

            LicenseEvent::create([
                'license_id' => $lockedLicense->id,
                'event_type' => 'license.renewed',
                'actor_id' => $actor?->id,
                'metadata' => [
                    'plan' => $plan->slug,
                    'plan_version' => (int) ($plan->version ?? 1),
                    'cycle' => $billingCycle,
                    'new_expires_at' => $newExpiry?->toIso8601String(),
                ],
                'created_at' => now(),
            ]);

            AuditLog::record('license.renewed', $actor, $lockedLicense, null, [
                'new_expires_at' => $newExpiry?->toIso8601String(),
                'plan_version' => (int) ($plan->version ?? 1),
            ]);

            if ($lockedLicense->shop) {
                $this->syncBranchLicensesForMainShop($lockedLicense->shop, $lockedLicense->fresh());
            }

            return $lockedLicense->fresh();
        });
    }

    /**
     * Ensure a secondary branch shop has its own unique License & Activation Key tied to the Main Shop's lifecycle.
     * - If the branch ALREADY has its own key generated, NEVER creates a duplicate key (updates lifecycle in place!).
     * - If the branch has no key yet and Main Shop has a license, issues a fresh unique PKR-... key bound strictly to branch->id.
     */
    public function ensureBranchLicense(Shop $branch, ?User $actor = null): ?License
    {
        $quota = app(PlanQuotaService::class);
        $mainShop = $quota->mainShopForOwner($branch);
        if ((int) $mainShop->id === (int) $branch->id) {
            return License::with('plan')->where('shop_id', $branch->id)->latest('id')->first();
        }

        $mainLicense = License::with('plan')
            ->where('shop_id', $mainShop->id)
            ->latest('id')
            ->first();

        if (!$mainLicense) {
            return License::with('plan')->where('shop_id', $branch->id)->latest('id')->first();
        }

        return DB::transaction(function () use ($branch, $mainShop, $mainLicense, $actor): License {
            Shop::lockForUpdate()->findOrFail($branch->id);

            $existing = License::where('shop_id', $branch->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $isMainUsable = in_array($mainLicense->status, [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ], true) && ($mainLicense->isLifetime() || !$mainLicense->expires_at || $mainLicense->expires_at->isFuture());

            if ($existing) {
                $targetStatus = $isMainUsable
                    ? (in_array($existing->status, [License::STATUS_ACTIVE, License::STATUS_TRANSFER_PENDING_ACTIVATION], true)
                        ? $existing->status
                        : ($existing->devices()->where('status', LicenseDevice::STATUS_ACTIVE)->exists()
                            ? License::STATUS_ACTIVE
                            : License::STATUS_PENDING_ACTIVATION))
                    : $mainLicense->status;

                $existing->update([
                    'plan_id' => $mainLicense->plan_id,
                    'plan_version' => (int) ($mainLicense->plan_version ?? 1),
                    'type' => $mainLicense->type,
                    'status' => $targetStatus,
                    'max_devices' => (int) $mainLicense->max_devices,
                    'max_printers' => (int) $mainLicense->max_printers,
                    'max_storage_mb' => (int) $mainLicense->max_storage_mb,
                    'max_monthly_orders' => (int) $mainLicense->max_monthly_orders,
                    'features_snapshot' => $mainLicense->features_snapshot ?? [],
                    'entitlements_snapshot' => $mainLicense->entitlements_snapshot ?? [],
                    'expires_at' => $mainLicense->expires_at,
                ]);

                return $existing->fresh(['plan']);
            }

            $crypto = $this->crypto();
            $normalizedKey = strtoupper($this->generatePlainKey());
            $now = now();

            $branchLicense = License::create([
                'license_code' => $this->generateLicenseCode(),
                'license_key_hash' => $crypto->hashSecretWithPepper($normalizedKey),
                'license_key_encrypted' => $crypto->encryptActivationKey($normalizedKey),
                'shop_id' => $branch->id,
                'plan_id' => $mainLicense->plan_id,
                'plan_version' => (int) ($mainLicense->plan_version ?? 1),
                'subscription_id' => null,
                'type' => $mainLicense->type,
                'status' => $isMainUsable ? License::STATUS_PENDING_ACTIVATION : $mainLicense->status,
                'max_devices' => (int) $mainLicense->max_devices,
                'max_printers' => (int) $mainLicense->max_printers,
                'max_storage_mb' => (int) $mainLicense->max_storage_mb,
                'max_monthly_orders' => (int) $mainLicense->max_monthly_orders,
                'features_snapshot' => $mainLicense->features_snapshot ?? [],
                'entitlements_snapshot' => $mainLicense->entitlements_snapshot ?? [],
                'offline_grace_hours' => (int) ($mainLicense->offline_grace_hours ?: config('license.default_offline_grace_hours', 48)),
                'issued_at' => $now,
                'expires_at' => $mainLicense->expires_at,
            ]);

            LicenseEvent::create([
                'license_id' => $branchLicense->id,
                'event_type' => 'license.branch_issued',
                'actor_id' => $actor?->id,
                'metadata' => [
                    'main_shop_id' => $mainShop->id,
                    'main_license_id' => $mainLicense->id,
                    'plan_id' => $mainLicense->plan_id,
                ],
                'created_at' => $now,
            ]);

            AuditLog::record('license.branch_issued', $actor, $branchLicense, null, [
                'license_code' => $branchLicense->license_code,
                'branch_shop_id' => $branch->id,
                'main_shop_id' => $mainShop->id,
            ]);

            return $branchLicense->fresh(['plan']);
        });
    }

    /**
     * Propagate Main Shop license status, expiry, plan, and limits to all sibling branch licenses in place.
     */
    public function syncBranchLicensesForMainShop(Shop $shop, ?License $mainLicense = null): int
    {
        if (!$shop->owner_id) {
            return 0;
        }
        $mainShop = app(PlanQuotaService::class)->mainShopForOwner($shop);
        if ((int) $mainShop->id !== (int) $shop->id) {
            return 0;
        }

        $branches = Shop::where('owner_id', $mainShop->owner_id)
            ->where('id', '!=', $mainShop->id)
            ->get();

        $synced = 0;
        foreach ($branches as $branch) {
            if ($this->ensureBranchLicense($branch) !== null) {
                $synced++;
            }
        }
        return $synced;
    }

    public function setLicenseStatus(License $license, string $status, ?User $actor = null, ?string $reason = null): void
    {
        $oldStatus = $license->status;
        $license->update(['status' => $status]);
        if ($license->shop) {
            $this->syncBranchLicensesForMainShop($license->shop, $license->fresh());
        }

        LicenseEvent::create([
            'license_id' => $license->id,
            'event_type' => 'license.status_changed',
            'actor_id' => $actor?->id,
            'metadata' => ['from' => $oldStatus, 'to' => $status, 'reason' => $reason],
            'created_at' => now(),
        ]);

            AuditLog::record('license.status_changed', $actor, $license, ['status' => $oldStatus], [
            'status' => $status,
            'reason' => $reason,
        ]);
    }

    /**
     * Claim an active demo plan once for a newly registered shop without an existing license or prior trial.
     *
     * @return array{license: License, plain_key: string}
     */
    public function claimDemoPlan(Shop $shop, LicensePlan $plan, ?User $actor = null): array
    {
        if (!$plan->is_active || !$plan->is_demo) {
            throw ValidationException::withMessages([
                'plan' => 'No active demo plan is currently available.',
            ]);
        }

        return DB::transaction(function () use ($shop, $plan, $actor) {
            Shop::lockForUpdate()->findOrFail($shop->id);

            $hasLicense = License::where('shop_id', $shop->id)->exists();
            $hasPriorTrial = Subscription::where('shop_id', $shop->id)
                ->where('billing_cycle', 'trial')
                ->exists();

            if ($hasLicense || $hasPriorTrial) {
                throw ValidationException::withMessages([
                    'plan' => 'Demo plan has already been claimed or a license already exists for this shop.',
                ]);
            }

            $days = max(1, (int) ($plan->demo_days ?: LicensePlan::daysForCycle('trial')));
            $issued = $this->issueLicense($shop, $plan, 'trial', $days, $actor);

            AuditLog::record('license.demo_claimed', $actor, $issued['license'], null, [
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'demo_days' => $days,
                'license_code' => $issued['license']->license_code,
            ]);

            return $issued;
        });
    }

    /**
     * Mark overdue licenses and subscriptions as EXPIRED (never expiring lifetime grants).
     */
    public function syncExpiredLicenses(?int $shopId = null): int
    {
        $now = now();
        $expiredCount = 0;
        $affectedMainShops = [];

        $overdueLicenses = License::query()
            ->when($shopId !== null, fn ($q) => $q->where('shop_id', $shopId))
            ->whereIn('status', [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ])
            ->where('type', '!=', 'lifetime')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->get();

        foreach ($overdueLicenses as $license) {
            $updated = License::where('id', $license->id)
                ->whereIn('status', [
                    License::STATUS_ACTIVE,
                    License::STATUS_PENDING_ACTIVATION,
                    License::STATUS_TRANSFER_PENDING_ACTIVATION,
                ])
                ->update(['status' => License::STATUS_EXPIRED]);

            if ($updated > 0) {
                $expiredCount++;
                $affectedMainShops[(int) $license->shop_id] = true;
                LicenseEvent::create([
                    'license_id' => $license->id,
                    'event_type' => 'license.expired',
                    'actor_id' => null,
                    'metadata' => [
                        'expired_at' => $license->expires_at?->toIso8601String(),
                    ],
                    'created_at' => $now,
                ]);
            }
        }

        Subscription::query()
            ->when($shopId !== null, fn ($q) => $q->where('shop_id', $shopId))
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('billing_cycle', '!=', 'lifetime')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->update(['status' => Subscription::STATUS_EXPIRED]);

        foreach (array_keys($affectedMainShops) as $affectedShopId) {
            $affectedShop = Shop::find($affectedShopId);
            if ($affectedShop) {
                $this->syncBranchLicensesForMainShop($affectedShop);
            }
        }

        return $expiredCount;
    }
}
