<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LicenseDevice extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_DEACTIVATED = 'deactivated';

    protected $fillable = [
        'license_id',
        'shop_id',
        'device_uid',
        'device_name',
        'os_info',
        'hardware_fingerprint',
        'public_key',
        'public_key_fingerprint',
        'key_protection_mode',
        'token_hash',
        'token_expires_at',
        'token_rotated_at',
        'certificate_signature',
        'certificate_id',
        'certificate_version',
        'signing_key_id',
        'certificate_issued_at',
        'certificate_expires_at',
        'certificate_payload',
        'status',
        'last_seen_at',
        'activated_at',
        'revoked_at',
        'revocation_reason',
    ];

    protected $hidden = [
        'token_hash',
        'certificate_signature',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'activated_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'token_rotated_at' => 'datetime',
            'certificate_issued_at' => 'datetime',
            'certificate_expires_at' => 'datetime',
            'certificate_payload' => 'array',
            'revoked_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class, 'device_id');
    }
}
