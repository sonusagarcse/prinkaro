<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $shopId = (int) $request->query('shop_id', 0);

        $shops = Shop::orderBy('name')->get(['id', 'name', 'city']);
        $filteredQuery = $this->buildQuery($search, $shopId);

        $stats = [
            'total_customers' => (clone $filteredQuery)->count(),
            'stores_count' => (clone $filteredQuery)->distinct()->count('shop_id'),
            'repeat_customers' => (clone $filteredQuery)->where('total_orders', '>', 1)->count(),
            'total_spent' => (float) (clone $filteredQuery)->sum('total_spent'),
        ];

        $customers = (clone $filteredQuery)
            ->with('shop:id,name,city,state')
            ->withCount('orders')
            ->withSum(['orders as actual_spent' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected'])], 'total_amount')
            ->latest('updated_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'shops', 'stats', 'search', 'shopId'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $search = trim((string) $request->query('q', ''));
        $shopId = (int) $request->query('shop_id', 0);
        $query = $this->buildQuery($search, $shopId)
            ->with('shop:id,name,city')
            ->withCount('orders')
            ->withSum(['orders as actual_spent' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected'])], 'total_amount')
            ->latest('updated_at');

        $sanitizeCsv = static function (?string $val): string {
            $s = (string) ($val ?? '');
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $s;
            }
            return $s;
        };

        $filename = 'customers-' . ($shopId > 0 ? "shop-{$shopId}-" : 'all-') . date('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($query, $sanitizeCsv): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Store', 'City', 'Customer Name', 'Mobile', 'Email', 'Orders', 'Total Spent (INR)', 'Last Active']);

            $query->chunk(500, function ($rows) use ($out, $sanitizeCsv): void {
                foreach ($rows as $c) {
                    $ordersCount = max((int) $c->total_orders, (int) ($c->orders_count ?? 0));
                    $spent = max((float) $c->total_spent, (float) ($c->actual_spent ?? 0));
                    fputcsv($out, [
                        $c->id,
                        $sanitizeCsv($c->shop?->name),
                        $sanitizeCsv($c->shop?->city),
                        $sanitizeCsv($c->name ?: 'Walk-in / Guest'),
                        $sanitizeCsv($c->mobile),
                        $sanitizeCsv($c->email),
                        $ordersCount,
                        number_format($spent, 2, '.', ''),
                        $c->updated_at?->format('Y-m-d H:i:s'),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildQuery(string $search, int $shopId): Builder
    {
        return Customer::query()
            ->when($shopId > 0, fn ($q) => $q->where('shop_id', $shopId))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%' . $search . '%';
                $digits = preg_replace('/\D+/', '', $search) ?? '';
                $q->where(function ($inner) use ($like, $digits): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereHas('shop', fn ($sq) => $sq->where('name', 'like', $like));
                    if ($digits !== '') {
                        $inner->orWhere('mobile', 'like', '%' . $digits . '%');
                    }
                });
            });
    }
}
