<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Services\PlanQuotaService;
use Illuminate\Http\Request;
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
            ? $request->input('from', now()->subDays(30)->toDateString())
            : now()->subDays(7)->toDateString();
        $to = $allowAdvancedReports
            ? $request->input('to', now()->toDateString())
            : now()->toDateString();

        $ordersQuery = Order::where('shop_id', $shop->id)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        $totalOrders = (clone $ordersQuery)->count();
        $paidSales = (clone $ordersQuery)->where('payment_status', 'paid')->sum('total_amount');
        $failedOrders = (clone $ordersQuery)->where('status', 'failed')->count();

        $totalJobs = PrintJob::where('shop_id', $shop->id)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->count();

        $dailyRevenue = Order::selectRaw('DATE(created_at) as day, SUM(total_amount) as revenue, COUNT(*) as orders_count')
            ->where('shop_id', $shop->id)
            ->where('payment_status', 'paid')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return view('shop.reports.index', compact(
            'shop',
            'from',
            'to',
            'totalOrders',
            'paidSales',
            'failedOrders',
            'totalJobs',
            'dailyRevenue',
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
