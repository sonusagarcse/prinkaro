<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MerchantAccount extends Model
{
    public const STATUS_ONBOARDING_PENDING = 'onboarding_pending';
    public const STATUS_KYC_PENDING = 'kyc_pending';
    public const STATUS_VERIFICATION_IN_PROGRESS = 'verification_in_progress';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'shop_id',
        'provider',
        'provider_account_id',
        'business_name',
        'owner_name',
        'mobile',
        'email',
        'business_type',
        'pan_encrypted',
        'pan_masked',
        'aadhaar_encrypted',
        'aadhaar_masked',
        'bank_account_last4',
        'bank_account_encrypted',
        'ifsc_code',
        'beneficiary_name',
        'documents_meta',
        'kyc_status',
        'commission_type',
        'commission_value_paise',
        'commission_percent_bps',
        'merchant_consent_accepted',
        'rejection_reason',
        'approved_at',
    ];

    protected $hidden = [
        'pan_encrypted',
        'aadhaar_encrypted',
        'bank_account_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'documents_meta' => 'array',
            'merchant_consent_accepted' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MerchantOnboardingLog::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(PaymentTransfer::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    public function isApprovedForRouting(): bool
    {
        return $this->kyc_status === self::STATUS_ACTIVE && !empty($this->provider_account_id);
    }
}
