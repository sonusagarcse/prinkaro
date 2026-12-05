<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    /**
     * Canonical supported paper sizes across pricing rules and customer checkout.
     *
     * @var array<string, string>
     */
    public const PAPER_SIZES = [
        'A4' => 'A4',
        'A3' => 'A3',
        'A5' => 'A5',
        'Legal' => 'Legal',
        'Letter' => 'Letter',
        'Executive' => 'Executive',
        'B4' => 'B4',
        'B5' => 'B5',
        '4x6' => '4×6 Photo',
        '5x7' => '5×7 Photo',
        'Passport' => 'Passport Photo',
        'Custom' => 'Custom',
    ];

    public static function paperSizeValidationRule(): string
    {
        return 'in:' . implode(',', array_keys(self::PAPER_SIZES));
    }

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
