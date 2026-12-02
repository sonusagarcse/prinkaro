<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    protected $fillable = [
        'shop_id',
        'printer_id',
        'paper_size',
        'print_mode',
        'print_side',
        'price_per_side',
        'price_per_sheet',
        'min_pages',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_per_side' => 'decimal:2',
            'price_per_sheet' => 'decimal:2',
            'is_active' => 'boolean',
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
}
