<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotaUsageMonthly extends Model
{
    protected $table = 'quota_usage_monthly';

    protected $fillable = [
        'shop_id',
        'year_month',
        'orders_count',
        'bytes_used',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
