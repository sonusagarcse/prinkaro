<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterCapability extends Model
{
    protected $fillable = [
        'printer_id',
        'supports_color',
        'supports_duplex',
        'supported_paper_sizes',
        'supported_resolutions',
        'max_dpi',
        'raw_capabilities',
    ];

    protected function casts(): array
    {
        return [
            'supports_color' => 'boolean',
            'supports_duplex' => 'boolean',
            'supported_paper_sizes' => 'array',
            'supported_resolutions' => 'array',
            'raw_capabilities' => 'array',
        ];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
