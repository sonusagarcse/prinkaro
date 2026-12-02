<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransfer extends Model
{
    public const STATUS_CREATED = 'transfer_created';
    public const STATUS_PENDING = 'transfer_pending';
    public const STATUS_PROCESSED = 'transfer_processed';
    public const STATUS_FAILED = 'transfer_failed';
    public const STATUS_REVERSED = 'transfer_reversed';

    protected $fillable = [
        'shop_id',
        'payment_id',
        'merchant_account_id',
        'provider',
        'provider_payment_id',
        'provider_transfer_id',
        'provider_account_id',
        'amount_paise',
        'commission_paise',
        'fees_paise',
        'tax_paise',
        'net_amount_paise',
        'currency',
        'status',
        'failure_reason',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function merchantAccount(): BelongsTo
    {
        return $this->belongsTo(MerchantAccount::class);
    }
}
