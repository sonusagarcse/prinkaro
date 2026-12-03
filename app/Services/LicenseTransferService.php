<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\LicenseDevice;
use App\Models\LicenseEvent;
use App\Models\LicenseTransferRequest;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Shop;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LicenseTransferService
{
    /** @var array<string, list<string>> */
    public const ALLOWED_TRANSITIONS = [
        LicenseTransferRequest::STATUS_PENDING => [
            LicenseTransferRequest::STATUS_UNDER_REVIEW,
            LicenseTransferRequest::STATUS_MORE_INFO,
            LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
            LicenseTransferRequest::STATUS_REJECTED,
            LicenseTransferRequest::STATUS_CANCELLED,
        ],
        LicenseTransferRequest::STATUS_UNDER_REVIEW => [
            LicenseTransferRequest::STATUS_MORE_INFO,
            LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
            LicenseTransferRequest::STATUS_REJECTED,
            LicenseTransferRequest::STATUS_CANCELLED,
        ],
        LicenseTransferRequest::STATUS_MORE_INFO => [
            LicenseTransferRequest::STATUS_UNDER_REVIEW,
            LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
            LicenseTransferRequest::STATUS_REJECTED,
            LicenseTransferRequest::STATUS_CANCELLED,
        ],
        LicenseTransferRequest::STATUS_APPROVED => [
            LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
            LicenseTransferRequest::STATUS_EXPIRED,
        ],
        LicenseTransferRequest::STATUS_PENDING_ACTIVATION => [
            LicenseTransferRequest::STATUS_COMPLETED,
            LicenseTransferRequest::STATUS_EXPIRED,
            LicenseTransferRequest::STATUS_CANCELLED,
        ],
        LicenseTransferRequest::STATUS_EXPIRED => [
            LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
        ],
        LicenseTransferRequest::STATUS_COMPLETED => [],
        LicenseTransferRequest::STATUS_REJECTED => [],
        LicenseTransferRequest::STATUS_CANCELLED => [],
    ];

    public function assertValidTransition(string $fromStatus, string $toStatus): void
    {
        $allowed = self::ALLOWED_TRANSITIONS[$fromStatus] ?? [];
        if (!in_array($toStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Invalid transfer state transition from {$fromStatus} to {$toStatus}.",
            ]);
        }
    }

    public function expireOverdueTransfers(): int
    {
        return DB::transaction(function () {
            $overdue = LicenseTransferRequest::where('status', LicenseTransferRequest::STATUS_PENDING_ACTIVATION)
                ->whereNotNull('authorization_expires_at')
                ->where('authorization_expires_at', '<', now())
                ->lockForUpdate()
                ->get();

            foreach ($overdue as $transfer) {
                $transfer->update(['status' => LicenseTransferRequest::STATUS_EXPIRED]);
                AuditLog::record('license.transfer_expired', null, $transfer, [
                    'status' => LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
                ], [
                    'status' => LicenseTransferRequest::STATUS_EXPIRED,
                    'correlation_id' => $transfer->correlation_id,
                ]);
            }

            return $overdue->count();
        });
    }
    public function getPolicyConfig(): array
    {
        return [
            'cooldown_days' => max(1, (int) SystemSetting::getValue('transfer_cooldown_days', 30)),
            'max_per_window' => max(1, (int) SystemSetting::getValue('transfer_max_per_window', 1)),
            'token_ttl_hours' => max(1, (int) SystemSetting::getValue('transfer_token_ttl_hours', 24)),
            'emergency_bypass_limit' => SystemSetting::getValue('transfer_emergency_bypass_limit', '1') === '1',
            'require_https' => SystemSetting::getValue('transfer_require_https', '0') === '1',
        ];
    }

    public function getTransferEligibility(License $license): array
    {
        $policy = $this->getPolicyConfig();
        $windowStart = now()->subDays($policy['cooldown_days']);

        $completedInWindow = LicenseTransferRequest::where('license_id', $license->id)
            ->where('status', LicenseTransferRequest::STATUS_COMPLETED)
            ->where('completed_at', '>=', $windowStart)
            ->orderByDesc('completed_at')
            ->get();

        $lastCompleted = LicenseTransferRequest::where('license_id', $license->id)
            ->where('status', LicenseTransferRequest::STATUS_COMPLETED)
            ->latest('completed_at')
            ->first();

        $count = $completedInWindow->count();
        $remaining = max(0, $policy['max_per_window'] - $count);
        $nextEligibleAt = ($remaining === 0 && $completedInWindow->isNotEmpty())
            ? $completedInWindow->last()->completed_at?->copy()->addDays($policy['cooldown_days'])
            : null;

        return [
            'eligible_self_service' => $remaining > 0,
            'completed_in_window' => $count,
            'remaining_self_service' => $remaining,
            'cooldown_days' => $policy['cooldown_days'],
            'max_per_window' => $policy['max_per_window'],
            'last_transfer_at' => $lastCompleted?->completed_at,
            'next_eligible_at' => $nextEligibleAt,
        ];
    }

    public function submitRequest(
        Shop $shop,
        License $license,
        User $actor,
        array $data,
        ?UploadedFile $supportingDoc = null,
        ?Request $httpRequest = null
    ): LicenseTransferRequest {
        if ((int) $license->shop_id !== (int) $shop->id) {
            throw ValidationException::withMessages(['license_id' => 'Unauthorized license access for this shop.']);
        }

        if ($license->isExpired() || $license->status === License::STATUS_EXPIRED) {
            throw ValidationException::withMessages(['license_id' => 'Expired licenses cannot be transferred. Please renew first.']);
        }

        if ($license->status === License::STATUS_REVOKED) {
            throw ValidationException::withMessages(['license_id' => 'Revoked licenses cannot be transferred.']);
        }

        $hasActivePending = LicenseTransferRequest::where('license_id', $license->id)
            ->whereIn('status', LicenseTransferRequest::ACTIVE_STATUSES)
            ->exists();

        if ($hasActivePending) {
            throw ValidationException::withMessages([
                'license_id' => 'A transfer request is already pending or awaiting activation for this license.',
            ]);
        }

        $transferType = (string) $data['transfer_type'];
        $isEmergency = $transferType === 'emergency_replacement'
            || in_array($data['reason'] ?? '', ['computer_stolen_or_lost', 'old_computer_damaged'], true)
            && $transferType === 'emergency_replacement';

        if ($transferType === 'emergency_replacement') {
            $isEmergency = true;
        }

        $policy = $this->getPolicyConfig();
        $eligibility = $this->getTransferEligibility($license);

        if (!$eligibility['eligible_self_service'] && !($isEmergency && $policy['emergency_bypass_limit'])) {
            throw ValidationException::withMessages([
                'transfer_type' => "Transfer limit reached ({$policy['max_per_window']} per {$policy['cooldown_days']} days). Submit an Emergency Device Replacement request or contact Super Admin for override.",
            ]);
        }

        $docPath = null;
        if ($supportingDoc) {
            $docPath = $supportingDoc->store("transfer-docs/{$shop->id}", 'local');
        }

        $oldDevice = $license->activeDevices()->latest('id')->first()
            ?? $license->devices()->latest('id')->first();

        $transfer = LicenseTransferRequest::create([
            'correlation_id' => 'COR-' . strtoupper(Str::random(12)),
            'license_id' => $license->id,
            'shop_id' => $shop->id,
            'old_device_id' => $oldDevice?->id,
            'old_device_name_snapshot' => $oldDevice?->device_name,
            'old_device_uid_snapshot' => $oldDevice?->device_uid,
            'requested_device_name' => $data['requested_device_name'] ?? null,
            'requested_device_metadata' => $data['requested_device_metadata'] ?? null,
            'transfer_type' => $transferType,
            'reason' => $data['reason'],
            'additional_notes' => $data['additional_notes'] ?? null,
            'supporting_document_path' => $docPath,
            'status' => LicenseTransferRequest::STATUS_PENDING,
            'is_emergency' => $isEmergency,
            'requested_at' => now(),
        ]);

        LicenseEvent::create([
            'license_id' => $license->id,
            'event_type' => 'license.transfer_requested',
            'actor_id' => $actor->id,
            'metadata' => [
                'transfer_uuid' => $transfer->uuid,
                'transfer_type' => $transferType,
                'reason' => $data['reason'],
                'is_emergency' => $isEmergency,
            ],
            'created_at' => now(),
        ]);

        AuditLog::record('license.transfer_requested', $actor, $transfer, null, [
            'license_code' => $license->license_code,
            'shop_id' => $shop->id,
            'is_emergency' => $isEmergency,
        ], $httpRequest);

        // Notify shop owner
        $this->notifyShopOwner(
            $shop,
            'license.transfer_submitted',
            "Transfer Request {$transfer->shortCode()} Submitted",
            "Your device transfer request for license {$license->license_code} has been submitted and is pending administrator review.",
            ['transfer_id' => $transfer->id, 'license_id' => $license->id]
        );

        // Notify administrators (+ unusual volume check)
        $recent30dCount = LicenseTransferRequest::where('shop_id', $shop->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $adminTitle = $isEmergency
            ? "EMERGENCY License Transfer Request: {$shop->name}"
            : "New License Transfer Request: {$shop->name}";
        $adminBody = "Request {$transfer->shortCode()} for {$license->license_code} ({$transfer->reasonLabel()}).";
        if ($recent30dCount >= 3) {
            $adminBody .= " [ALERT: Unusual transfer activity — {$recent30dCount} requests in 30 days]";
        }

        $this->notifyAdmins(
            $isEmergency ? 'admin.license_transfer_emergency' : 'admin.license_transfer_submitted',
            $adminTitle,
            $adminBody,
            ['transfer_id' => $transfer->id, 'shop_id' => $shop->id, 'is_emergency' => $isEmergency]
        );

        return $transfer;
    }

    /**
     * @return array{transfer: LicenseTransferRequest, plain_token: string}
     */
    public function approveRequest(
        LicenseTransferRequest $transfer,
        User $admin,
        ?string $approvalNote = null,
        bool $adminOverride = false,
        ?Request $httpRequest = null
    ): array {
        $policy = $this->getPolicyConfig();

        return DB::transaction(function () use ($transfer, $admin, $approvalNote, $adminOverride, $policy, $httpRequest) {
            /** @var LicenseTransferRequest $lockedTransfer */
            $lockedTransfer = LicenseTransferRequest::lockForUpdate()->findOrFail($transfer->id);
            /** @var License $license */
            $license = License::with('shop')->lockForUpdate()->findOrFail($lockedTransfer->license_id);

            $this->assertValidTransition($lockedTransfer->status, LicenseTransferRequest::STATUS_PENDING_ACTIVATION);

            if ($license->isExpired() || $license->status === License::STATUS_EXPIRED || $license->status === License::STATUS_REVOKED) {
                throw ValidationException::withMessages([
                    'license' => "Cannot approve transfer for {$license->status} license.",
                ]);
            }

            $eligibility = $this->getTransferEligibility($license);
            $requiresNote = !$eligibility['eligible_self_service']
                || $adminOverride
                || $lockedTransfer->is_emergency
                || $license->status === License::STATUS_SUSPENDED;

            if ($requiresNote && trim((string) $approvalNote) === '') {
                throw ValidationException::withMessages([
                    'approval_note' => 'An approval note/reason is mandatory for exceptional, emergency, suspended, or limit-override transfers.',
                ]);
            }

            // Atomically revoke ALL existing active devices on this license
            $revokedDevices = LicenseDevice::where('license_id', $license->id)
                ->where('status', LicenseDevice::STATUS_ACTIVE)
                ->lockForUpdate()
                ->get();

            foreach ($revokedDevices as $oldDev) {
                $crypto = app(LicenseCryptoService::class);
                $oldDev->update([
                    'status' => LicenseDevice::STATUS_REVOKED,
                    'token_hash' => $crypto->hashSecretWithPepper('REVOKED_' . bin2hex(random_bytes(16))),
                    'token_expires_at' => now(),
                    'certificate_signature' => null,
                    'certificate_payload' => null,
                    'revoked_at' => now(),
                    'revocation_reason' => "Revoked for approved transfer {$lockedTransfer->shortCode()}",
                ]);

                LicenseActivation::create([
                    'license_id' => $license->id,
                    'device_id' => $oldDev->id,
                    'action' => 'revoked_for_transfer',
                    'details' => ['transfer_uuid' => $lockedTransfer->uuid, 'admin_id' => $admin->id],
                    'created_at' => now(),
                ]);
            }

            // Put license into TRANSFER_PENDING_ACTIVATION without changing expires_at or plan_id
            $oldLicenseStatus = $license->status;
            $license->update([
                'status' => License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ]);

            $plainToken = 'PKT-' . strtoupper(bin2hex(random_bytes(16)));
            $expiresAt = now()->addHours($policy['token_ttl_hours']);
            $crypto = app(LicenseCryptoService::class);

            $lockedTransfer->update([
                'status' => LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
                'admin_override' => $adminOverride || !$eligibility['eligible_self_service'],
                'reviewed_at' => now(),
                'reviewed_by' => $admin->id,
                'approval_note' => $approvalNote,
                'authorization_token_hash' => $crypto->hashSecretWithPepper($plainToken),
                'authorization_expires_at' => $expiresAt,
            ]);

            LicenseEvent::create([
                'license_id' => $license->id,
                'event_type' => 'license.transfer_approved',
                'actor_id' => $admin->id,
                'metadata' => [
                    'transfer_uuid' => $lockedTransfer->uuid,
                    'old_license_status' => $oldLicenseStatus,
                    'revoked_device_ids' => $revokedDevices->pluck('id')->all(),
                    'admin_override' => $lockedTransfer->admin_override,
                ],
                'created_at' => now(),
            ]);

            AuditLog::record('license.transfer_approved', $admin, $lockedTransfer, ['status' => $oldLicenseStatus], [
                'status' => LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
                'approval_note' => $approvalNote,
                'admin_override' => $lockedTransfer->admin_override,
                'revoked_devices' => $revokedDevices->pluck('device_uid')->all(),
            ], $httpRequest);

            $this->notifyShopOwner(
                $license->shop,
                'license.transfer_approved',
                "Transfer {$lockedTransfer->shortCode()} Approved",
                "Your device transfer for {$license->license_code} is approved. Previous device authorization has been revoked. Activate your new Windows PC before {$expiresAt->format('d M Y, h:i A')}.",
                ['transfer_id' => $lockedTransfer->id, 'license_id' => $license->id]
            );

            return [
                'transfer' => $lockedTransfer->fresh(),
                'plain_token' => $plainToken,
            ];
        });
    }

    public function rejectRequest(
        LicenseTransferRequest $transfer,
        User $admin,
        string $rejectionReason,
        ?Request $httpRequest = null
    ): LicenseTransferRequest {
        if (trim($rejectionReason) === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'A rejection reason is required when rejecting a transfer request.',
            ]);
        }

        return DB::transaction(function () use ($transfer, $admin, $rejectionReason, $httpRequest) {
            /** @var LicenseTransferRequest $locked */
            $locked = LicenseTransferRequest::lockForUpdate()->findOrFail($transfer->id);
            $this->assertValidTransition($locked->status, LicenseTransferRequest::STATUS_REJECTED);

            $oldStatus = $locked->status;
            $locked->update([
                'status' => LicenseTransferRequest::STATUS_REJECTED,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->id,
                'rejection_reason' => trim($rejectionReason),
            ]);

            AuditLog::record('license.transfer_rejected', $admin, $locked, ['status' => $oldStatus], [
                'status' => LicenseTransferRequest::STATUS_REJECTED,
                'rejection_reason' => trim($rejectionReason),
            ], $httpRequest);

            $this->notifyShopOwner(
                $locked->shop,
                'license.transfer_rejected',
                "Transfer {$locked->shortCode()} Rejected",
                "Your transfer request was rejected: {$rejectionReason}",
                ['transfer_id' => $locked->id]
            );

            return $locked->fresh();
        });
    }

    public function requestMoreInfo(
        LicenseTransferRequest $transfer,
        User $admin,
        string $note,
        ?Request $httpRequest = null
    ): LicenseTransferRequest {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['info_request_note' => 'Please enter what additional information is required.']);
        }

        $this->assertValidTransition($transfer->status, LicenseTransferRequest::STATUS_MORE_INFO);

        $oldStatus = $transfer->status;
        $transfer->update([
            'status' => LicenseTransferRequest::STATUS_MORE_INFO,
            'reviewed_at' => now(),
            'reviewed_by' => $admin->id,
            'info_request_note' => trim($note),
        ]);

        AuditLog::record('license.transfer_more_info_requested', $admin, $transfer, ['status' => $oldStatus], [
            'status' => LicenseTransferRequest::STATUS_MORE_INFO,
            'note' => trim($note),
        ], $httpRequest);

        $this->notifyShopOwner(
            $transfer->shop,
            'license.transfer_more_info',
            "More Information Required for {$transfer->shortCode()}",
            $note,
            ['transfer_id' => $transfer->id]
        );

        return $transfer->fresh();
    }

    public function submitAdditionalInfo(
        LicenseTransferRequest $transfer,
        Shop $shop,
        User $actor,
        string $notes,
        ?UploadedFile $doc = null,
        ?Request $httpRequest = null
    ): LicenseTransferRequest {
        if ((int) $transfer->shop_id !== (int) $shop->id) {
            abort(403);
        }

        $this->assertValidTransition($transfer->status, LicenseTransferRequest::STATUS_UNDER_REVIEW);

        $updates = [
            'additional_notes' => trim(($transfer->additional_notes ? $transfer->additional_notes . "\n\n" : '') . "[Shop Reply]: " . $notes),
            'status' => LicenseTransferRequest::STATUS_UNDER_REVIEW,
        ];
        if ($doc) {
            $updates['supporting_document_path'] = $doc->store("transfer-docs/{$shop->id}", 'local');
        }

        $transfer->update($updates);

        AuditLog::record('license.transfer_info_submitted', $actor, $transfer, null, ['notes' => $notes], $httpRequest);
        $this->notifyAdmins('admin.license_transfer_updated', "Shop Replied on {$transfer->shortCode()}", "Shop {$shop->name} provided additional details.", ['transfer_id' => $transfer->id]);

        return $transfer->fresh();
    }

    public function deactivateOldDeviceManually(
        LicenseTransferRequest $transfer,
        User $admin,
        ?Request $httpRequest = null
    ): LicenseTransferRequest {
        if ($transfer->oldDevice && $transfer->oldDevice->status === LicenseDevice::STATUS_ACTIVE) {
            $transfer->oldDevice->update([
                'status' => LicenseDevice::STATUS_REVOKED,
                'token_hash' => hash('sha256', 'REVOKED_' . bin2hex(random_bytes(16))),
                'certificate_signature' => null,
            ]);

            AuditLog::record('license.transfer_old_device_deactivated', $admin, $transfer, null, [
                'old_device_id' => $transfer->old_device_id,
            ], $httpRequest);
        }

        return $transfer->fresh();
    }

    /**
     * Admin-controlled recovery when new-device activation fails (without silently reactivating the old device).
     *
     * @return array{transfer: LicenseTransferRequest, plain_token: string}
     */
    public function reissueTransferToken(
        LicenseTransferRequest $transfer,
        User $admin,
        string $note,
        ?Request $httpRequest = null
    ): array {
        $policy = $this->getPolicyConfig();

        return DB::transaction(function () use ($transfer, $admin, $note, $policy, $httpRequest) {
            /** @var LicenseTransferRequest $locked */
            $locked = LicenseTransferRequest::lockForUpdate()->findOrFail($transfer->id);
            $license = License::lockForUpdate()->findOrFail($locked->license_id);

            if ($license->isExpired() || $license->status === License::STATUS_REVOKED) {
                throw ValidationException::withMessages(['license' => 'Cannot reissue token for expired or revoked license.']);
            }

            $plainToken = 'PKT-' . strtoupper(bin2hex(random_bytes(16)));
            $expiresAt = now()->addHours($policy['token_ttl_hours']);
            $crypto = app(LicenseCryptoService::class);

            $locked->update([
                'status' => LicenseTransferRequest::STATUS_PENDING_ACTIVATION,
                'authorization_token_hash' => $crypto->hashSecretWithPepper($plainToken),
                'authorization_expires_at' => $expiresAt,
                'authorization_used_at' => null,
                'approval_note' => trim(($locked->approval_note ? $locked->approval_note . ' | ' : '') . "Recovery Reissue: {$note}"),
            ]);

            $license->update(['status' => License::STATUS_TRANSFER_PENDING_ACTIVATION]);

            AuditLog::record('license.transfer_token_reissued', $admin, $locked, null, ['note' => $note], $httpRequest);

            return ['transfer' => $locked->fresh(), 'plain_token' => $plainToken];
        });
    }

    /**
     * Allow the shop owner to generate/reveal a fresh single-use PKT-... token in their Shop Panel
     * once the transfer request has been approved by Super Admin (raw token is never stored in DB).
     *
     * @return array{transfer: LicenseTransferRequest, plain_token: string}
     */
    public function generateShopToken(
        LicenseTransferRequest $transfer,
        Shop $shop,
        User $actor,
        ?Request $httpRequest = null
    ): array {
        if ((int) $transfer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant transfer token generation is forbidden.');
        }

        $policy = $this->getPolicyConfig();

        return DB::transaction(function () use ($transfer, $actor, $policy, $httpRequest) {
            /** @var LicenseTransferRequest $locked */
            $locked = LicenseTransferRequest::lockForUpdate()->findOrFail($transfer->id);
            $license = License::lockForUpdate()->findOrFail($locked->license_id);

            if ($locked->status !== LicenseTransferRequest::STATUS_PENDING_ACTIVATION) {
                throw ValidationException::withMessages([
                    'status' => 'Transfer token can only be generated when the request is approved and awaiting new device activation.',
                ]);
            }

            if ($license->isExpired() || $license->status === License::STATUS_REVOKED) {
                throw ValidationException::withMessages([
                    'license' => 'Cannot generate transfer token for an expired or revoked license.',
                ]);
            }

            $plainToken = 'PKT-' . strtoupper(bin2hex(random_bytes(16)));
            $expiresAt = $locked->authorization_expires_at && $locked->authorization_expires_at->isFuture()
                ? $locked->authorization_expires_at
                : now()->addHours($policy['token_ttl_hours']);
            $crypto = app(LicenseCryptoService::class);

            $locked->update([
                'authorization_token_hash' => $crypto->hashSecretWithPepper($plainToken),
                'authorization_expires_at' => $expiresAt,
                'authorization_used_at' => null,
            ]);

            AuditLog::record('license.transfer_token_generated_by_shop', $actor, $locked, null, [
                'shop_id' => $locked->shop_id,
            ], $httpRequest);

            return ['transfer' => $locked->fresh(), 'plain_token' => $plainToken];
        });
    }

    /**
     * Bind a new device using a single-use approved transfer authorization token.
     *
     * @return array{license: License, device: LicenseDevice, device_token: string, certificate: array<string, mixed>, offline_lease: array<string, mixed>, offline_grace_until: string, public_keys: array<string, string>, transfer: LicenseTransferRequest}
     */
    public function activateNewDeviceWithTransfer(
        string $transferToken,
        string $deviceUid,
        string $deviceName,
        ?string $publicKey = null,
        ?string $osInfo = null,
        ?string $ipAddress = null,
        ?string $keyProtectionMode = null,
        ?string $hardwareFingerprint = null
    ): array {
        $crypto = app(LicenseCryptoService::class);
        $normalizedToken = strtoupper(trim($transferToken));
        $pepperedHash = $crypto->hashSecretWithPepper($normalizedToken);
        $legacyHash = hash('sha256', $normalizedToken);
        $keyInspection = $crypto->inspectDevicePublicKey($publicKey);

        $failureRecord = null;
        $markExpired = false;

        try {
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
                $crypto,
                &$failureRecord,
                &$markExpired
            ) {
                /** @var LicenseTransferRequest|null $transfer */
                $transfer = LicenseTransferRequest::whereIn('authorization_token_hash', [$pepperedHash, $legacyHash])
                    ->lockForUpdate()
                    ->first();

                if (!$transfer) {
                    throw ValidationException::withMessages(['transfer_token' => 'Invalid transfer authorization token.']);
                }

                if ($transfer->authorization_used_at !== null || $transfer->status === LicenseTransferRequest::STATUS_COMPLETED) {
                    $failureRecord = [$transfer->id, 'Attempted reuse of already-consumed transfer token.'];
                    throw ValidationException::withMessages(['transfer_token' => 'Transfer authorization token has already been used.']);
                }

                if ($transfer->status !== LicenseTransferRequest::STATUS_PENDING_ACTIVATION) {
                    $failureRecord = [$transfer->id, "Transfer status is {$transfer->status}."];
                    throw ValidationException::withMessages(['transfer_token' => "Transfer request is {$transfer->status}, not awaiting activation."]);
                }

                if ($transfer->authorization_expires_at && $transfer->authorization_expires_at->isPast()) {
                    $markExpired = true;
                    $failureRecord = [$transfer->id, 'Transfer authorization token expired.'];
                    throw ValidationException::withMessages(['transfer_token' => 'Transfer authorization token has expired. Request admin recovery reissue.']);
                }

                /** @var License $license */
                $license = License::with('shop', 'plan')->lockForUpdate()->findOrFail($transfer->license_id);

                if ($license->isExpired() || $license->status === License::STATUS_EXPIRED || $license->status === License::STATUS_REVOKED) {
                    $failureRecord = [$transfer->id, "License is {$license->status}."];
                    throw ValidationException::withMessages(['transfer_token' => "License is {$license->status} and cannot be activated."]);
                }

                // Guarantee old device is revoked
                if ($transfer->old_device_id) {
                    LicenseDevice::where('id', $transfer->old_device_id)->update([
                        'status' => LicenseDevice::STATUS_REVOKED,
                        'token_hash' => $crypto->hashSecretWithPepper('REVOKED_' . bin2hex(random_bytes(16))),
                        'token_expires_at' => now(),
                        'certificate_signature' => null,
                        'certificate_payload' => null,
                        'revoked_at' => now(),
                        'revocation_reason' => "Transfer completed ({$transfer->shortCode()})",
                    ]);
                }

                $plainDeviceToken = bin2hex(random_bytes(32));
                $deviceTokenHash = $crypto->hashSecretWithPepper($plainDeviceToken);

                $device = LicenseDevice::updateOrCreate(
                    ['license_id' => $license->id, 'device_uid' => $deviceUid],
                    [
                        'shop_id' => $license->shop_id,
                        'device_name' => $deviceName,
                        'os_info' => $osInfo,
                        'hardware_fingerprint' => $hardwareFingerprint,
                        'public_key' => $keyInspection['pem'],
                        'public_key_fingerprint' => $keyInspection['fingerprint'],
                        'key_protection_mode' => $keyProtectionMode ?: ($keyInspection['is_asymmetric'] ? 'dpapi' : 'legacy'),
                        'token_hash' => $deviceTokenHash,
                        'token_expires_at' => now()->addDays((int) config('license.token_ttl_days', 90)),
                        'token_rotated_at' => now(),
                        'status' => LicenseDevice::STATUS_ACTIVE,
                        'activated_at' => now(),
                        'last_seen_at' => now(),
                    ]
                );

                // Preserve original expires_at & plan_id! Only transition status back to ACTIVE.
                $license->update(['status' => License::STATUS_ACTIVE]);

                $cert = $crypto->issueSignedCertificate($license, $device);
                $lease = $crypto->issueOfflineLease($license, $device);

                $transfer->update([
                    'status' => LicenseTransferRequest::STATUS_COMPLETED,
                    'completed_at' => now(),
                    'authorization_used_at' => now(),
                    'new_device_id' => $device->id,
                    'new_device_name_snapshot' => $device->device_name,
                    'new_device_uid_snapshot' => $device->device_uid,
                ]);

                LicenseActivation::create([
                    'license_id' => $license->id,
                    'device_id' => $device->id,
                    'ip_address' => $ipAddress,
                    'action' => 'transfer_activated',
                    'details' => [
                        'transfer_uuid' => $transfer->uuid,
                        'correlation_id' => $transfer->correlation_id,
                        'certificate_id' => $cert['certificate_id'],
                        'device_name' => $deviceName,
                        'has_public_key' => $keyInspection['is_asymmetric'],
                    ],
                    'created_at' => now(),
                ]);

                LicenseEvent::create([
                    'license_id' => $license->id,
                    'event_type' => 'license.transfer_completed',
                    'metadata' => [
                        'transfer_uuid' => $transfer->uuid,
                        'correlation_id' => $transfer->correlation_id,
                        'old_device_id' => $transfer->old_device_id,
                        'new_device_id' => $device->id,
                        'certificate_id' => $cert['certificate_id'],
                    ],
                    'created_at' => now(),
                ]);

                AuditLog::record('license.transfer_completed', null, $transfer, null, [
                    'new_device_id' => $device->id,
                    'new_device_uid' => $device->device_uid,
                    'expires_at' => $license->expires_at?->toIso8601String(),
                    'correlation_id' => $transfer->correlation_id,
                ]);

                $this->notifyShopOwner(
                    $license->shop,
                    'license.transfer_completed',
                    "Device Migration Completed ({$transfer->shortCode()})",
                    "New device '{$device->device_name}' is now active for license {$license->license_code}. License expiry remains {$license->expires_at?->format('d M Y')}.",
                    ['transfer_id' => $transfer->id, 'device_id' => $device->id]
                );

                return [
                    'license' => $license->fresh(['shop', 'plan']),
                    'device' => $device->fresh(),
                    'device_token' => $plainDeviceToken,
                    'certificate' => $cert['certificate'],
                    'offline_lease' => $lease,
                    'offline_grace_until' => $lease['expires_at'],
                    'public_keys' => $crypto->publicVerificationKeys(),
                    'transfer' => $transfer->fresh(),
                ];
            });
        } catch (ValidationException $e) {
            if ($failureRecord !== null) {
                $failedTransfer = LicenseTransferRequest::find($failureRecord[0]);
                if ($failedTransfer) {
                    if ($markExpired) {
                        $failedTransfer->update(['status' => LicenseTransferRequest::STATUS_EXPIRED]);
                    }
                    $this->recordFailure($failedTransfer, $failureRecord[1]);
                }
            }
            throw $e;
        }
    }

    private function recordFailure(LicenseTransferRequest $transfer, string $reason): void
    {
        $transfer->increment('failed_activation_count');
        $transfer->update([
            'last_activation_error' => $reason,
            'last_failed_at' => now(),
        ]);

        $this->notifyAdmins(
            'admin.license_transfer_activation_failed',
            "Transfer Activation Failed: {$transfer->shortCode()}",
            "New device activation failed for {$transfer->shortCode()}: {$reason}",
            ['transfer_id' => $transfer->id]
        );
    }

    private function notifyShopOwner(?Shop $shop, string $type, string $title, string $body, array $data = []): void
    {
        if (!$shop || !$shop->owner_id) {
            return;
        }

        Notification::create([
            'user_id' => $shop->owner_id,
            'shop_id' => $shop->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);
    }

    private function notifyAdmins(string $type, string $title, string $body, array $data = []): void
    {
        $adminRoleId = Role::where('slug', Role::SUPER_ADMIN)->value('id');
        if (!$adminRoleId) {
            return;
        }

        $admins = User::where('role_id', $adminRoleId)->where('is_active', true)->get();
        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'shop_id' => null,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);
        }
    }
}
