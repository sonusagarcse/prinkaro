<?php

namespace App\Services;

use App\Models\License;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ShopAnalyticsService
{
    public const TZ = 'Asia/Kolkata';

    /**
     * Resolve UTC start/end window and human label from range filter.
     *
     * @return array{range: string, from_date: string, to_date: string, start_utc: Carbon, end_utc: Carbon, label: string}
     */
    public function resolveDateWindow(?string $range = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $key = strtolower(trim((string) ($range ?: 'today')));
        $nowLocal = now(self::TZ);

        if ($key === 'custom' && $fromDate && $toDate) {
            try {
                $startLocal = Carbon::parse($fromDate, self::TZ)->startOfDay();
                $endLocal = Carbon::parse($toDate, self::TZ)->endOfDay();
                if ($startLocal->gt($endLocal)) {
                    [$startLocal, $endLocal] = [$endLocal->copy()->startOfDay(), $startLocal->copy()->endOfDay()];
                }

                return [
                    'range' => 'custom',
                    'from_date' => $startLocal->toDateString(),
                    'to_date' => $endLocal->toDateString(),
                    'start_utc' => $startLocal->copy()->utc(),
                    'end_utc' => $endLocal->copy()->utc(),
                    'label' => $startLocal->format('d M Y') . ' – ' . $endLocal->format('d M Y'),
                ];
            } catch (\Throwable) {
                $key = 'today';
            }
        }

        switch ($key) {
            case 'yesterday':
                $startLocal = $nowLocal->copy()->subDay()->startOfDay();
                $endLocal = $nowLocal->copy()->subDay()->endOfDay();
                $label = 'Yesterday (' . $startLocal->format('d M Y') . ')';
                break;
            case '7d':
                $startLocal = $nowLocal->copy()->subDays(6)->startOfDay();
                $endLocal = $nowLocal->copy()->endOfDay();
                $label = 'Last 7 Days';
                break;
            case '30d':
                $startLocal = $nowLocal->copy()->subDays(29)->startOfDay();
                $endLocal = $nowLocal->copy()->endOfDay();
                $label = 'Last 30 Days';
                break;
            case 'month':
                $startLocal = $nowLocal->copy()->startOfMonth();
                $endLocal = $nowLocal->copy()->endOfDay();
                $label = $startLocal->format('F Y');
                break;
            case 'today':
            default:
                $key = 'today';
                $startLocal = $nowLocal->copy()->startOfDay();
                $endLocal = $nowLocal->copy()->endOfDay();
                $label = 'Today (' . $startLocal->format('d M Y') . ')';
                break;
        }

        return [
            'range' => $key,
            'from_date' => $startLocal->toDateString(),
            'to_date' => $endLocal->toDateString(),
            'start_utc' => $startLocal->copy()->utc(),
            'end_utc' => $endLocal->copy()->utc(),
            'label' => $label,
        ];
    }

    /**
     * Build complete platform KPIs, shop-by-shop breakdown, 7-day trend, and recent orders.
     *
     * @return array<string, mixed>
     */
    public function getPlatformAnalytics(array $window, ?int $shopId = null, string $search = ''): array
    {
        $startUtc = $window['start_utc'];
        $endUtc = $window['end_utc'];

        $shopsQuery = Shop::with(['owner', 'printers', 'printAgents', 'licenses' => fn ($q) => $q->latest('id')])
            ->orderBy('name');

        if ($shopId) {
            $shopsQuery->where('id', $shopId);
        }

        $searchNeedle = mb_strtolower(trim($search));
        $shops = $shopsQuery->get();
        if ($searchNeedle !== '') {
            $shops = $shops->filter(function (Shop $s) use ($searchNeedle): bool {
                return str_contains(mb_strtolower((string) $s->name), $searchNeedle)
                    || str_contains(mb_strtolower((string) ($s->city ?? '')), $searchNeedle)
                    || str_contains(mb_strtolower((string) ($s->owner?->name ?? '')), $searchNeedle)
                    || str_contains(mb_strtolower((string) ($s->owner?->phone ?? '')), $searchNeedle);
            })->values();
        }

        $shopIds = $shops->pluck('id')->all();

        // 1. Revenue entries in window (paise-safe integer math)
        $revEntries = empty($shopIds)
            ? collect()
            : ShopRevenueEntry::whereIn('shop_id', $shopIds)
                ->whereBetween('recognized_at', [$startUtc, $endUtc])
                ->get(['shop_id', 'order_id', 'payment_mode', 'revenue_event', 'amount', 'recognized_at']);

        $revByShop = $revEntries->groupBy('shop_id');

        // 2. Orders in window (for confirmed, pending cash, cancelled/failed, online vs cash counts)
        $orders = empty($shopIds)
            ? collect()
            : Order::whereIn('shop_id', $shopIds)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->get(['id', 'shop_id', 'payment_mode', 'payment_status', 'approval_status', 'status', 'total_amount', 'created_at']);

        $ordersByShop = $orders->groupBy('shop_id');

        // 3. Pages printed per shop from confirmed orders in window
        $confirmedOrderIds = $orders->filter(fn (Order $o) => $this->isConfirmedOrder($o))->pluck('id')->all();
        $pagesByShop = [];
        if (!empty($confirmedOrderIds)) {
            $pagesRows = OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereIn('orders.id', $confirmedOrderIds)
                ->selectRaw('orders.shop_id, COALESCE(SUM(order_items.printed_sides_count * order_items.copies), 0) as total_pages')
                ->groupBy('orders.shop_id')
                ->get();
            foreach ($pagesRows as $row) {
                $pagesByShop[(int) $row->shop_id] = (int) $row->total_pages;
            }
        }

        // 4. Print jobs in window per shop
        $jobs = empty($shopIds)
            ? collect()
            : PrintJob::whereIn('shop_id', $shopIds)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->get(['id', 'shop_id', 'status']);
        $jobsByShop = $jobs->groupBy('shop_id');

        $shopRows = collect();
        $totals = [
            'confirmed_orders' => 0,
            'online_orders' => 0,
            'cash_orders' => 0,
            'pending_cash_orders' => 0,
            'cancelled_failed_orders' => 0,
            'online_gross_paise' => 0,
            'refund_paise' => 0,
            'online_net_paise' => 0,
            'cash_paise' => 0,
            'total_revenue_paise' => 0,
            'pages_printed' => 0,
            'jobs_completed' => 0,
            'jobs_queued' => 0,
            'jobs_failed' => 0,
            'active_shops_with_orders' => 0,
            'total_shops' => $shops->count(),
            'online_agents' => 0,
        ];

        foreach ($shops as $shop) {
            $shopRevs = $revByShop->get($shop->id, collect());
            $revSummary = $this->summarizeRevenueCollection($shopRevs);

            $shopOrders = $ordersByShop->get($shop->id, collect());
            $confirmed = $shopOrders->filter(fn (Order $o) => $this->isConfirmedOrder($o));
            $onlineOrdersCount = $confirmed->where('payment_mode', Order::MODE_ONLINE)->count();
            $cashOrdersCount = $confirmed->where('payment_mode', Order::MODE_CASH)->count();
            $pendingCashCount = $shopOrders
                ->where('payment_mode', Order::MODE_CASH)
                ->where('approval_status', Order::APPROVAL_PENDING)
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->count();
            $cancelledFailedCount = $shopOrders
                ->filter(fn (Order $o) => in_array($o->status, ['cancelled', 'rejected', 'failed', 'refunded'], true))
                ->count();

            $shopJobs = $jobsByShop->get($shop->id, collect());
            $jobsCompleted = $shopJobs->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])->count();
            $jobsQueued = $shopJobs->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING])->count();
            $jobsFailed = $shopJobs->where('status', PrintJob::STATUS_FAILED)->count();

            $pagesPrinted = $pagesByShop[$shop->id] ?? 0;
            $onlineAgents = $shop->printAgents->filter(fn (PrintAgent $a) => $a->isLiveOnline())->count();
            $totalAgents = $shop->printAgents->count();
            $enabledPrinters = $shop->printers->where('is_enabled', true)->count();
            /** @var License|null $latestLicense */
            $latestLicense = $shop->licenses->first();

            $confirmedCount = $confirmed->count();
            $avgOrderPaise = $confirmedCount > 0 ? (int) round($revSummary['total_paise'] / $confirmedCount) : 0;

            $shopRows->push([
                'shop' => $shop,
                'license' => $latestLicense,
                'online_agents' => $onlineAgents,
                'total_agents' => $totalAgents,
                'enabled_printers' => $enabledPrinters,
                'confirmed_orders' => $confirmedCount,
                'online_orders' => $onlineOrdersCount,
                'cash_orders' => $cashOrdersCount,
                'pending_cash_orders' => $pendingCashCount,
                'cancelled_failed_orders' => $cancelledFailedCount,
                'online_gross_paise' => $revSummary['online_gross_paise'],
                'refund_paise' => $revSummary['refund_paise'],
                'online_net_paise' => $revSummary['online_net_paise'],
                'cash_paise' => $revSummary['cash_paise'],
                'total_revenue_paise' => $revSummary['total_paise'],
                'avg_order_paise' => $avgOrderPaise,
                'pages_printed' => $pagesPrinted,
                'jobs_completed' => $jobsCompleted,
                'jobs_queued' => $jobsQueued,
                'jobs_failed' => $jobsFailed,
            ]);

            $totals['confirmed_orders'] += $confirmedCount;
            $totals['online_orders'] += $onlineOrdersCount;
            $totals['cash_orders'] += $cashOrdersCount;
            $totals['pending_cash_orders'] += $pendingCashCount;
            $totals['cancelled_failed_orders'] += $cancelledFailedCount;
            $totals['online_gross_paise'] += $revSummary['online_gross_paise'];
            $totals['refund_paise'] += $revSummary['refund_paise'];
            $totals['online_net_paise'] += $revSummary['online_net_paise'];
            $totals['cash_paise'] += $revSummary['cash_paise'];
            $totals['total_revenue_paise'] += $revSummary['total_paise'];
            $totals['pages_printed'] += $pagesPrinted;
            $totals['jobs_completed'] += $jobsCompleted;
            $totals['jobs_queued'] += $jobsQueued;
            $totals['jobs_failed'] += $jobsFailed;
            $totals['online_agents'] += $onlineAgents;
            if ($confirmedCount > 0) {
                $totals['active_shops_with_orders']++;
            }
        }

        // Sort top-performing shops first (highest revenue, then highest orders)
        $shopRows = $shopRows->sort(function (array $a, array $b): int {
            if ($b['total_revenue_paise'] !== $a['total_revenue_paise']) {
                return $b['total_revenue_paise'] <=> $a['total_revenue_paise'];
            }

            return $b['confirmed_orders'] <=> $a['confirmed_orders'];
        })->values();

        // Recent orders within selected window (across selected shops)
        $recentOrders = empty($shopIds)
            ? collect()
            : Order::with(['shop', 'customer', 'printJobs'])
                ->whereIn('shop_id', $shopIds)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->latest('id')
                ->limit(25)
                ->get();

        // Last 7 days daily breakdown (IST) for trend analysis
        $dailyTrend = $this->buildDailyTrend($shopIds, 7);

        return [
            'totals' => $totals,
            'shopRows' => $shopRows,
            'recentOrders' => $recentOrders,
            'dailyTrend' => $dailyTrend,
        ];
    }

    /**
     * Deep-dive analytics for a single shop (Today / 7d / 30d + Print Modes + Recent Orders & Jobs).
     *
     * @return array<string, mixed>
     */
    public function getSingleShopAnalytics(Shop $shop, array $window): array
    {
        $shop->load(['owner', 'settings', 'printers.capabilities', 'printAgents', 'licenses' => fn ($q) => $q->latest('id'), 'merchantAccount']);

        $platformData = $this->getPlatformAnalytics($window, $shop->id);
        $metrics = $platformData['shopRows']->first() ?? [
            'confirmed_orders' => 0,
            'online_orders' => 0,
            'cash_orders' => 0,
            'pending_cash_orders' => 0,
            'cancelled_failed_orders' => 0,
            'online_gross_paise' => 0,
            'refund_paise' => 0,
            'online_net_paise' => 0,
            'cash_paise' => 0,
            'total_revenue_paise' => 0,
            'avg_order_paise' => 0,
            'pages_printed' => 0,
            'jobs_completed' => 0,
            'jobs_queued' => 0,
            'jobs_failed' => 0,
        ];

        // Print category / mode / side breakdown inside selected window
        $modeBreakdown = DB::table('order_settings')
            ->join('order_items', 'order_items.id', '=', 'order_settings.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.shop_id', $shop->id)
            ->whereBetween('orders.created_at', [$window['start_utc'], $window['end_utc']])
            ->where('orders.payment_status', 'paid')
            ->whereNotIn('orders.status', ['cancelled', 'refunded', 'failed'])
            ->selectRaw('order_settings.print_category, order_settings.print_mode, order_settings.print_side, order_settings.paper_size, COUNT(*) as items_count, COALESCE(SUM(order_items.total_price), 0) as total_amount')
            ->groupBy('order_settings.print_category', 'order_settings.print_mode', 'order_settings.print_side', 'order_settings.paper_size')
            ->orderByDesc('items_count')
            ->get();

        // Compare Today vs Last 7d vs Last 30d quick snapshot
        $todaySnap = $this->getShopSnapshot($shop, 'today');
        $weekSnap = $this->getShopSnapshot($shop, '7d');
        $monthSnap = $this->getShopSnapshot($shop, '30d');

        $recentJobs = PrintJob::with(['order', 'printer'])
            ->where('shop_id', $shop->id)
            ->latest('id')
            ->limit(20)
            ->get();

        return [
            'shop' => $shop,
            'metrics' => $metrics,
            'recentOrders' => $platformData['recentOrders'],
            'dailyTrend' => $platformData['dailyTrend'],
            'modeBreakdown' => $modeBreakdown,
            'recentJobs' => $recentJobs,
            'snapshots' => [
                'today' => $todaySnap,
                '7d' => $weekSnap,
                '30d' => $monthSnap,
            ],
        ];
    }

    /**
     * @return array{orders: int, online_paise: int, cash_paise: int, total_paise: int}
     */
    private function getShopSnapshot(Shop $shop, string $range): array
    {
        $win = $this->resolveDateWindow($range);
        $revs = ShopRevenueEntry::where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$win['start_utc'], $win['end_utc']])
            ->get(['revenue_event', 'amount']);
        $sum = $this->summarizeRevenueCollection($revs);

        $ordersCount = Order::where('shop_id', $shop->id)
            ->whereBetween('created_at', [$win['start_utc'], $win['end_utc']])
            ->get(['payment_mode', 'payment_status', 'approval_status', 'status'])
            ->filter(fn (Order $o) => $this->isConfirmedOrder($o))
            ->count();

        return [
            'orders' => $ordersCount,
            'online_paise' => $sum['online_net_paise'],
            'cash_paise' => $sum['cash_paise'],
            'total_paise' => $sum['total_paise'],
        ];
    }

    /**
     * Build IST day-by-day totals over the last N days.
     *
     * @param  array<int, int>  $shopIds
     * @return Collection<int, array<string, mixed>>
     */
    private function buildDailyTrend(array $shopIds, int $days = 7): Collection
    {
        $nowLocal = now(self::TZ);
        $startLocal = $nowLocal->copy()->subDays($days - 1)->startOfDay();
        $endLocal = $nowLocal->copy()->endOfDay();

        $buckets = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $nowLocal->copy()->subDays($i)->toDateString();
            $buckets[$d] = [
                'date' => $d,
                'label' => Carbon::parse($d, self::TZ)->format('d M (D)'),
                'orders' => 0,
                'online_paise' => 0,
                'online_net_paise' => 0,
                'cash_paise' => 0,
                'refund_paise' => 0,
                'total_paise' => 0,
            ];
        }

        if (empty($shopIds)) {
            return collect(array_values($buckets));
        }

        $revs = ShopRevenueEntry::whereIn('shop_id', $shopIds)
            ->whereBetween('recognized_at', [$startLocal->copy()->utc(), $endLocal->copy()->utc()])
            ->get(['revenue_event', 'amount', 'recognized_at']);

        foreach ($revs as $entry) {
            if (!$entry->recognized_at) {
                continue;
            }
            $dayKey = $entry->recognized_at->copy()->timezone(self::TZ)->toDateString();
            if (!isset($buckets[$dayKey])) {
                continue;
            }
            $paise = (int) round(((float) $entry->amount) * 100);
            if ($entry->revenue_event === ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED) {
                $buckets[$dayKey]['online_paise'] += max(0, $paise);
            } elseif ($entry->revenue_event === ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED) {
                $buckets[$dayKey]['cash_paise'] += max(0, $paise);
            } elseif ($entry->revenue_event === ShopRevenueEntry::EVENT_REFUND) {
                $buckets[$dayKey]['refund_paise'] += abs($paise);
            }
        }

        $orders = Order::whereIn('shop_id', $shopIds)
            ->whereBetween('created_at', [$startLocal->copy()->utc(), $endLocal->copy()->utc()])
            ->get(['payment_mode', 'payment_status', 'approval_status', 'status', 'created_at']);

        foreach ($orders as $order) {
            if (!$order->created_at || !$this->isConfirmedOrder($order)) {
                continue;
            }
            $dayKey = $order->created_at->copy()->timezone(self::TZ)->toDateString();
            if (isset($buckets[$dayKey])) {
                $buckets[$dayKey]['orders']++;
            }
        }

        foreach ($buckets as &$row) {
            $onlineNet = $row['online_paise'] - $row['refund_paise'];
            $row['online_net_paise'] = $onlineNet;
            $row['total_paise'] = $onlineNet + $row['cash_paise'];
        }
        unset($row);

        return collect(array_reverse(array_values($buckets)));
    }

    private function isConfirmedOrder(Order $order): bool
    {
        if (in_array($order->status, ['cancelled', 'rejected', 'failed', 'refunded'], true)) {
            return false;
        }

        if ($order->payment_mode === Order::MODE_CASH) {
            return $order->approval_status === Order::APPROVAL_APPROVED && $order->payment_status === 'paid';
        }

        return $order->payment_status === 'paid';
    }

    /**
     * @return array{online_gross_paise: int, refund_paise: int, online_net_paise: int, cash_paise: int, total_paise: int}
     */
    private function summarizeRevenueCollection(Collection $entries): array
    {
        $onlineGross = 0;
        $refunds = 0;
        $cash = 0;

        foreach ($entries as $entry) {
            $paise = (int) round(((float) $entry->amount) * 100);
            if ($entry->revenue_event === ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED) {
                $onlineGross += max(0, $paise);
            } elseif ($entry->revenue_event === ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED) {
                $cash += max(0, $paise);
            } elseif ($entry->revenue_event === ShopRevenueEntry::EVENT_REFUND) {
                $refunds += abs($paise);
            }
        }

        $onlineNet = $onlineGross - $refunds;

        return [
            'online_gross_paise' => $onlineGross,
            'refund_paise' => $refunds,
            'online_net_paise' => $onlineNet,
            'cash_paise' => $cash,
            'total_paise' => $onlineNet + $cash,
        ];
    }
}
