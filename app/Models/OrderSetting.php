<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderSetting extends Model
{
    protected $fillable = [
        'order_item_id',
        'paper_size',
        'print_mode',
        'print_side',
        'page_range',
        'orientation',
        'scaling',
        'copies',
    ];

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
