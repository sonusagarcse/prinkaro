<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterQueueMetric extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'printer_id',
        'pending_jobs',
        'active_jobs',
        'completed_today',
        'failed_today',
        'estimated_wait_seconds',
        'average_print_seconds',
        'last_calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'last_calculated_at' => 'datetime',
        ];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
