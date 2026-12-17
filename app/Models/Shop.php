<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Shop extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_PENDING = 'pending';

    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'mobile',
        'email',
        'address',
        'city',
        'district',
        'state',
        'pin_code',
        'gst_number',
        'logo_path',
        'qr_code_token',
        'qr_enabled',
        'qr_scans_count',
        'opening_hours',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'qr_enabled' => 'boolean',
            'opening_hours' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Shop $shop) {
            if (empty($shop->slug)) {
                $shop->slug = self::generateUniqueSlug($shop->name);
            }
            if (empty($shop->qr_code_token)) {
                $shop->qr_code_token = Str::random(32);
            }
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'shop';
        $slug = $base;
        $counter = 1;

        while (self::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(ShopStaff::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(ShopSetting::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }

    public function pricingRules(): HasMany
    {
        return $this->hasMany(PricingRule::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function printAgents(): HasMany
    {
        return $this->hasMany(PrintAgent::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function latestLicense(): HasOne
    {
        return $this->hasOne(License::class)->latestOfMany();
    }

    public function routingSettings(): HasOne
    {
        return $this->hasOne(PrinterRoutingSetting::class);
    }

    public function merchantAccount(): HasOne
    {
        return $this->hasOne(MerchantAccount::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function hasActiveMember(User $user): bool
    {
        if ((int) $this->owner_id === (int) $user->id) {
            return true;
        }

        return $this->staff()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();
    }

    public function getMemberRoleSlug(User $user): ?string
    {
        if ((int) $this->owner_id === (int) $user->id) {
            return Role::SHOP_OWNER;
        }

        $staff = $this->staff()
            ->with('role')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();

        return $staff?->role?->slug;
    }

    public function portalUrl(): string
    {
        return url('/shop/' . $this->slug);
    }

    public function onlineAgentsCount(int $staleSeconds = 20): int
    {
        return $this->printAgents()
            ->where('status', PrintAgent::STATUS_ONLINE)
            ->whereNotNull('last_heartbeat_at')
            ->where('last_heartbeat_at', '>=', now()->subSeconds($staleSeconds))
            ->count();
    }

    public function hasOnlineAgent(int $staleSeconds = 20): bool
    {
        return $this->onlineAgentsCount($staleSeconds) > 0;
    }

    public function isAgentOfflineForPrinting(int $staleSeconds = 20): bool
    {
        // Only enforce when the shop has at least one registered Print Agent.
        if (!$this->printAgents()->exists()) {
            return false;
        }

        return !$this->hasOnlineAgent($staleSeconds);
    }

    /**
     * Per-shop opening & closing schedule stored in opening_hours JSON column.
     *
     * @return array{schedule_enabled: bool, sunday_open: bool, open_time: string, close_time: string, closed_note: string, display: string}
     */
    public function getScheduleSettings(): array
    {
        $raw = is_array($this->opening_hours) ? $this->opening_hours : [];

        return [
            'schedule_enabled' => !empty($raw['schedule_enabled']),
            'sunday_open' => array_key_exists('sunday_open', $raw) ? (bool) $raw['sunday_open'] : true,
            'open_time' => (string) ($raw['open_time'] ?? '09:00'),
            'close_time' => (string) ($raw['close_time'] ?? '21:00'),
            'closed_note' => (string) ($raw['closed_note'] ?? 'Please visit again during our working hours.'),
            'display' => (string) ($raw['display'] ?? '09:00 AM - 09:00 PM'),
        ];
    }

    public function isCurrentlyClosed(?\Carbon\CarbonInterface $now = null): bool
    {
        $hours = $this->getScheduleSettings();
        if (!$hours['schedule_enabled']) {
            return false;
        }

        $istNow = ($now ?? now('Asia/Kolkata'))->copy()->setTimezone('Asia/Kolkata');
        if (!$hours['sunday_open'] && $istNow->isSunday()) {
            return true;
        }

        $openMins = self::timeToMinutes($hours['open_time']);
        $closeMins = self::timeToMinutes($hours['close_time']);
        if ($openMins === null || $closeMins === null || $openMins === $closeMins) {
            return false;
        }

        $currentMins = ((int) $istNow->format('H')) * 60 + (int) $istNow->format('i');

        if ($openMins < $closeMins) {
            $isOpen = $currentMins >= $openMins && $currentMins < $closeMins;
        } else {
            // Overnight schedule (e.g. 10:00 to 02:00)
            $isOpen = $currentMins >= $openMins || $currentMins < $closeMins;
        }

        return !$isOpen;
    }

    public static function formatTime12h(?string $hhmm): string
    {
        $val = trim((string) $hhmm);
        if (!preg_match('/^\d{1,2}:\d{2}$/', $val)) {
            return '—';
        }

        try {
            return \Carbon\Carbon::createFromFormat('H:i', $val)->format('h:i A');
        } catch (\Throwable) {
            return $val;
        }
    }

    private static function timeToMinutes(string $hhmm): ?int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($hhmm), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        if ($h < 0 || $h > 23 || $i < 0 || $i > 59) {
            return null;
        }

        return ($h * 60) + $i;
    }
}
