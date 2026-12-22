<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentBroadcast extends Model
{
    public const TYPE_INFO = 'info';
    public const TYPE_UPDATE = 'update';
    public const TYPE_PROMO = 'promo';
    public const TYPE_URGENT = 'urgent';

    public const TYPES = [
        self::TYPE_INFO,
        self::TYPE_UPDATE,
        self::TYPE_PROMO,
        self::TYPE_URGENT,
    ];

    public const MODE_BANNER = 'banner';
    public const MODE_POPUP = 'popup';

    public const DISPLAY_MODES = [
        self::MODE_BANNER,
        self::MODE_POPUP,
    ];

    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_DEMO = 'demo';
    public const AUDIENCE_PAID = 'paid';
    public const AUDIENCE_SHOP = 'shop';

    public const AUDIENCES = [
        self::AUDIENCE_ALL,
        self::AUDIENCE_DEMO,
        self::AUDIENCE_PAID,
        self::AUDIENCE_SHOP,
    ];

    protected $fillable = [
        'title',
        'message',
        'type',
        'display_mode',
        'target_audience',
        'target_shop_id',
        'cta_label',
        'cta_url',
        'is_active',
        'starts_at',
        'expires_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function targetShop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'target_shop_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActiveWindow(Builder $query): Builder
    {
        $now = now();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($now): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now);
            });
    }

    public function matchesShop(Shop $shop, ?License $latestLicense = null): bool
    {
        return match ($this->target_audience) {
            self::AUDIENCE_ALL => true,
            self::AUDIENCE_SHOP => (int) $this->target_shop_id === (int) $shop->id,
            self::AUDIENCE_DEMO => $latestLicense !== null && $latestLicense->type === 'trial' && $latestLicense->isValidForUse(),
            self::AUDIENCE_PAID => $latestLicense !== null && $latestLicense->type !== 'trial' && $latestLicense->isValidForUse(),
            default => false,
        };
    }

    /**
     * Resolve the highest-priority active broadcast targeted to a given shop.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveForShop(Shop $shop): ?array
    {
        $candidates = self::activeWindow()
            ->latest('id')
            ->limit(25)
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $latestLicense = License::where('shop_id', $shop->id)->latest('id')->first();

        foreach ($candidates as $broadcast) {
            if ($broadcast->matchesShop($shop, $latestLicense)) {
                return $broadcast->toAgentPayload();
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAgentPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'title' => (string) $this->title,
            'message' => (string) $this->message,
            'type' => (string) $this->type,
            'display_mode' => (string) $this->display_mode,
            'cta_label' => $this->cta_label ? (string) $this->cta_label : null,
            'cta_url' => $this->cta_url ? (string) $this->cta_url : null,
        ];
    }
}
