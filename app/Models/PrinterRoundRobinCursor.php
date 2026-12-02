<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterRoundRobinCursor extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'shop_id',
        'service_type',
        'service_id',
        'last_selected_printer_id',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'updated_at' => 'datetime',
        ];
    }

    public function lastPrinter(): BelongsTo
    {
        return $this->belongsTo(Printer::class, 'last_selected_printer_id');
    }
}
