<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class License extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_SUSPENDED = 'SUSPENDED';
    public const STATUS_REVOKED = 'REVOKED';
    public const STATUS_PENDING_ACTIVATION = 'PENDING_ACTIVATION';
    public const STATUS_TRANSFER_PENDING_ACTIVATION = 'TRANSFER_PENDING_ACTIVATION';

    protected $fillable = [
        'license_code',
        'license_key_hash',
        'license_key_encrypted',
        'shop_id',
        'plan_id',
        'plan_version',
        'subscription_id',
        'type',
        'status',
        'max_devices',
        'max_printers',
        'max_storage_mb',
        'max_monthly_orders',
        'features_snapshot',
        'entitlements_snapshot',
        'offline_grace_hours',
        'issued_at',
        'expires_at',
    ];

    protected $hidden = [
        'license_key_hash',
        'license_key_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'features_snapshot' => 'array',
            'entitlements_snapshot' => 'array',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LicensePlan::class, 'plan_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(LicenseDevice::class);
    }

    public function activeDevices(): HasMany
    {
        return $this->hasMany(LicenseDevice::class)->where('status', LicenseDevice::STATUS_ACTIVE);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(LicenseRenewal::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class);
    }

    public function transferRequests(): HasMany
    {
        return $this->hasMany(LicenseTransferRequest::class);
    }

    public function isLifetime(): bool
    {
        return $this->type === 'lifetime';
    }

    public function isExpired(): bool
    {
        if ($this->status === self::STATUS_EXPIRED) {
            return true;
        }

        if ($this->isLifetime()) {
            return false;
        }

        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValidForUse(): bool
    {
        return in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_PENDING_ACTIVATION, self::STATUS_TRANSFER_PENDING_ACTIVATION], true)
            && !$this->isExpired();
    }

    public function decryptPlainKey(): ?string
    {
        return app(\App\Services\LicenseCryptoService::class)->decryptActivationKey($this->license_key_encrypted);
    }
}
