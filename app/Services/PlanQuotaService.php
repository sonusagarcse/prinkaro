<?php

namespace App\Services;

use App\Models\Document;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Order;
use App\Models\Printer;
use App\Models\QuotaUsageMonthly;
use App\Models\Shop;
use App\Models\StorageReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlanQuotaService
{
    /**
     * Resolve the owner's primary (oldest) shop used as the Main Account for billing & shared branch licenses.
     */
    public function mainShopForOwner(Shop $shop): Shop
    {
        if (!$shop->owner_id) {
            return $shop;
        }

        return Shop::where('owner_id', $shop->owner_id)
            ->orderBy('id')
            ->first() ?? $shop;
    }

    public function isBranchShop(Shop $shop): bool
    {
        return (int) $this->mainShopForOwner($shop)->id !== (int) $shop->id;
    }

    public function activeLicenseForShop(Shop $shop): ?License
    {
        $direct = License::with('plan')
            ->where('shop_id', $shop->id)
            ->whereIn('status', [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ])
            ->latest('id')
            ->first();

        if ($direct) {
            return $direct;
        }

        $mainShop = $this->mainShopForOwner($shop);
        if ((int) $mainShop->id === (int) $shop->id) {
            return null;
        }

        return License::with('plan')
            ->where('shop_id', $mainShop->id)
            ->whereIn('status', [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ])
            ->latest('id')
            ->first();
    }

    /**
     * Resolve the latest display/status license for a shop (own active -> inherited main active -> own latest -> main latest).
     */
    public function effectiveLatestLicenseForShop(Shop $shop): ?License
    {
        $active = $this->activeLicenseForShop($shop);
        if ($active) {
            return $active;
        }

        $ownLatest = License::with('plan')
            ->where('shop_id', $shop->id)
            ->latest('id')
            ->first();
        if ($ownLatest) {
            return $ownLatest;
        }

        $mainShop = $this->mainShopForOwner($shop);
        if ((int) $mainShop->id === (int) $shop->id) {
            return null;
        }

        return License::with('plan')
            ->where('shop_id', $mainShop->id)
            ->latest('id')
            ->first();
    }

    /**
     * Block customer portal ordering / printing when the shop's license (or inherited main-shop license) is suspended, revoked, or expired.
     */
    public function assertShopLicenseAllowsOrders(Shop $shop): void
    {
        $activeLicense = $this->activeLicenseForShop($shop);
        if ($activeLicense && $activeLicense->isValidForUse()) {
            return;
        }

        $latestLicense = $this->effectiveLatestLicenseForShop($shop);
        if (!$latestLicense) {
            return;
        }

        $prefix = $this->isBranchShop($shop) ? 'Your Main Shop license ' : 'This shop license ';
        $message = match ($latestLicense->status) {
            License::STATUS_SUSPENDED => "{$prefix}is currently suspended. New print orders are blocked.",
            License::STATUS_REVOKED => "{$prefix}has been revoked. New print orders are blocked.",
            default => "{$prefix}has expired or is inactive. Please renew from the Main Shop account.",
        };

        throw ValidationException::withMessages([
            'license' => $message,
        ]);
    }

    /**
     * Return all shop IDs sharing the same owner license pool (Main Shop + all Branch Shops).
     * If a shop holds its own direct license separate from Main Shop, returns only [$shop->id].
     *
     * @return array<int, int>
     */
    public function pooledShopIdsForShop(Shop $shop, ?License $license = null): array
    {
        $license ??= $this->effectiveLatestLicenseForShop($shop);
        if (!$license || !$shop->owner_id) {
            return [(int) $shop->id];
        }

        $mainShop = $this->mainShopForOwner($shop);
        $isLinkedBranchLicense = $license->subscription_id === null && (int) $license->shop_id !== (int) $mainShop->id;
        if ((int) $license->shop_id === (int) $mainShop->id || $isLinkedBranchLicense) {
            $ids = Shop::where('owner_id', $shop->owner_id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            return !empty($ids) ? $ids : [(int) $shop->id];
        }

        return [(int) $shop->id];
    }

    /**
     * Resolve the shop_id owning the shared monthly order counter row.
     */
    private function pooledBucketShopId(Shop $shop, License $license): int
    {
        $mainShop = $this->mainShopForOwner($shop);
        if ($license->subscription_id === null && (int) $license->shop_id !== (int) $mainShop->id) {
            return (int) $mainShop->id;
        }
        return (int) $license->shop_id;
    }

    /**
     * @return array{has_license: bool, license: ?License, is_pooled: bool, pooled_shops_count: int, devices_used: int, max_devices: int, printers_used: int, max_printers: int, storage_used_bytes: int, storage_used_mb: float, max_storage_mb: int, monthly_orders_used: int, max_monthly_orders: int}
     */
    public function getUsageSummary(Shop $shop): array
    {
        $license = $this->effectiveLatestLicenseForShop($shop);
        $pooledIds = $this->pooledShopIdsForShop($shop, $license);
        $pooledLicenseIds = $license
            ? License::whereIn('shop_id', $pooledIds)->pluck('id')->push($license->id)->unique()->all()
            : [];

        $devicesUsed = !empty($pooledLicenseIds)
            ? LicenseDevice::whereIn('license_id', $pooledLicenseIds)->where('status', LicenseDevice::STATUS_ACTIVE)->count()
            : 0;
        $printersUsed = Printer::whereIn('shop_id', $pooledIds)->where('is_enabled', true)->count();
        $storageUsedBytes = (int) Document::whereIn('shop_id', $pooledIds)
            ->where('status', '!=', 'deleted')
            ->sum('file_size_bytes');
        $monthlyOrdersUsed = $this->countBillableMonthlyOrders($shop, $license);

        return [
            'has_license' => $license !== null,
            'license' => $license,
            'is_pooled' => count($pooledIds) > 1,
            'pooled_shops_count' => count($pooledIds),
            'devices_used' => $devicesUsed,
            'max_devices' => (int) ($license?->max_devices ?? 0),
            'printers_used' => $printersUsed,
            'max_printers' => (int) ($license?->max_printers ?? 0),
            'storage_used_bytes' => $storageUsedBytes,
            'storage_used_mb' => round($storageUsedBytes / (1024 * 1024), 2),
            'max_storage_mb' => (int) ($license?->max_storage_mb ?? 0),
            'monthly_orders_used' => $monthlyOrdersUsed,
            'max_monthly_orders' => (int) ($license?->max_monthly_orders ?? 0),
        ];
    }

    public function countBillableMonthlyOrders(Shop $shop, ?License $license = null): int
    {
        $pooledIds = $this->pooledShopIdsForShop($shop, $license);
        return Order::whereIn('shop_id', $pooledIds)
            ->where('created_at', '>=', now()->startOfMonth())
            ->whereNotIn('status', ['cancelled', 'failed', 'refunded'])
            ->count();
    }

    public function assertCanEnablePrinter(Shop $shop): void
    {
        DB::transaction(function () use ($shop): void {
            $activeLicense = $this->activeLicenseForShop($shop);
            if (!$activeLicense) {
                return;
            }
            $license = License::with('plan')->where('id', $activeLicense->id)->lockForUpdate()->first();
            if (!$license || (int) $license->max_printers <= 0) {
                return;
            }

            $pooledIds = $this->pooledShopIdsForShop($shop, $license);
            $enabledCount = Printer::whereIn('shop_id', $pooledIds)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->count();

            if ($enabledCount >= (int) $license->max_printers) {
                $scopeLabel = count($pooledIds) > 1 ? ' across your Main Shop and branches' : '';
                throw ValidationException::withMessages([
                    'printer' => "Plan limit reached: your {$license->plan?->name} plan allows up to {$license->max_printers} enabled printer(s){$scopeLabel}. Hide an existing printer or upgrade your plan.",
                ]);
            }
        });
    }

    public function assertCanStoreBytes(Shop $shop, int $incomingBytes): void
    {
        $license = $this->activeLicenseForShop($shop);
        if (!$license || (int) $license->max_storage_mb <= 0) {
            return;
        }

        $pooledIds = $this->pooledShopIdsForShop($shop, $license);
        $maxBytes = (int) $license->max_storage_mb * 1024 * 1024;
        $usedBytes = (int) Document::whereIn('shop_id', $pooledIds)
            ->where('status', '!=', 'deleted')
            ->sum('file_size_bytes');
        $reservedBytes = (int) StorageReservation::whereIn('shop_id', $pooledIds)
            ->where('status', StorageReservation::STATUS_RESERVED)
            ->where('expires_at', '>', now())
            ->sum('reserved_bytes');

        if (($usedBytes + $reservedBytes + $incomingBytes) > $maxBytes) {
            $scopeLabel = count($pooledIds) > 1 ? 'shared across your branches' : 'on your plan';
            throw ValidationException::withMessages([
                'file' => "Shop storage quota exceeded ({$license->max_storage_mb} MB max {$scopeLabel} on {$license->plan?->name} plan). Please clean up old documents or upgrade.",
            ]);
        }
    }

    /**
     * Atomically reserve storage bytes under DB row lock so simultaneous uploads across Main + branches cannot breach max_storage_mb.
     */
    public function reserveStorageBytes(Shop $shop, int $incomingBytes): ?StorageReservation
    {
        return DB::transaction(function () use ($shop, $incomingBytes): ?StorageReservation {
            $activeLicense = $this->activeLicenseForShop($shop);
            if (!$activeLicense) {
                return null;
            }
            $license = License::with('plan')->where('id', $activeLicense->id)->lockForUpdate()->first();
            if (!$license || (int) $license->max_storage_mb <= 0) {
                return null;
            }

            $pooledIds = $this->pooledShopIdsForShop($shop, $license);

            // Reclaim stale expired reservations across the shared license pool
            StorageReservation::whereIn('shop_id', $pooledIds)
                ->where('status', StorageReservation::STATUS_RESERVED)
                ->where('expires_at', '<=', now())
                ->update(['status' => StorageReservation::STATUS_EXPIRED]);

            $maxBytes = (int) $license->max_storage_mb * 1024 * 1024;
            $usedBytes = (int) Document::whereIn('shop_id', $pooledIds)
                ->where('status', '!=', 'deleted')
                ->lockForUpdate()
                ->sum('file_size_bytes');
            $reservedBytes = (int) StorageReservation::whereIn('shop_id', $pooledIds)
                ->where('status', StorageReservation::STATUS_RESERVED)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->sum('reserved_bytes');

            if (($usedBytes + $reservedBytes + $incomingBytes) > $maxBytes) {
                $reclaimed = 0;
                $docService = app(DocumentService::class);
                foreach (Shop::whereIn('id', $pooledIds)->get() as $pooledShop) {
                    $reclaimed += $docService->reclaimExpiredForShop($pooledShop);
                }
                if ($reclaimed > 0) {
                    $usedBytes = (int) Document::whereIn('shop_id', $pooledIds)
                        ->where('status', '!=', 'deleted')
                        ->lockForUpdate()
                        ->sum('file_size_bytes');
                }
            }

            if (($usedBytes + $reservedBytes + $incomingBytes) > $maxBytes) {
                $scopeLabel = count($pooledIds) > 1 ? 'shared across your branches' : 'max';
                throw ValidationException::withMessages([
                    'file' => "Shop storage quota exceeded ({$license->max_storage_mb} MB {$scopeLabel} on {$license->plan?->name} plan). Please clean up old documents or upgrade.",
                ]);
            }

            return StorageReservation::create([
                'reservation_uuid' => 'SRES-' . strtoupper(Str::random(12)),
                'shop_id' => $shop->id,
                'reserved_bytes' => max(0, $incomingBytes),
                'status' => StorageReservation::STATUS_RESERVED,
                'expires_at' => now()->addMinutes((int) config('license.storage_reservation_ttl_minutes', 15)),
            ]);
        });
    }

    public function commitStorageReservation(?StorageReservation $reservation, int $actualBytes): void
    {
        if (!$reservation) {
            return;
        }

        $reservation->update([
            'committed_bytes' => max(0, $actualBytes),
            'status' => StorageReservation::STATUS_COMMITTED,
        ]);
    }

    public function releaseStorageReservation(?StorageReservation $reservation): void
    {
        if (!$reservation || $reservation->status !== StorageReservation::STATUS_RESERVED) {
            return;
        }

        $reservation->update([
            'status' => StorageReservation::STATUS_RELEASED,
        ]);
    }

    public function assertCanCreateOrder(Shop $shop): void
    {
        $license = $this->activeLicenseForShop($shop);
        if (!$license || (int) $license->max_monthly_orders <= 0) {
            return;
        }

        $monthlyOrders = $this->countBillableMonthlyOrders($shop, $license);
        if ($monthlyOrders >= (int) $license->max_monthly_orders) {
            throw ValidationException::withMessages([
                'order' => "Monthly order limit reached ({$license->max_monthly_orders} orders/month on {$license->plan?->name} plan). Please upgrade your plan.",
            ]);
        }
    }

    /**
     * Concurrency-safe atomic monthly order reservation inside an active order-creation DB::transaction().
     * For shared branch plans, tracks the shared pool on the license-owning Main Shop's counter row.
     */
    public function reserveMonthlyOrderSlot(Shop $shop): void
    {
        $activeLicense = $this->activeLicenseForShop($shop);
        if (!$activeLicense) {
            return;
        }
        $license = License::with('plan')->where('id', $activeLicense->id)->lockForUpdate()->first();
        if (!$license || (int) $license->max_monthly_orders <= 0) {
            return;
        }

        $bucketShopId = $this->pooledBucketShopId($shop, $license);
        $yearMonth = now()->format('Y-m');
        $usage = QuotaUsageMonthly::where('shop_id', $bucketShopId)
            ->where('year_month', $yearMonth)
            ->lockForUpdate()
            ->first();

        if (!$usage) {
            $actual = $this->countBillableMonthlyOrders($shop, $license);
            $usage = QuotaUsageMonthly::firstOrCreate(
                ['shop_id' => $bucketShopId, 'year_month' => $yearMonth],
                ['orders_count' => $actual, 'bytes_used' => 0]
            );
            $usage = QuotaUsageMonthly::where('id', $usage->id)->lockForUpdate()->first();
        } else {
            $actual = $this->countBillableMonthlyOrders($shop, $license);
            if ($actual > $usage->orders_count) {
                $usage->update(['orders_count' => $actual]);
            }
        }

        if ((int) $usage->orders_count >= (int) $license->max_monthly_orders) {
            throw ValidationException::withMessages([
                'order' => "Monthly order limit reached ({$license->max_monthly_orders} orders/month shared on {$license->plan?->name} plan). Please upgrade your plan.",
            ]);
        }

        $usage->increment('orders_count');
    }

    public function releaseMonthlyOrderSlot(Shop $shop): void
    {
        $license = $this->activeLicenseForShop($shop);
        $bucketShopId = $license ? $this->pooledBucketShopId($shop, $license) : (int) $shop->id;
        $yearMonth = now()->format('Y-m');
        $usage = QuotaUsageMonthly::where('shop_id', $bucketShopId)
            ->where('year_month', $yearMonth)
            ->lockForUpdate()
            ->first();

        if ($usage && $usage->orders_count > 0) {
            $usage->decrement('orders_count');
        }
    }

    /**
     * Resolve feature entitlements for a shop, preserving permissive defaults when unlicensed or legacy.
     *
     * @return array{max_staff: int, max_branches: int, allow_advanced_reports: bool, allow_customer_history: bool, priority_support: bool}
     */
    public function entitlementsFor(Shop $shop): array
    {
        $legacyDefaults = [
            'max_staff' => 10,
            'max_branches' => 5,
            'allow_advanced_reports' => true,
            'allow_customer_history' => true,
            'priority_support' => false,
        ];

        $license = $this->activeLicenseForShop($shop);
        if (!$license || !is_array($license->entitlements_snapshot)) {
            return $legacyDefaults;
        }

        return [
            'max_staff' => (int) ($license->entitlements_snapshot['max_staff'] ?? 10),
            'max_branches' => max(1, (int) ($license->entitlements_snapshot['max_branches'] ?? 5)),
            'allow_advanced_reports' => (bool) ($license->entitlements_snapshot['allow_advanced_reports'] ?? true),
            'allow_customer_history' => (bool) ($license->entitlements_snapshot['allow_customer_history'] ?? true),
            'priority_support' => (bool) ($license->entitlements_snapshot['priority_support'] ?? false),
        ];
    }

    public function hasFeature(Shop $shop, string $key): bool
    {
        return (bool) ($this->entitlementsFor($shop)[$key] ?? false);
    }

    public function maxStaffFor(Shop $shop): int
    {
        return (int) $this->entitlementsFor($shop)['max_staff'];
    }

    public function assertCanAddStaff(Shop $shop): void
    {
        $maxStaff = $this->maxStaffFor($shop);
        $pooledIds = $this->pooledShopIdsForShop($shop);
        $currentCount = \App\Models\ShopStaff::whereIn('shop_id', $pooledIds)
            ->distinct('user_id')
            ->count('user_id');

        if ($maxStaff === 0) {
            throw ValidationException::withMessages([
                'staff' => 'Your current plan does not include Staff Accounts. Please upgrade to Professional or Business.',
            ]);
        }

        if ($currentCount >= $maxStaff) {
            $scopeLabel = count($pooledIds) > 1 ? ' across your Main Shop and branches' : '';
            throw ValidationException::withMessages([
                'staff' => "Staff limit reached ({$maxStaff} max{$scopeLabel} on your current plan). Upgrade your plan to add more staff.",
            ]);
        }
    }

    /**
     * @return array{used: int, max: int, can_create: bool, has_explicit_limit: bool}
     */
    public function branchQuotaFor(\App\Models\User $user): array
    {
        $existingShops = Shop::where('owner_id', $user->id)->get();
        $used = $existingShops->count();
        if ($used === 0) {
            return ['used' => 0, 'max' => 1, 'can_create' => true, 'has_explicit_limit' => false];
        }

        $maxBranches = 1;
        $hasAnyExplicitLicense = false;
        foreach ($existingShops as $shop) {
            $license = $this->activeLicenseForShop($shop);
            if ($license && is_array($license->entitlements_snapshot)) {
                $hasAnyExplicitLicense = true;
                $maxBranches = max($maxBranches, (int) ($license->entitlements_snapshot['max_branches'] ?? 1));
            }
        }

        return [
            'used' => $used,
            'max' => $maxBranches,
            'can_create' => !$hasAnyExplicitLicense || $used < $maxBranches,
            'has_explicit_limit' => $hasAnyExplicitLicense,
        ];
    }

    public function assertCanCreateBranch(\App\Models\User $user): void
    {
        $quota = $this->branchQuotaFor($user);
        if (!$quota['can_create']) {
            throw ValidationException::withMessages([
                'name' => "Branch limit reached ({$quota['max']} shop max on your current plan). Upgrade to Business to manage multiple branches.",
            ]);
        }
    }
}
