<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Settlement extends Model
{
    public const STATUS_PROCESSED = 'settlement_processed';
    public const STATUS_RECONCILED = 'settlement_reconciled';
    public const STATUS_FAILED = 'settlement_failed';

    protected $fillable = [
        'shop_id',
        'merchant_account_id',
        'provider',
        'provider_settlement_id',
        'provider_account_id',
        'utr',
        'amount_paise',
        'fees_paise',
        'tax_paise',
        'net_amount_paise',
        'currency',
        'status',
        'settled_at',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'settled_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function merchantAccount(): BelongsTo
    {
        return $this->belongsTo(MerchantAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SettlementItem::class);
    }
}
