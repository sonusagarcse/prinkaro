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
        $tz = $revenueSummary['timezone'];

        $todayOrders = $this->countTodayConfirmedOrders($shop, $tz);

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

        $prioritySupport = app(\App\Services\PlanQuotaService::class)->hasFeature($shop, 'priority_support');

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
            'canManageLicense',
            'availableDemoPlan',
            'prioritySupport'
        ));
    }

    public function liveRevenue(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $shop->loadMissing('settings');
        $summary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $tz = $summary['timezone'];
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        $entries = ShopRevenueEntry::with(['order.customer', 'order.printJobs'])
            ->where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->latest('id')
            ->limit(10)
            ->get();

        $recent = $entries->map(fn (ShopRevenueEntry $e) => [
            'id' => (int) $e->id,
            'order_number' => $e->order?->order_number,
            'print_code' => $e->order?->print_code,
            'customer_name' => $e->order?->customer?->name ?: 'Walk-in / Guest',
            'payment_mode' => $e->payment_mode,
            'amount' => (float) $e->amount,
            'revenue_event' => $e->revenue_event,
            'recognized_at' => $e->recognized_at?->setTimezone($tz)->format('h:i:s A'),
            'order_status' => $e->order?->printJobs->first()?->status ?: $e->order?->status,
        ]);

        $latestOnlineId = (int) (ShopRevenueEntry::where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->where('payment_mode', Order::MODE_ONLINE)
            ->where('revenue_event', ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED)
            ->max('id') ?? 0);

        $pendingCashQuery = Order::with('customer')
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected']);

        $pendingCashCount = (clone $pendingCashQuery)->count();
        $latestPendingCashId = (int) ((clone $pendingCashQuery)->max('id') ?? 0);
        $recentPendingCash = (clone $pendingCashQuery)
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Order $o) => [
                'id' => (int) $o->id,
                'order_number' => $o->order_number,
                'print_code' => $o->print_code,
                'customer_name' => $o->customer?->name ?: 'Walk-in / Guest',
                'amount' => (float) $o->total_amount,
                'created_at' => $o->created_at?->setTimezone($tz)->format('h:i:s A'),
                'review_url' => route('shop.cash-orders.show', $o),
            ]);

        $counts = [
            'today_orders' => $this->countTodayConfirmedOrders($shop, $tz),
            'pending_cash_count' => $pendingCashCount,
            'queued_jobs' => PrintJob::where('shop_id', $shop->id)
                ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_PRINTING])
                ->count(),
            'completed_jobs' => PrintJob::where('shop_id', $shop->id)
                ->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])
                ->count(),
            'failed_jobs' => PrintJob::where('shop_id', $shop->id)
                ->where('status', PrintJob::STATUS_FAILED)
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'shop_name' => $shop->name,
            'voice_alert_enabled' => (bool) ($shop->settings?->payment_voice_alert_enabled ?? true),
            'latest_online_id' => $latestOnlineId,
            'latest_pending_cash_id' => $latestPendingCashId,
            'summary' => $summary,
            'counts' => $counts,
            'recent' => $recent,
            'recent_pending_cash' => $recentPendingCash,
        ]);
    }

    private function countTodayConfirmedOrders(Shop $shop, string $tz): int
    {
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        return Order::where('shop_id', $shop->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->whereNotIn('status', ['cancelled', 'rejected', 'failed'])
            ->where(function ($q): void {
                $q->where(function ($online): void {
                    $online->where(function ($m): void {
                        $m->where('payment_mode', Order::MODE_ONLINE)->orWhereNull('payment_mode');
                    })->where('payment_status', 'paid');
                })->orWhere(function ($cash): void {
                    $cash->where('payment_mode', Order::MODE_CASH)
                        ->where('approval_status', Order::APPROVAL_APPROVED);
                });
            })
            ->count();
    }
}
