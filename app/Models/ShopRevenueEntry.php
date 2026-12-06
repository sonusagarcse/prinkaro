<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopRevenueEntry extends Model
{
    public const EVENT_ONLINE_PRINT_AUTHORIZED = 'online_print_authorized';
    public const EVENT_CASH_RECEIVED_APPROVED = 'cash_received_and_approved';
    public const EVENT_REFUND = 'refund';
    public const EVENT_ADJUSTMENT = 'adjustment';

    protected $fillable = [
        'shop_id',
        'order_id',
        'payment_mode',
        'amount',
        'currency',
        'revenue_event',
        'reference_id',
        'parent_entry_id',
        'settlement_id',
        'recognized_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'recognized_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function parentEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_entry_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }
}
