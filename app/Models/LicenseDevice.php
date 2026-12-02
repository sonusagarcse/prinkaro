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
        'public_key',
        'token_hash',
        'certificate_signature',
        'status',
        'last_seen_at',
        'activated_at',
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
