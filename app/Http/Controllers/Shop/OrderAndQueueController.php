<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderSetting;
use App\Models\OrderStatusLog;
use App\Models\PrintJob;
use App\Models\PrintJobLog;
use App\Models\Shop;
use App\Services\DocumentService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OrderAndQueueController extends Controller
{
    public function __construct(
        private readonly DocumentService $documentService,
        private readonly PricingService $pricingService,
        private readonly \App\Services\SmartPrinterRoutingService $routingService
    ) {
    }

    public function orders(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $allowCustomerHistory = app(\App\Services\PlanQuotaService::class)->hasFeature($shop, 'allow_customer_history');

        $orders = Order::with(['customer', 'items.document', 'printJobs'])
            ->where('shop_id', $shop->id)
            ->where('payment_status', 'paid')
            ->when(!$allowCustomerHistory, fn ($q) => $q->where('created_at', '>=', now()->subDays(7)))
            ->when($request->filled('payment_method'), fn ($q) => $q->where('payment_method', $request->string('payment_method')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->latest()
            ->paginate(20);

        return view('shop.orders.index', compact('shop', 'orders', 'allowCustomerHistory'));
    }

    public function queue(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $jobs = PrintJob::with(['order', 'document', 'printer'])
            ->where('shop_id', $shop->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(25);

        return view('shop.queue.index', compact('shop', 'jobs'));
    }

    public function retryJob(Request $request, PrintJob $job): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $job->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant job action forbidden.');
        }

        if (!in_array($job->status, [PrintJob::STATUS_FAILED, PrintJob::STATUS_CANCELLED], true)) {
            return back()->withErrors(['job' => 'Only failed or cancelled jobs can be retried.']);
        }

        $job->update([
            'status' => PrintJob::STATUS_QUEUED,
            'failure_reason' => null,
            'queued_at' => now(),
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => 'Job manually re-queued by shop staff.',
            'created_at' => now(),
        ]);

        AuditLog::record('print_job.retried', $request->user(), $job, null, null, $request);

        return back()->with('success', "Print job {$job->job_uid} re-queued.");
    }

    public function cancelJob(Request $request, PrintJob $job): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $job->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant job action forbidden.');
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return back()->withErrors(['job' => 'Job cannot be cancelled in its current state.']);
        }

        $job->update(['status' => PrintJob::STATUS_CANCELLED]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_CANCELLED,
            'message' => 'Job cancelled by shop staff.',
            'created_at' => now(),
        ]);

        return back()->with('success', "Print job {$job->job_uid} cancelled.");
    }
}
