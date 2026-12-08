<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterCapability extends Model
{
    protected $fillable = [
        'printer_id',
        'supports_color',
        'supports_bw',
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
            'supports_bw' => 'boolean',
            'supports_duplex' => 'boolean',
            'supported_paper_sizes' => 'array',
            'supported_resolutions' => 'array',
            'raw_capabilities' => 'array',
        ];
    }

    public function modeAssignment(): string
    {
        if (!$this->supports_color) {
            return 'bw_only';
        }

        return ($this->supports_bw ?? true) ? 'color_and_bw' : 'color_only';
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
