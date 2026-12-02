<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopSetting extends Model
{
    protected $fillable = [
        'shop_id',
        'auto_approve_jobs',
        'auto_print_enabled',
        'max_file_size_mb',
        'retention_hours',
        'minimum_order_amount',
        'currency',
        'tax_percentage',
        'max_copies',
    ];

    protected function casts(): array
    {
        return [
            'auto_approve_jobs' => 'boolean',
            'auto_print_enabled' => 'boolean',
            'minimum_order_amount' => 'decimal:2',
            'tax_percentage' => 'decimal:2',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
