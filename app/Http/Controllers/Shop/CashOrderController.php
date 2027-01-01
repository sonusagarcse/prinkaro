<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Services\CashOrderService;
use App\Services\SmartPrinterRoutingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashOrderController extends Controller
{
    public function __construct(
        private readonly CashOrderService $cashOrderService,
        private readonly SmartPrinterRoutingService $routingService
    ) {
    }

    public function pending(Request $request): View|JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $filter = (string) $request->query('status', 'pending');
        $search = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', 'newest');

        $base = Order::where('shop_id', $shop->id)->where('payment_mode', Order::MODE_CASH);

        $counters = [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('approval_status', Order::APPROVAL_PENDING)->whereNotIn('status', ['cancelled', 'rejected'])->count(),
            'approved' => (clone $base)->where('approval_status', Order::APPROVAL_APPROVED)->count(),
            'printing' => (clone $base)->whereHas('printJobs', fn ($q) => $q->whereIn('status', [PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING]))->count(),
            'completed' => (clone $base)->whereHas('printJobs', fn ($q) => $q->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER]))->count(),
            'rejected' => (clone $base)->where('approval_status', Order::APPROVAL_REJECTED)->count(),
        ];

        $query = Order::with(['customer', 'items.document', 'items.settings', 'printJobs'])
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH);

        match ($filter) {
            'pending' => $query->where('approval_status', Order::APPROVAL_PENDING)->whereNotIn('status', ['cancelled', 'rejected']),
            'approved' => $query->where('approval_status', Order::APPROVAL_APPROVED),
            'rejected' => $query->where('approval_status', Order::APPROVAL_REJECTED),
            'cancelled' => $query->where('status', 'cancelled'),
            'printing' => $query->whereHas('printJobs', fn ($q) => $q->whereIn('status', [PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING])),
            'completed' => $query->whereHas('printJobs', fn ($q) => $q->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])),
            default => null,
        };

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('print_code', 'like', "%{$search}%")
                    ->orWhere('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%"))
                    ->orWhereHas('items.document', fn ($d) => $d->where('original_name', 'like', "%{$search}%"));
            });
        }

        match ($sort) {
            'oldest' => $query->oldest('id'),
            'highest_amount' => $query->orderByDesc('total_amount'),
            'lowest_amount' => $query->orderBy('total_amount'),
            default => $query->latest('id'),
        };

        $orders = $query->paginate(20)->withQueryString();

        if ($request->boolean('partial')) {
            return response()->json([
                'counters' => $counters,
                'rows_html' => view('shop.cash-orders._rows', compact('orders'))->render(),
                'cards_html' => view('shop.cash-orders._cards', compact('orders'))->render(),
            ]);
        }

        return view('shop.cash-orders.pending', compact('shop', 'orders', 'counters', 'filter', 'search', 'sort'));
    }

    public function show(Request $request, Order $order): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $order->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant order access forbidden.');
        }

        $order->load([
            'customer',
            'items.document',
            'items.settings',
            'printJobs.printer.printAgent',
            'approvalLogs.user',
            'cashReceiver',
            'approver',
            'rejector',
        ]);

        $document = $order->items->first()?->document;
        $hasRendered = $document && !empty($document->rendered_pdf_path) && Storage::disk('local')->exists($document->rendered_pdf_path);
        $documentAvailable = $hasRendered || ($document && $document->stored_path && Storage::disk('local')->exists($document->stored_path));
        $agentOffline = $shop->isAgentOfflineForPrinting();

        $jobsByItemId = $order->printJobs->keyBy('order_item_id');
        $routePreviews = [];
        foreach ($order->items as $orderItem) {
            $itemSettings = $orderItem->settings;
            $existingJob = $jobsByItemId->get($orderItem->id);
            if ($existingJob && $existingJob->printer) {
                $routePreviews[$orderItem->id] = [
                    'assigned' => true,
                    'printer' => $existingJob->printer,
                    'status' => in_array($existingJob->status, [PrintJob::STATUS_SUBMITTED_TO_SPOOLER, PrintJob::STATUS_COMPLETED], true) ? 'completed' : 'assigned',
                    'routing_mode' => 'assigned',
                    'reason' => "Assigned to job {$existingJob->job_uid} ({$existingJob->status}).",
                    'queue_jobs' => 0,
                    'est_wait_seconds' => 0,
                    'is_passport_photo' => ($itemSettings?->print_category ?? 'pdf') === 'passport_photo',
                    'is_exclusive_passport' => false,
                    'excluded_passport_printer_name' => null,
                    'manual_duplex_required' => false,
                ];
                continue;
            }

            $cfgArray = [
                'print_category' => $itemSettings?->print_category ?? 'pdf',
                'paper_size' => $itemSettings?->paper_size ?? 'A4',
                'print_mode' => $itemSettings?->print_mode ?? 'bw',
                'print_side' => $itemSettings?->print_side ?? 'single',
                'duplex_edge' => $itemSettings?->duplex_edge,
                'page_range' => $itemSettings?->page_range ?? 'all',
                'orientation' => $itemSettings?->orientation ?? 'auto',
            ];
            $preview = $this->routingService->previewRouteForConfig($shop, $cfgArray, $orderItem->printer_id);
            $preview['assigned'] = false;
            $routePreviews[$orderItem->id] = $preview;
        }

        return view('shop.cash-orders.show', compact('shop', 'order', 'document', 'documentAvailable', 'agentOffline', 'routePreviews'));
    }

    /**
     * Authorize and resolve the private storage path + MIME type for an order document.
     *
     * @return array{path: string, mime: string, filename: string}
     */
    private function resolveAuthorizedOrderDocument(Request $request, Order $order, Document $document): array
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $order->shop_id !== (int) $shop->id || (int) $document->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant document access forbidden.');
        }

        if (!$order->items()->where('document_id', $document->id)->exists()) {
            abort(404, 'Document not linked to this order.');
        }

        $path = (!empty($document->rendered_pdf_path) && Storage::disk('local')->exists($document->rendered_pdf_path))
            ? $document->rendered_pdf_path
            : $document->stored_path;

        if (!$path || !Storage::disk('local')->exists($path)) {
            abort(404, 'Document file not found in private storage.');
        }

        $isRendered = ($path === $document->rendered_pdf_path);
        $mime = $isRendered
            ? (str_ends_with(strtolower($path), '.pdf') ? 'application/pdf' : 'image/png')
            : ($document->mime_type ?: 'application/octet-stream');

        $rawName = basename((string) ($document->original_name ?: 'document'));
        $safeName = preg_replace('/[^\w.\- ()]/u', '_', $rawName) ?: 'document';
        if ($isRendered && str_ends_with(strtolower($path), '.pdf') && !str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName = pathinfo($safeName, PATHINFO_FILENAME) . '.pdf';
        }

        return ['path' => $path, 'mime' => $mime, 'filename' => $safeName];
    }

    public function previewDocument(Request $request, Order $order, Document $document): StreamedResponse
    {
        $resolved = $this->resolveAuthorizedOrderDocument($request, $order, $document);

        return Storage::disk('local')->response($resolved['path'], $resolved['filename'], [
            'Content-Type' => $resolved['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; object-src 'self'; script-src 'none'; frame-ancestors 'self'",
        ]);
    }

    public function downloadDocument(Request $request, Order $order, Document $document): StreamedResponse
    {
        $resolved = $this->resolveAuthorizedOrderDocument($request, $order, $document);

        return Storage::disk('local')->download($resolved['path'], $resolved['filename'], [
            'Content-Type' => $resolved['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(Request $request, Order $order): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $order->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant cash approval forbidden.');
        }

        $res = $this->cashOrderService->approveCashOrder($shop, $order, $request->user(), $request);

        return redirect()
            ->route('shop.cash-orders.show', $order)
            ->with('success', "Cash received (₹" . number_format((float) $res['order']->total_amount, 2) . "). Print job {$res['print_job']->job_uid} authorized & sent to queue!");
    }

    public function reject(Request $request, Order $order): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        if ((int) $order->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant order rejection forbidden.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->cashOrderService->rejectCashOrder($shop, $order, $request->user(), (string) ($validated['rejection_reason'] ?? ''), $request);

        return redirect()
            ->route('shop.cash-orders.show', $order)
            ->with('success', 'Cash order rejected. Printing remains blocked.');
    }
}
