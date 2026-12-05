<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderSetting extends Model
{
    protected $fillable = [
        'order_item_id',
        'print_category',
        'paper_size',
        'print_mode',
        'print_side',
        'duplex_edge',
        'page_range',
        'orientation',
        'scaling',
        'copies',
        'photo_count_per_sheet',
        'photo_dimensions',
        'print_configuration_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'photo_dimensions' => 'array',
            'print_configuration_snapshot' => 'array',
        ];
    }

    /**
     * Normalize print_side + duplex_edge from customer selection ('single', 'double', 'double_long', 'double_short').
     *
     * @return array{print_side: string, duplex_edge: ?string}
     */
    public static function normalizeDuplexSelection(string $rawSide, ?string $rawEdge = null): array
    {
        return match ($rawSide) {
            'double_short' => ['print_side' => 'double', 'duplex_edge' => 'short_edge'],
            'double_long' => ['print_side' => 'double', 'duplex_edge' => 'long_edge'],
            'double' => [
                'print_side' => 'double',
                'duplex_edge' => $rawEdge === 'short_edge' ? 'short_edge' : 'long_edge',
            ],
            default => ['print_side' => 'single', 'duplex_edge' => null],
        };
    }

    public function formattedPrintSideLabel(): string
    {
        if ($this->print_side !== 'double') {
            return 'Single Side (Simplex)';
        }

        return $this->duplex_edge === 'short_edge'
            ? 'Double Side – Short Edge (Calendar)'
            : 'Double Side – Long Edge (Book)';
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
