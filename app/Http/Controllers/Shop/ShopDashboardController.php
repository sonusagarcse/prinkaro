<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Shop;
use Illuminate\Http\Request;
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

        $todaySales = Order::where('shop_id', $shop->id)
            ->where('payment_status', 'paid')
            ->whereDate('created_at', today())
            ->sum('total_amount');

        $todayOrders = Order::where('shop_id', $shop->id)
            ->whereDate('created_at', today())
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
        $licenseKeyPlain = ($license && $license->isValidForUse()) ? $license->decryptPlainKey() : null;

        $accessibleShops = $request->user()->accessibleShops();

        return view('shop.dashboard', compact(
            'shop',
            'accessibleShops',
            'todaySales',
            'todayOrders',
            'queuedJobs',
            'completedJobs',
            'failedJobs',
            'activePrinters',
            'onlineAgents',
            'license',
            'licenseKeyPlain'
        ));
    }
}
