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
}
