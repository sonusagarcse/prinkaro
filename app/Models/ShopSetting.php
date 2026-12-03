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
        'online_payment_enabled',
        'cash_payment_enabled',
        'max_file_size_mb',
        'retention_hours',
        'minimum_order_amount',
        'currency',
        'timezone',
        'tax_percentage',
        'max_copies',
    ];

    protected function casts(): array
    {
        return [
            'auto_approve_jobs' => 'boolean',
            'auto_print_enabled' => 'boolean',
            'online_payment_enabled' => 'boolean',
            'cash_payment_enabled' => 'boolean',
            'minimum_order_amount' => 'decimal:2',
            'tax_percentage' => 'decimal:2',
        ];
    }

    /**
     * @return list<string>
     */
    public function enabledPaymentModes(): array
    {
        $modes = [];
        if ($this->online_payment_enabled ?? true) {
            $modes[] = 'online';
        }
        if ($this->cash_payment_enabled ?? false) {
            $modes[] = 'cash';
        }

        return $modes;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
