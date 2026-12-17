<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Services\PlanQuotaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function reports(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $allowAdvancedReports = app(PlanQuotaService::class)->hasFeature($shop, 'allow_advanced_reports');
        $from = $allowAdvancedReports
            ? (string) $request->input('from', now()->subDays(30)->toDateString())
            : now()->subDays(7)->toDateString();
        $to = $allowAdvancedReports
            ? (string) $request->input('to', now()->toDateString())
            : now()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $ordersQuery = Order::where('shop_id', $shop->id)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        $totalOrders = (clone $ordersQuery)->count();
        $paidOrdersQuery = (clone $ordersQuery)->where('payment_status', 'paid');
        $paidOrdersCount = (clone $paidOrdersQuery)->count();
        $paidSales = (float) (clone $paidOrdersQuery)->sum('total_amount');
        $avgOrderValue = $paidOrdersCount > 0 ? round($paidSales / $paidOrdersCount, 2) : 0.0;

        $onlineSales = (float) (clone $paidOrdersQuery)->where('payment_mode', Order::MODE_ONLINE)->sum('total_amount');
        $onlineOrdersCount = (clone $paidOrdersQuery)->where('payment_mode', Order::MODE_ONLINE)->count();
        $cashSales = (float) (clone $paidOrdersQuery)->where('payment_mode', Order::MODE_CASH)->sum('total_amount');
        $cashOrdersCount = (clone $paidOrdersQuery)->where('payment_mode', Order::MODE_CASH)->count();

        $failedOrders = (clone $ordersQuery)->whereIn('status', ['failed', 'cancelled', 'rejected'])->count();

        $jobsQuery = PrintJob::where('shop_id', $shop->id)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        $totalJobs = (clone $jobsQuery)->count();
        $completedJobs = (clone $jobsQuery)
            ->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])
            ->count();
        $failedJobs = (clone $jobsQuery)->where('status', PrintJob::STATUS_FAILED)->count();
        $printSuccessRate = $totalJobs > 0 ? round(($completedJobs / $totalJobs) * 100, 1) : 100.0;

        $volumeAgg = OrderItem::query()
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.shop_id', $shop->id)
            ->where('orders.payment_status', 'paid')
            ->whereDate('orders.created_at', '>=', $from)
            ->whereDate('orders.created_at', '<=', $to)
            ->selectRaw('COALESCE(SUM(order_items.sheets_count), 0) as total_sheets, COALESCE(SUM(order_items.printed_sides_count), 0) as total_sides')
            ->first();

        $totalSheetsPrinted = (int) ($volumeAgg->total_sheets ?? 0);
        $totalSidesPrinted = (int) ($volumeAgg->total_sides ?? 0);

        $dailyRevenue = Order::query()
            ->selectRaw("DATE(created_at) as day,
                SUM(total_amount) as revenue,
                SUM(CASE WHEN payment_mode = 'online' THEN total_amount ELSE 0 END) as online_revenue,
                SUM(CASE WHEN payment_mode = 'cash' THEN total_amount ELSE 0 END) as cash_revenue,
                COUNT(*) as orders_count")
            ->where('shop_id', $shop->id)
            ->where('payment_status', 'paid')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $categoryBreakdown = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('order_settings', 'order_items.id', '=', 'order_settings.order_item_id')
            ->where('orders.shop_id', $shop->id)
            ->where('orders.payment_status', 'paid')
            ->whereDate('orders.created_at', '>=', $from)
            ->whereDate('orders.created_at', '<=', $to)
            ->selectRaw("COALESCE(order_settings.print_category, 'pdf') as category, COUNT(order_items.id) as items_count, COALESCE(SUM(order_items.sheets_count), 0) as sheets, COALESCE(SUM(order_items.total_price), 0) as revenue")
            ->groupBy('category')
            ->orderByDesc('revenue')
            ->get();

        $paperSizeBreakdown = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('order_settings', 'order_items.id', '=', 'order_settings.order_item_id')
            ->where('orders.shop_id', $shop->id)
            ->where('orders.payment_status', 'paid')
            ->whereDate('orders.created_at', '>=', $from)
            ->whereDate('orders.created_at', '<=', $to)
            ->selectRaw("COALESCE(order_settings.paper_size, 'A4') as paper_size, COUNT(order_items.id) as items_count, COALESCE(SUM(order_items.sheets_count), 0) as sheets, COALESCE(SUM(order_items.total_price), 0) as revenue")
            ->groupBy('paper_size')
            ->orderByDesc('sheets')
            ->limit(6)
            ->get();

        $modeSplit = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('order_settings', 'order_items.id', '=', 'order_settings.order_item_id')
            ->where('orders.shop_id', $shop->id)
            ->where('orders.payment_status', 'paid')
            ->whereDate('orders.created_at', '>=', $from)
            ->whereDate('orders.created_at', '<=', $to)
            ->selectRaw("COALESCE(SUM(CASE WHEN order_settings.print_mode = 'color' THEN order_items.printed_sides_count ELSE 0 END), 0) as color_sides,
                COALESCE(SUM(CASE WHEN COALESCE(order_settings.print_mode, 'bw') != 'color' THEN order_items.printed_sides_count ELSE 0 END), 0) as bw_sides")
            ->first();

        $bwSides = (int) ($modeSplit->bw_sides ?? 0);
        $colorSides = (int) ($modeSplit->color_sides ?? 0);

        return view('shop.reports.index', compact(
            'shop',
            'from',
            'to',
            'totalOrders',
            'paidOrdersCount',
            'paidSales',
            'avgOrderValue',
            'onlineSales',
            'onlineOrdersCount',
            'cashSales',
            'cashOrdersCount',
            'failedOrders',
            'totalJobs',
            'completedJobs',
            'failedJobs',
            'printSuccessRate',
            'totalSheetsPrinted',
            'totalSidesPrinted',
            'dailyRevenue',
            'categoryBreakdown',
            'paperSizeBreakdown',
            'bwSides',
            'colorSides',
            'allowAdvancedReports'
        ));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if (!app(PlanQuotaService::class)->hasFeature($shop, 'allow_advanced_reports')) {
            abort(403, 'CSV export is available on Professional and Business plans.');
        }

        $from = $request->input('from', now()->subDays(30)->toDateString());
        $to = $request->input('to', now()->toDateString());

        $orders = Order::with('customer')
            ->where('shop_id', $shop->id)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->latest()
            ->get();

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Order Number', 'Source', 'Customer', 'Subtotal', 'Discount', 'Tax', 'Total', 'Payment Status', 'Status', 'Created At']);
            foreach ($orders as $order) {
                fputcsv($out, [
                    $order->order_number,
                    $order->source,
                    $order->customer?->name ?? 'Guest',
                    $order->subtotal,
                    $order->discount_amount,
                    $order->tax_amount,
                    $order->total_amount,
                    $order->payment_status,
                    $order->status,
                    $order->created_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, "{$shop->slug}-orders-{$from}-to-{$to}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }
}
