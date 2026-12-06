<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role_id',
        'current_shop_id',
        'is_active',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function currentShop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'current_shop_id');
    }

    public function ownedShops(): HasMany
    {
        return $this->hasMany(Shop::class, 'owner_id');
    }

    public function staffMemberships(): HasMany
    {
        return $this->hasMany(ShopStaff::class);
    }

    public function accessibleShops(): Collection
    {
        $owned = $this->ownedShops()->get();
        $staffShopIds = $this->staffMemberships()->where('is_active', true)->pluck('shop_id');
        $staffShops = Shop::whereIn('id', $staffShopIds)->get();

        return $owned->merge($staffShops)->unique('id')->values();
    }

    public function belongsToShop(Shop $shop): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $shop->hasActiveMember($this);
    }

    public function hasRole(string $roleSlug): bool
    {
        return $this->role?->slug === $roleSlug;
    }

    /**
     * @param  array<int, string>  $roleSlugs
     */
    public function hasAnyRole(array $roleSlugs): bool
    {
        return $this->role !== null && in_array($this->role->slug, $roleSlugs, true);
    }

    public function hasPermission(string $permissionSlug): bool
    {
        if (!$this->role) {
            return false;
        }

        if ($this->role->slug === Role::SUPER_ADMIN) {
            return true;
        }

        return $this->role->permissions()->where('slug', $permissionSlug)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function displayName(): string
    {
        return $this->name === 'PrintKaro Super Admin' ? 'Super Admin' : (string) $this->name;
    }

    public function isShopMember(): bool
    {
        return $this->hasAnyRole([
            Role::SHOP_OWNER,
            Role::SHOP_MANAGER,
            Role::SHOP_OPERATOR,
        ]);
    }

    public function dashboardRoute(): string
    {
        return match ($this->role?->slug) {
            Role::SUPER_ADMIN => route('admin.dashboard'),
            Role::SHOP_OWNER, Role::SHOP_MANAGER, Role::SHOP_OPERATOR => route('shop.dashboard'),
            default => route('customer.dashboard'),
        };
    }
}
