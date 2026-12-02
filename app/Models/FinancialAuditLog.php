<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'shop_id',
        'actor_id',
        'event',
        'entity_type',
        'entity_id',
        'amount_paise',
        'metadata',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function record(
        string $event,
        ?int $shopId = null,
        ?int $actorId = null,
        ?Model $entity = null,
        ?int $amountPaise = null,
        ?array $metadata = null
    ): self {
        return self::create([
            'shop_id' => $shopId,
            'actor_id' => $actorId,
            'event' => $event,
            'entity_type' => $entity ? $entity::class : null,
            'entity_id' => $entity?->getKey(),
            'amount_paise' => $amountPaise,
            'metadata' => $metadata,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
