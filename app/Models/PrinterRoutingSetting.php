<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterRoutingSetting extends Model
{
    public const MODE_MANUAL = 'manual';
    public const MODE_PRIORITY = 'priority';
    public const MODE_LOAD_BALANCE = 'load_balance';
    public const MODE_ROUND_ROBIN = 'round_robin';
    public const MODE_HYBRID = 'hybrid';

    protected $fillable = [
        'shop_id',
        'routing_mode',
        'load_balancing_enabled',
        'round_robin_enabled',
        'priority_routing_enabled',
        'fallback_enabled',
        'max_queue_length',
        'max_waiting_time',
        'busy_printer_handling',
        'offline_printer_handling',
        'manual_approval_required',
        'scoring_weights',
    ];

    protected function casts(): array
    {
        return [
            'load_balancing_enabled' => 'boolean',
            'round_robin_enabled' => 'boolean',
            'priority_routing_enabled' => 'boolean',
            'fallback_enabled' => 'boolean',
            'manual_approval_required' => 'boolean',
            'scoring_weights' => 'array',
        ];
    }

    public static function defaultWeights(): array
    {
        return [
            'priority' => 25,
            'queue_length' => 30,
            'wait_time' => 30,
            'failure_rate' => 15,
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
