<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintAgent extends Model
{
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const HEARTBEAT_STALE_SECONDS = 20;

    public function isLiveOnline(int $staleSeconds = self::HEARTBEAT_STALE_SECONDS): bool
    {
        return $this->status === self::STATUS_ONLINE
            && $this->last_heartbeat_at !== null
            && $this->last_heartbeat_at->gte(now()->subSeconds($staleSeconds));
    }

    protected $fillable = [
        'shop_id',
        'license_device_id',
        'name',
        'version',
        'status',
        'last_heartbeat_at',
        'ip_address',
        'system_info',
    ];

    protected function casts(): array
    {
        return [
            'last_heartbeat_at' => 'datetime',
            'system_info' => 'array',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(LicenseDevice::class, 'license_device_id');
    }

    public function heartbeats(): HasMany
    {
        return $this->hasMany(AgentHeartbeat::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }
}
