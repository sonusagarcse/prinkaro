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

        $orders = Order::with(['customer', 'items.document', 'printJobs'])
            ->where('shop_id', $shop->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->latest()
            ->paginate(20);

        return view('shop.orders.index', compact('shop', 'orders'));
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

    public function manualPrintForm(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $printers = $shop->printers()->with('capabilities')->where('is_enabled', true)->get();

        return view('shop.manual-print', compact('shop', 'printers'));
    }

    public function manualPrintStore(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $validated = $request->validate([
            'file' => ['required', 'file'],
            'printer_id' => ['nullable', 'integer'],
            'paper_size' => ['required', 'in:A4,A3,Legal,Letter,Custom'],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double'],
            'page_range' => ['nullable', 'string', 'max:120'],
            'copies' => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        $document = $this->documentService->upload($shop, $request->file('file'));
        $calc = $this->pricingService->calculate($shop, $document, $validated);

        $job = DB::transaction(function () use ($shop, $document, $validated, $calc, $request) {
            app(\App\Services\PlanQuotaService::class)->reserveMonthlyOrderSlot($shop);

            $order = Order::create([
                'order_number' => 'PKM-' . date('Ymd') . '-' . strtoupper(Str::random(6)),
                'shop_id' => $shop->id,
                'subtotal' => $calc['subtotal'],
                'discount_amount' => 0,
                'tax_amount' => $calc['tax_amount'],
                'total_amount' => $calc['total_amount'],
                'currency' => $calc['currency'],
                'status' => 'paid',
                'payment_status' => 'paid',
                'source' => 'manual',
            ]);

            $item = OrderItem::create([
                'order_id' => $order->id,
                'document_id' => $document->id,
                'printer_id' => $validated['printer_id'] ?? null,
                'pages_count' => $calc['selected_pages'],
                'copies' => $calc['copies'],
                'sheets_count' => $calc['sheets_count'],
                'printed_sides_count' => $calc['printed_sides_count'],
                'unit_price' => $calc['unit_price'],
                'total_price' => $calc['subtotal'],
            ]);

            OrderSetting::create([
                'order_item_id' => $item->id,
                'paper_size' => $validated['paper_size'],
                'print_mode' => $validated['print_mode'],
                'print_side' => $validated['print_side'],
                'page_range' => $validated['page_range'] ?? 'all',
                'orientation' => 'auto',
                'scaling' => 'fit_to_page',
                'copies' => $calc['copies'],
            ]);

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'paid',
                'changed_by' => $request->user()->id,
                'note' => 'Manual print order created by shop staff.',
                'created_at' => now(),
            ]);

            $job = PrintJob::create([
                'job_uid' => 'PJ-' . date('Ymd') . '-' . strtoupper(Str::random(6)),
                'shop_id' => $shop->id,
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'document_id' => $document->id,
                'printer_id' => $validated['printer_id'] ?? null,
                'status' => PrintJob::STATUS_QUEUED,
                'pages_count' => $calc['selected_pages'],
                'copies' => $calc['copies'],
                'configuration' => [
                    'paper_size' => $validated['paper_size'],
                    'print_mode' => $validated['print_mode'],
                    'print_side' => $validated['print_side'],
                    'page_range' => $validated['page_range'] ?? 'all',
                ],
                'queued_at' => now(),
            ]);

            PrintJobLog::create([
                'print_job_id' => $job->id,
                'status' => PrintJob::STATUS_QUEUED,
                'message' => 'Manual print job queued.',
                'created_at' => now(),
            ]);

            if (!$job->printer_id) {
                $this->routingService->routeJob($job);
            }

            return $job->fresh();
        });

        return redirect()->route('shop.queue.index')->with('success', "Manual print job {$job->job_uid} added to queue.");
    }
}
