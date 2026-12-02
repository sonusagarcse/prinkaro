<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplexProfile extends Model
{
    public const MODE_DISABLED = 'disabled';
    public const MODE_AUTO = 'auto_duplex';
    public const MODE_MANUAL = 'manual_duplex';

    public const CAL_NOT_CALIBRATED = 'not_calibrated';
    public const CAL_PENDING = 'calibration_pending';
    public const CAL_SUCCESSFUL = 'calibration_successful';
    public const CAL_FAILED = 'calibration_failed';

    protected $fillable = [
        'shop_id',
        'printer_id',
        'duplex_mode',
        'manual_duplex_enabled',
        'paper_orientation',
        'feed_orientation',
        'feed_edge',
        'binding_edge',
        'even_page_order',
        'paper_size',
        'input_tray',
        'reinsertion_instructions',
        'manual_handling_charge',
        'calibration_status',
        'calibration_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'manual_duplex_enabled' => 'boolean',
            'manual_handling_charge' => 'decimal:2',
            'calibration_verified_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function isManualDuplexReady(): bool
    {
        return $this->manual_duplex_enabled
            && $this->calibration_status === self::CAL_SUCCESSFUL;
    }

    public function formattedInstructions(): string
    {
        if (!empty($this->reinsertion_instructions)) {
            return $this->reinsertion_instructions;
        }

        $face = $this->feed_orientation === 'face_up' ? 'Face Up' : 'Face Down';
        $edge = $this->feed_edge === 'bottom_first' ? 'Bottom Edge First' : 'Top Edge First';
        $bind = $this->binding_edge === 'short_edge' ? 'Short Edge' : 'Long Edge';

        return "Remove printed odd pages, keep stack {$face}, insert {$edge} into input tray ({$bind} binding).";
    }
}
