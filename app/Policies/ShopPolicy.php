<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    public function view(User $user, Shop $shop): bool
    {
        return $user->belongsToShop($shop);
    }

    public function update(User $user, Shop $shop): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (int) $shop->owner_id === (int) $user->id
            || $shop->getMemberRoleSlug($user) === Role::SHOP_MANAGER;
    }

    public function manageStaff(User $user, Shop $shop): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (int) $shop->owner_id === (int) $user->id;
    }

    public function managePricing(User $user, Shop $shop): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $role = $shop->getMemberRoleSlug($user);
        return in_array($role, [Role::SHOP_OWNER, Role::SHOP_MANAGER], true);
    }
}
