<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        $search = trim((string) $request->query('q', ''));

        $baseQuery = Customer::where('shop_id', $shop->id);

        $stats = [
            'total_customers' => (clone $baseQuery)->count(),
            'repeat_customers' => (clone $baseQuery)->where('total_orders', '>', 1)->count(),
            'with_email' => (clone $baseQuery)->whereNotNull('email')->where('email', '!=', '')->count(),
            'total_spent' => (float) (clone $baseQuery)->sum('total_spent'),
        ];

        $customers = (clone $baseQuery)
            ->withCount('orders')
            ->withSum(['orders as actual_spent' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected'])], 'total_amount')
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%' . $search . '%';
                $digits = preg_replace('/\D+/', '', $search) ?? '';
                $q->where(function ($inner) use ($like, $digits): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like);
                    if ($digits !== '') {
                        $inner->orWhere('mobile', 'like', '%' . $digits . '%');
                    }
                });
            })
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('shop.customers.index', compact('shop', 'customers', 'stats', 'search'));
    }
}
