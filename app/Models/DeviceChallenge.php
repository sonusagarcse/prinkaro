<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceChallenge extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'challenge_id',
        'challenge_hash',
        'device_uid',
        'license_device_id',
        'action',
        'ip_address',
        'expires_at',
        'consumed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(LicenseDevice::class, 'license_device_id');
    }
}
