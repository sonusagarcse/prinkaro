<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\Subscription;
use App\Services\RevenueLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShopDashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        $shop->loadCount([
            'staff' => fn ($q) => $q->where('is_active', true),
            'customers',
        ]);

        $revenueSummary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $todaySales = $revenueSummary['today_total_revenue'];

        $todayOrders = Order::where('shop_id', $shop->id)
            ->whereDate('created_at', today())
            ->count();

        $pendingCashCount = Order::where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->count();

        $queuedJobs = PrintJob::where('shop_id', $shop->id)
            ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_PRINTING])
            ->count();

        $completedJobs = PrintJob::where('shop_id', $shop->id)
            ->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])
            ->count();

        $failedJobs = PrintJob::where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_FAILED)
            ->count();

        $activePrinters = $shop->printers()->where('is_enabled', true)->count();
        $onlineAgents = $shop->printAgents()->where('status', PrintAgent::STATUS_ONLINE)->count();
        $license = License::with('plan')->where('shop_id', $shop->id)->latest()->first();

        $canManageLicense = Gate::allows('manageStaff', $shop);
        $licenseKeyPlain = null;
        if ($license && $license->isValidForUse() && $canManageLicense) {
            $licenseKeyPlain = $license->decryptPlainKey();
            if ($licenseKeyPlain !== null) {
                AuditLog::record('license.key_viewed', $request->user(), $license, null, [
                    'surface' => 'shop.dashboard',
                    'shop_id' => $shop->id,
                ], $request);
            }
        }

        $hasPriorTrial = Subscription::where('shop_id', $shop->id)
            ->where('billing_cycle', 'trial')
            ->exists();
        $availableDemoPlan = (!$license && !$hasPriorTrial)
            ? LicensePlan::activeDemoPlan()
            : null;

        $revMode = (string) $request->query('rev_mode', 'all');
        $tz = $revenueSummary['timezone'];
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        $revenueEntries = ShopRevenueEntry::with(['order.customer', 'order.printJobs'])
            ->where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->when(in_array($revMode, [Order::MODE_ONLINE, Order::MODE_CASH], true), fn ($q) => $q->where('payment_mode', $revMode))
            ->latest('recognized_at')
            ->paginate(10, ['*'], 'rev_page')
            ->withQueryString();

        $accessibleShops = $request->user()->accessibleShops();

        return view('shop.dashboard', compact(
            'shop',
            'accessibleShops',
            'todaySales',
            'revenueSummary',
            'revenueEntries',
            'revMode',
            'pendingCashCount',
            'todayOrders',
            'queuedJobs',
            'completedJobs',
            'failedJobs',
            'activePrinters',
            'onlineAgents',
            'license',
            'licenseKeyPlain',
            'canManageLicense',
            'availableDemoPlan'
        ));
    }

    public function liveRevenue(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $summary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $tz = $summary['timezone'];
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        $recent = ShopRevenueEntry::with(['order.customer', 'order.printJobs'])
            ->where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->latest('recognized_at')
            ->limit(10)
            ->get()
            ->map(fn (ShopRevenueEntry $e) => [
                'order_number' => $e->order?->order_number,
                'print_code' => $e->order?->print_code,
                'customer_name' => $e->order?->customer?->name ?: 'Walk-in / Guest',
                'payment_mode' => $e->payment_mode,
                'amount' => (float) $e->amount,
                'revenue_event' => $e->revenue_event,
                'recognized_at' => $e->recognized_at?->setTimezone($tz)->format('h:i:s A'),
                'order_status' => $e->order?->printJobs->first()?->status ?: $e->order?->status,
            ]);

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'recent' => $recent,
        ]);
    }
}
