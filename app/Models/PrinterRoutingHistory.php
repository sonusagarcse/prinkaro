<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterRoutingHistory extends Model
{
    public $timestamps = false;

    protected $table = 'printer_routing_history';

    protected $fillable = [
        'shop_id',
        'print_job_id',
        'selected_printer_id',
        'routing_mode',
        'routing_score',
        'routing_reason',
        'fallback_used',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'routing_score' => 'decimal:2',
            'fallback_used' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function printJob(): BelongsTo
    {
        return $this->belongsTo(PrintJob::class);
    }

    public function selectedPrinter(): BelongsTo
    {
        return $this->belongsTo(Printer::class, 'selected_printer_id');
    }
}
