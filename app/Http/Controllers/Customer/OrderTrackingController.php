<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\View\View;

class OrderTrackingController extends Controller
{
    public function show(string $orderNumber): View
    {
        $order = Order::with(['shop', 'items.document', 'items.settings', 'payments', 'invoice', 'printJobs'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return view('customer.order-tracking', compact('order'));
    }
}
