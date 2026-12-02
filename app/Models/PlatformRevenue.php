<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformRevenue extends Model
{
    public $timestamps = false;

    protected $table = 'platform_revenue';

    protected $fillable = [
        'shop_id',
        'source_type',
        'reference_id',
        'amount_paise',
        'currency',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }
}
