<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_id',
        'actor_role',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(
        string $event,
        ?User $actor = null,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): self {
        $req = $request ?? request();

        return self::create([
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role?->slug,
            'event' => $event,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Configured audit log retention window in days (admin-controlled, default 2 days).
     */
    public static function retentionDays(): int
    {
        return max(1, (int) SystemSetting::getValue('audit_log_retention_days', 2));
    }

    /**
     * Delete audit log entries older than the given retention window in days.
     */
    public static function pruneOlderThanDays(?int $days = null): int
    {
        $retentionDays = max(1, $days ?? self::retentionDays());

        return self::whereNotNull('created_at')
            ->where('created_at', '<', now()->subDays($retentionDays))
            ->delete();
    }
}
