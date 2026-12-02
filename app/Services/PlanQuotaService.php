<?php

namespace App\Services;

use App\Models\Document;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Order;
use App\Models\Printer;
use App\Models\Shop;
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
        $monthlyOrdersUsed = Order::where('shop_id', $shop->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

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

    public function assertCanEnablePrinter(Shop $shop): void
    {
        $license = $this->activeLicenseForShop($shop);
        if (!$license || (int) $license->max_printers <= 0) {
            return;
        }

        $enabledCount = Printer::where('shop_id', $shop->id)->where('is_enabled', true)->count();
        if ($enabledCount >= (int) $license->max_printers) {
            throw ValidationException::withMessages([
                'printer' => "Plan limit reached: your {$license->plan?->name} plan allows up to {$license->max_printers} enabled printer(s). Hide an existing printer or upgrade your plan.",
            ]);
        }
    }

    public function assertCanStoreBytes(Shop $shop, int $incomingBytes): void
    {
        $license = $this->activeLicenseForShop($shop);
        if (!$license || (int) $license->max_storage_mb <= 0) {
            return;
        }

        $maxBytes = (int) $license->max_storage_mb * 1024 * 1024;
        $usedBytes = (int) Document::where('shop_id', $shop->id)->sum('file_size_bytes');

        if (($usedBytes + $incomingBytes) > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => "Shop storage quota exceeded ({$license->max_storage_mb} MB max on {$license->plan?->name} plan). Please clean up old documents or upgrade.",
            ]);
        }
    }

    public function assertCanCreateOrder(Shop $shop): void
    {
        $license = $this->activeLicenseForShop($shop);
        if (!$license || (int) $license->max_monthly_orders <= 0) {
            return;
        }

        $monthlyOrders = Order::where('shop_id', $shop->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        if ($monthlyOrders >= (int) $license->max_monthly_orders) {
            throw ValidationException::withMessages([
                'order' => "Monthly order limit reached ({$license->max_monthly_orders} orders/month on {$license->plan?->name} plan). Please upgrade your plan.",
            ]);
        }
    }
}
