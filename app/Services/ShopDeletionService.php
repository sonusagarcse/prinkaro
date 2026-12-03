<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\FinancialAuditLog;
use App\Models\LicenseTransferRequest;
use App\Models\PlatformRevenue;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ShopDeletionService
{
    /**
     * Permanently delete a shop and its operational data (orders, printers, agents, licenses/keys, documents),
     * while preserving shop revenue analytics, platform revenue, subscription payments, and financial audit logs.
     *
     * @return array{shop_id: int, shop_name: string, preserved_revenue_entries: int, preserved_platform_revenue_rows: int}
     */
    public function permanentlyDeleteShop(Shop $shop, User $actor, string $reason, ?Request $request = null): array
    {
        $docPaths = Document::withTrashed()
            ->where('shop_id', $shop->id)
            ->pluck('stored_path')
            ->filter()
            ->values()
            ->all();

        $transferDocPaths = LicenseTransferRequest::where('shop_id', $shop->id)
            ->pluck('supporting_document_path')
            ->filter()
            ->values()
            ->all();

        $allFilePaths = array_values(array_unique(array_merge($docPaths, $transferDocPaths)));

        $summary = DB::transaction(function () use ($shop, $actor, $reason, $request) {
            /** @var Shop $lockedShop */
            $lockedShop = Shop::withTrashed()->lockForUpdate()->findOrFail($shop->id);

            $shopId = (int) $lockedShop->id;
            $shopName = (string) $lockedShop->name;
            $shopSlug = (string) $lockedShop->slug;
            $ownerEmail = $lockedShop->owner?->email;

            // 1. Preserve shop revenue analytics & platform subscription payments with archived shop metadata
            $revCount = ShopRevenueEntry::where('shop_id', $shopId)->update([
                'archived_shop_id' => $shopId,
                'archived_shop_name' => $shopName,
            ]);

            SubscriptionPayment::where('shop_id', $shopId)->update([
                'archived_shop_id' => $shopId,
                'archived_shop_name' => $shopName,
            ]);

            $platformRevCount = PlatformRevenue::where('shop_id', $shopId)->count();

            // 2. Detach any users currently pointing to this shop
            User::where('current_shop_id', $shopId)->update(['current_shop_id' => null]);

            // 3. Record immutable audit logs before deleting shop row
            AuditLog::record('admin.shop.permanently_deleted', $actor, null, [
                'shop_id' => $shopId,
                'shop_name' => $shopName,
                'shop_slug' => $shopSlug,
                'owner_email' => $ownerEmail,
            ], [
                'reason' => $reason,
                'preserved_revenue_entries' => $revCount,
                'preserved_platform_revenue_rows' => $platformRevCount,
            ], $request);

            FinancialAuditLog::record('admin.shop.permanently_deleted', $shopId, $actor->id, null, null, [
                'shop_name' => $shopName,
                'shop_slug' => $shopSlug,
                'reason' => $reason,
                'preserved_revenue_entries' => $revCount,
                'preserved_platform_revenue_rows' => $platformRevCount,
            ]);

            // 4. Permanently delete shop (cascades orders, print_jobs, printers, agents, licenses/keys, documents, staff, customers, etc.;
            //    nullifies shop_id/order_id on preserved revenue/financial tables)
            $lockedShop->forceDelete();

            return [
                'shop_id' => $shopId,
                'shop_name' => $shopName,
                'preserved_revenue_entries' => $revCount,
                'preserved_platform_revenue_rows' => $platformRevCount,
            ];
        });

        foreach ($allFilePaths as $path) {
            if (is_string($path) && $path !== '' && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        return $summary;
    }
}
