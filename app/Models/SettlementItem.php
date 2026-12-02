<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettlementItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'settlement_id',
        'payment_transfer_id',
        'provider_payment_id',
        'amount_paise',
        'fees_paise',
        'tax_paise',
        'net_amount_paise',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(PaymentTransfer::class, 'payment_transfer_id');
    }
}
