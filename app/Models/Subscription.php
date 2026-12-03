<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_PENDING = 'pending';

    protected $fillable = [
        'shop_id',
        'plan_id',
        'plan_version',
        'entitlements_snapshot',
        'billing_cycle',
        'amount',
        'status',
        'starts_at',
        'ends_at',
        'auto_renew',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'entitlements_snapshot' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_renew' => 'boolean',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LicensePlan::class, 'plan_id');
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }
}
