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
    public function activeLicenseForShop(Shop $shop): ?License
    {
        return License::with('plan')
            ->where('shop_id', $shop->id)
            ->whereIn('status', [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ])
            ->latest('id')
            ->first();
    }

    /**
     * @return array{has_license: bool, license: ?License, devices_used: int, max_devices: int, printers_used: int, max_printers: int, storage_used_bytes: int, storage_used_mb: float, max_storage_mb: int, monthly_orders_used: int, max_monthly_orders: int}
     */
    public function getUsageSummary(Shop $shop): array
    {
        $license = $this->activeLicenseForShop($shop) ?? License::with('plan')->where('shop_id', $shop->id)->latest('id')->first();

        $devicesUsed = $license
            ? LicenseDevice::where('license_id', $license->id)->where('status', LicenseDevice::STATUS_ACTIVE)->count()
            : 0;
        $printersUsed = Printer::where('shop_id', $shop->id)->where('is_enabled', true)->count();
        $storageUsedBytes = (int) Document::where('shop_id', $shop->id)->sum('file_size_bytes');
        $monthlyOrdersUsed = $this->countBillableMonthlyOrders($shop);

        return [
            'has_license' => $license !== null,
            'license' => $license,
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

    public function countBillableMonthlyOrders(Shop $shop): int
    {
        return Order::where('shop_id', $shop->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->whereNotIn('status', ['cancelled', 'failed', 'refunded'])
            ->count();
    }

    public function assertCanEnablePrinter(Shop $shop): void
    {
        DB::transaction(function () use ($shop): void {
            $license = License::with('plan')
                ->where('shop_id', $shop->id)
                ->whereIn('status', [
                    License::STATUS_ACTIVE,
                    License::STATUS_PENDING_ACTIVATION,
                    License::STATUS_TRANSFER_PENDING_ACTIVATION,
                ])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$license || (int) $license->max_printers <= 0) {
                return;
            }

            $enabledCount = Printer::where('shop_id', $shop->id)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->count();

            if ($enabledCount >= (int) $license->max_printers) {
                throw ValidationException::withMessages([
                    'printer' => "Plan limit reached: your {$license->plan?->name} plan allows up to {$license->max_printers} enabled printer(s). Hide an existing printer or upgrade your plan.",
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

        $maxBytes = (int) $license->max_storage_mb * 1024 * 1024;
        $usedBytes = (int) Document::where('shop_id', $shop->id)->sum('file_size_bytes');
        $reservedBytes = (int) StorageReservation::where('shop_id', $shop->id)
            ->where('status', StorageReservation::STATUS_RESERVED)
            ->where('expires_at', '>', now())
            ->sum('reserved_bytes');

        if (($usedBytes + $reservedBytes + $incomingBytes) > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => "Shop storage quota exceeded ({$license->max_storage_mb} MB max on {$license->plan?->name} plan). Please clean up old documents or upgrade.",
            ]);
        }
    }

    /**
     * Atomically reserve storage bytes under DB row lock so simultaneous uploads cannot breach max_storage_mb.
     */
    public function reserveStorageBytes(Shop $shop, int $incomingBytes): ?StorageReservation
    {
        return DB::transaction(function () use ($shop, $incomingBytes): ?StorageReservation {
            // Reclaim stale expired reservations for this shop
            StorageReservation::where('shop_id', $shop->id)
                ->where('status', StorageReservation::STATUS_RESERVED)
                ->where('expires_at', '<=', now())
                ->update(['status' => StorageReservation::STATUS_EXPIRED]);

            $license = License::with('plan')
                ->where('shop_id', $shop->id)
                ->whereIn('status', [
                    License::STATUS_ACTIVE,
                    License::STATUS_PENDING_ACTIVATION,
                    License::STATUS_TRANSFER_PENDING_ACTIVATION,
                ])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$license || (int) $license->max_storage_mb <= 0) {
                return null;
            }

            $maxBytes = (int) $license->max_storage_mb * 1024 * 1024;
            $usedBytes = (int) Document::where('shop_id', $shop->id)->lockForUpdate()->sum('file_size_bytes');
            $reservedBytes = (int) StorageReservation::where('shop_id', $shop->id)
                ->where('status', StorageReservation::STATUS_RESERVED)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->sum('reserved_bytes');

            if (($usedBytes + $reservedBytes + $incomingBytes) > $maxBytes) {
                throw ValidationException::withMessages([
                    'file' => "Shop storage quota exceeded ({$license->max_storage_mb} MB max on {$license->plan?->name} plan). Please clean up old documents or upgrade.",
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

        $monthlyOrders = $this->countBillableMonthlyOrders($shop);
        if ($monthlyOrders >= (int) $license->max_monthly_orders) {
            throw ValidationException::withMessages([
                'order' => "Monthly order limit reached ({$license->max_monthly_orders} orders/month on {$license->plan?->name} plan). Please upgrade your plan.",
            ]);
        }
    }

    /**
     * Concurrency-safe atomic monthly order reservation inside an active order-creation DB::transaction().
     */
    public function reserveMonthlyOrderSlot(Shop $shop): void
    {
        $license = License::with('plan')
            ->where('shop_id', $shop->id)
            ->whereIn('status', [
                License::STATUS_ACTIVE,
                License::STATUS_PENDING_ACTIVATION,
                License::STATUS_TRANSFER_PENDING_ACTIVATION,
            ])
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if (!$license || (int) $license->max_monthly_orders <= 0) {
            return;
        }

        $yearMonth = now()->format('Y-m');
        $usage = QuotaUsageMonthly::where('shop_id', $shop->id)
            ->where('year_month', $yearMonth)
            ->lockForUpdate()
            ->first();

        if (!$usage) {
            // Seed baseline accurately from live count under lock
            $actual = $this->countBillableMonthlyOrders($shop);
            $usage = QuotaUsageMonthly::firstOrCreate(
                ['shop_id' => $shop->id, 'year_month' => $yearMonth],
                ['orders_count' => $actual, 'bytes_used' => 0]
            );
            $usage = QuotaUsageMonthly::where('id', $usage->id)->lockForUpdate()->first();
        } else {
            // Keep monotonic counter synced with non-cancelled live count
            $actual = $this->countBillableMonthlyOrders($shop);
            if ($actual > $usage->orders_count) {
                $usage->update(['orders_count' => $actual]);
            }
        }

        if ((int) $usage->orders_count >= (int) $license->max_monthly_orders) {
            throw ValidationException::withMessages([
                'order' => "Monthly order limit reached ({$license->max_monthly_orders} orders/month on {$license->plan?->name} plan). Please upgrade your plan.",
            ]);
        }

        $usage->increment('orders_count');
    }

    public function releaseMonthlyOrderSlot(Shop $shop): void
    {
        $yearMonth = now()->format('Y-m');
        $usage = QuotaUsageMonthly::where('shop_id', $shop->id)
            ->where('year_month', $yearMonth)
            ->lockForUpdate()
            ->first();

        if ($usage && $usage->orders_count > 0) {
            $usage->decrement('orders_count');
        }
    }
}
