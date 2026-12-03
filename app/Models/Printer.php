<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Printer extends Model
{
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_ERROR = 'error';
    public const STATUS_UNKNOWN = 'unknown';

    protected $fillable = [
        'shop_id',
        'print_agent_id',
        'name',
        'driver_name',
        'port_name',
        'device_hardware_key',
        'is_default',
        'status',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function printAgent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class);
    }

    public function capabilities(): HasOne
    {
        return $this->hasOne(PrinterCapability::class);
    }

    public function queueMetric(): HasOne
    {
        return $this->hasOne(PrinterQueueMetric::class);
    }

    public function duplexProfile(): HasOne
    {
        return $this->hasOne(DuplexProfile::class);
    }
}
