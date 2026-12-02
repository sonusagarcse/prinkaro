<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayConfig extends Model
{
    protected $fillable = [
        'shop_id',
        'provider',
        'mode',
        'route_enabled',
        'auto_transfer_enabled',
        'commission_policy',
    ];

    protected function casts(): array
    {
        return [
            'route_enabled' => 'boolean',
            'auto_transfer_enabled' => 'boolean',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
