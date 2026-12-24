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

        $rawStatus = strtoupper(trim((string) $request->query('status', 'ATTENTION')));
        $statusFilter = in_array($rawStatus, ['ATTENTION', 'ACTIVE', 'ALL'], true) ? $rawStatus : 'ATTENTION';

        $applyAttentionScope = function ($q): void {
            $q->where(function ($outer): void {
                $outer->where('status', PrintJob::STATUS_FAILED)
                    ->orWhere(function ($sq): void {
                        $sq->where('status', PrintJob::STATUS_QUEUED)
                            ->where(function ($wq): void {
                                $wq->where('waiting_for_printer', true)
                                    ->orWhere('awaiting_confirmation', true)
                                    ->orWhereHas('printer', fn ($pq) => $pq->whereIn('status', [\App\Models\Printer::STATUS_OFFLINE, \App\Models\Printer::STATUS_ERROR])->orWhere('is_enabled', false));
                            });
                    });
            });
        };

        $jobs = PrintJob::with([
            'order.customer',
            'order.printJobs:id,order_id,status,waiting_for_printer,awaiting_confirmation',
            'document',
            'printer',
        ])
            ->where('shop_id', $shop->id)
            ->when($statusFilter === 'ATTENTION', $applyAttentionScope)
            ->when($statusFilter === 'ACTIVE', fn ($q) => $q->whereNotIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED]))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $orderGroups = $jobs->getCollection()->groupBy(
            fn (PrintJob $job) => $job->order_id ? ('order-' . $job->order_id) : ('job-' . $job->id)
        );

        $onlinePrinters = \App\Models\Printer::with('capabilities')
            ->where('shop_id', $shop->id)
            ->where('is_enabled', true)
            ->whereNotIn('status', [\App\Models\Printer::STATUS_OFFLINE, \App\Models\Printer::STATUS_ERROR])
            ->orderBy('name')
            ->get();

        $pendingConfirmCount = PrintJob::where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_QUEUED)
            ->where('awaiting_confirmation', true)
            ->count();

        $attentionCount = PrintJob::where('shop_id', $shop->id)
            ->tap($applyAttentionScope)
            ->count();

        return view('shop.queue.index', compact(
            'shop',
            'jobs',
            'orderGroups',
            'onlinePrinters',
            'pendingConfirmCount',
            'attentionCount',
            'statusFilter'
        ));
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
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
            'failure_reason' => null,
            'queued_at' => now(),
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => 'Job manually re-queued by shop staff.',
            'created_at' => now(),
        ]);

        $job->loadMissing('printer');
        if ($job->printer_id === null || !$job->printer || !$this->routingService->isPrinterEligible($job->printer, $job->configuration ?? [])) {
            $this->routingService->routeJob($job->fresh());
        }
        AuditLog::record('print_job.retried', $request->user(), $job, null, null, $request);

        return back()->with('success', "Print job {$job->job_uid} re-queued.");
    }

    public function confirmJob(Request $request, PrintJob $job): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $job->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant job action forbidden.');
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return back()->withErrors(['job' => 'Completed or cancelled jobs cannot be confirmed.']);
        }

        $printer = $this->routingService->confirmAndPrintWaitingJob($job);
        if (!$printer) {
            return back()->withErrors(['job' => 'No compatible online printer is currently available. Choose another printer below or turn the printer on.']);
        }

        AuditLog::record('print_job.confirmed', $request->user(), $job, null, ['printer_id' => $printer->id], $request);

        return back()->with('success', "Print job {$job->job_uid} confirmed and sent to {$printer->name}.");
    }

    public function rerouteJob(Request $request, PrintJob $job): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $job->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant job action forbidden.');
        }

        if ($job->status === PrintJob::STATUS_COMPLETED) {
            return back()->withErrors(['job' => 'Completed jobs cannot be re-routed.']);
        }

        $validated = $request->validate([
            'printer_id' => ['required', 'integer'],
        ]);

        $targetPrinter = \App\Models\Printer::where('shop_id', $shop->id)
            ->where('id', (int) $validated['printer_id'])
            ->where('is_enabled', true)
            ->whereNotIn('status', [\App\Models\Printer::STATUS_OFFLINE, \App\Models\Printer::STATUS_ERROR])
            ->first();

        if (!$targetPrinter) {
            return back()->withErrors(['job' => 'Selected printer is offline or not available.']);
        }

        $this->routingService->rerouteToPrinter($job, $targetPrinter, 'Shopkeeper chose Print on Another Printer.');
        AuditLog::record('print_job.rerouted', $request->user(), $job, null, ['printer_id' => $targetPrinter->id], $request);

        return back()->with('success', "Print job {$job->job_uid} sent to {$targetPrinter->name}.");
    }

    public function markCompleted(Request $request, PrintJob $job): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $job->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant job action forbidden.');
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return back()->withErrors(['job' => 'Job is already finalized.']);
        }

        $this->routingService->markPrintedManually($job, 'Marked as printed manually by shopkeeper.');
        AuditLog::record('print_job.marked_completed_manual', $request->user(), $job, null, null, $request);

        return back()->with('success', "Print job {$job->job_uid} marked as Printed Done.");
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

        $job->update([
            'status' => PrintJob::STATUS_CANCELLED,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_CANCELLED,
            'message' => 'Job cancelled by shop staff.',
            'created_at' => now(),
        ]);

        return back()->with('success', "Print job {$job->job_uid} cancelled.");
    }
}
