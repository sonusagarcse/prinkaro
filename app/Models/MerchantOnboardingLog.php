<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantOnboardingLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'merchant_account_id',
        'status',
        'message',
        'provider_payload',
        'actor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'provider_payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function merchantAccount(): BelongsTo
    {
        return $this->belongsTo(MerchantAccount::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
