<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class LicensePlan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly',
        'price_quarterly',
        'price_half_yearly',
        'price_annual',
        'price_lifetime',
        'yearly_save_percent',
        'max_devices',
        'max_printers',
        'max_storage_mb',
        'max_monthly_orders',
        'features',
        'entitlements',
        'is_active',
        'is_demo',
        'is_popular',
        'demo_days',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_quarterly' => 'decimal:2',
            'price_half_yearly' => 'decimal:2',
            'price_annual' => 'decimal:2',
            'price_lifetime' => 'decimal:2',
            'yearly_save_percent' => 'integer',
            'features' => 'array',
            'entitlements' => 'array',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
            'is_popular' => 'boolean',
            'demo_days' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class, 'plan_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function effectiveEntitlements(): array
    {
        $defaults = match (strtolower((string) $this->slug)) {
            'starter' => [
                'max_staff' => 0,
                'max_branches' => 1,
                'allow_advanced_reports' => false,
                'allow_customer_history' => false,
                'priority_support' => false,
            ],
            'professional' => [
                'max_staff' => 3,
                'max_branches' => 1,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => false,
            ],
            'business' => [
                'max_staff' => 10,
                'max_branches' => 5,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => true,
            ],
            default => [
                'max_staff' => $this->is_demo ? 1 : 3,
                'max_branches' => 1,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => false,
            ],
        };

        return array_merge($defaults, is_array($this->entitlements) ? $this->entitlements : []);
    }

    public function priceForCycle(string $cycle): float
    {
        return (float) match ($cycle) {
            'quarterly' => $this->price_quarterly,
            'half_yearly' => $this->price_half_yearly,
            'annual' => $this->price_annual,
            'lifetime' => $this->price_lifetime,
            'trial' => 0,
            default => $this->price_monthly,
        };
    }

    public function resolvedDescription(): string
    {
        $desc = trim((string) ($this->description ?? ''));
        if (!$this->is_demo) {
            return $desc;
        }

        $days = max(1, (int) ($this->demo_days ?? 14));
        if ($desc === '') {
            return "{$days}-day free trial for newly registered shops to test QR printing & Windows Agent.";
        }

        return (string) preg_replace('/\b\d+\s*-?\s*days?\b/i', "{$days}-day", $desc, 1);
    }

    public static function hasDemoSchema(): bool
    {
        try {
            return Schema::hasColumn('license_plans', 'is_demo');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function activeDemoPlan(): ?self
    {
        if (!static::hasDemoSchema()) {
            return null;
        }

        return static::where('is_active', true)
            ->where('is_demo', true)
            ->orderBy('id')
            ->first();
    }

    public static function activePaidPlans()
    {
        $query = static::where('is_active', true);
        if (static::hasDemoSchema()) {
            $query->where('is_demo', false);
        }

        return $query->orderBy('price_monthly')->get();
    }

    public static function daysForCycle(string $cycle): int
    {
        return match ($cycle) {
            'trial' => 14,
            'quarterly' => 90,
            'half_yearly' => 180,
            'annual' => 365,
            'lifetime' => 3650,
            default => 30,
        };
    }
}
