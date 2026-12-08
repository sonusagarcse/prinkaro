<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\ShopAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShopAnalyticsController extends Controller
{
    public function __construct(private readonly ShopAnalyticsService $analyticsService)
    {
    }

    public function index(Request $request): View
    {
        $window = $this->analyticsService->resolveDateWindow(
            $request->query('range', 'today'),
            $request->query('from'),
            $request->query('to')
        );

        $selectedShopId = $request->filled('shop_id') ? (int) $request->query('shop_id') : null;
        $search = trim((string) $request->query('q', ''));

        $analytics = $this->analyticsService->getPlatformAnalytics($window, $selectedShopId, $search);
        $allShops = Shop::orderBy('name')->get(['id', 'name', 'city']);

        return view('admin.analytics.index', [
            'window' => $window,
            'selectedShopId' => $selectedShopId,
            'search' => $search,
            'allShops' => $allShops,
            'totals' => $analytics['totals'],
            'shopRows' => $analytics['shopRows'],
            'recentOrders' => $analytics['recentOrders'],
            'dailyTrend' => $analytics['dailyTrend'],
        ]);
    }

    public function show(Request $request, Shop $shop): View
    {
        $window = $this->analyticsService->resolveDateWindow(
            $request->query('range', 'today'),
            $request->query('from'),
            $request->query('to')
        );

        $data = $this->analyticsService->getSingleShopAnalytics($shop, $window);

        return view('admin.analytics.show', [
            'window' => $window,
            'shop' => $data['shop'],
            'metrics' => $data['metrics'],
            'recentOrders' => $data['recentOrders'],
            'dailyTrend' => $data['dailyTrend'],
            'modeBreakdown' => $data['modeBreakdown'],
            'recentJobs' => $data['recentJobs'],
            'snapshots' => $data['snapshots'],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $window = $this->analyticsService->resolveDateWindow(
            $request->query('range', 'today'),
            $request->query('from'),
            $request->query('to')
        );
        $selectedShopId = $request->filled('shop_id') ? (int) $request->query('shop_id') : null;
        $search = trim((string) $request->query('q', ''));

        $analytics = $this->analyticsService->getPlatformAnalytics($window, $selectedShopId, $search);
        $filename = 'shop-analytics-' . $window['from_date'] . '-to-' . $window['to_date'] . '.csv';

        return response()->streamDownload(function () use ($analytics): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Shop Name',
                'City',
                'Owner',
                'Confirmed Orders',
                'Online Orders',
                'Cash Orders',
                'Pending Cash',
                'Cancelled/Failed',
                'Online Net (INR)',
                'Refunds (INR)',
                'Cash (INR)',
                'Total Revenue (INR)',
                'Avg Order (INR)',
                'Pages Printed',
                'Jobs Completed',
                'Jobs Failed',
                'Online Agents',
            ]);

            foreach ($analytics['shopRows'] as $row) {
                $shop = $row['shop'];
                fputcsv($out, [
                    $shop->name,
                    $shop->city ?? '',
                    $shop->owner?->name ?? '',
                    $row['confirmed_orders'],
                    $row['online_orders'],
                    $row['cash_orders'],
                    $row['pending_cash_orders'],
                    $row['cancelled_failed_orders'],
                    number_format($row['online_net_paise'] / 100, 2, '.', ''),
                    number_format($row['refund_paise'] / 100, 2, '.', ''),
                    number_format($row['cash_paise'] / 100, 2, '.', ''),
                    number_format($row['total_revenue_paise'] / 100, 2, '.', ''),
                    number_format($row['avg_order_paise'] / 100, 2, '.', ''),
                    $row['pages_printed'],
                    $row['jobs_completed'],
                    $row['jobs_failed'],
                    $row['online_agents'] . '/' . $row['total_agents'],
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
