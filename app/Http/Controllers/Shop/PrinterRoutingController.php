<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Printer;
use App\Models\PrinterRoutingHistory;
use App\Models\PrinterRoutingRule;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Services\PrinterQueueMetricService;
use App\Services\SmartPrinterRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PrinterRoutingController extends Controller
{
    public function __construct(
        private readonly SmartPrinterRoutingService $routingService,
        private readonly PrinterQueueMetricService $metricService
    ) {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $settings = $this->routingService->getOrCreateSettings($shop);
        $this->metricService->recalculateForShop($shop);

        $printers = $shop->printers()
            ->with(['capabilities', 'queueMetric', 'printAgent'])
            ->orderBy('id')
            ->get();

        $serviceType = $request->query('service_type', 'all');
        $rules = PrinterRoutingRule::where('shop_id', $shop->id)
            ->where('service_type', $serviceType)
            ->orderBy('priority')
            ->pluck('priority', 'printer_id')
            ->all();

        $orderedPrinters = $printers->sortBy(fn (Printer $p) => $rules[$p->id] ?? 999)->values();

        $history = PrinterRoutingHistory::with(['printJob', 'selectedPrinter'])
            ->where('shop_id', $shop->id)
            ->latest('id')
            ->limit(25)
            ->get();

        $analytics = $printers->mapWithKeys(function (Printer $p) {
            $jobs = PrintJob::where('printer_id', $p->id);
            $total = (clone $jobs)->count();
            $failed = (clone $jobs)->where('status', PrintJob::STATUS_FAILED)->count();
            $pages = (clone $jobs)->sum('pages_count');

            return [
                $p->id => [
                    'total_jobs' => $total,
                    'total_pages' => $pages,
                    'failure_rate' => $total > 0 ? round(($failed / $total) * 100, 1) : 0,
                ],
            ];
        });

        return view('shop.routing.index', compact(
            'shop',
            'settings',
            'printers',
            'orderedPrinters',
            'serviceType',
            'history',
            'analytics'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'routing_mode' => ['required', 'in:manual,priority,load_balance,round_robin,hybrid'],
            'max_queue_length' => ['required', 'integer', 'min:1', 'max:500'],
            'max_waiting_time' => ['required', 'integer', 'min:60', 'max:86400'],
            'busy_printer_handling' => ['required', 'in:fallback,queue,reject'],
            'offline_printer_handling' => ['required', 'in:fallback,queue,reject'],
            'weight_priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'weight_queue' => ['nullable', 'integer', 'min:0', 'max:100'],
            'weight_wait' => ['nullable', 'integer', 'min:0', 'max:100'],
            'weight_failure' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $settings = $this->routingService->getOrCreateSettings($shop);
        $settings->update([
            'routing_mode' => $validated['routing_mode'],
            'load_balancing_enabled' => $request->boolean('load_balancing_enabled'),
            'round_robin_enabled' => $request->boolean('round_robin_enabled'),
            'priority_routing_enabled' => $request->boolean('priority_routing_enabled'),
            'fallback_enabled' => $request->boolean('fallback_enabled'),
            'manual_approval_required' => $request->boolean('manual_approval_required'),
            'max_queue_length' => $validated['max_queue_length'],
            'max_waiting_time' => $validated['max_waiting_time'],
            'busy_printer_handling' => $validated['busy_printer_handling'],
            'offline_printer_handling' => $validated['offline_printer_handling'],
            'scoring_weights' => [
                'priority' => (int) ($validated['weight_priority'] ?? 25),
                'queue_length' => (int) ($validated['weight_queue'] ?? 30),
                'wait_time' => (int) ($validated['weight_wait'] ?? 30),
                'failure_rate' => (int) ($validated['weight_failure'] ?? 15),
            ],
        ]);

        AuditLog::record('shop.routing_settings_updated', $request->user(), $settings, null, ['mode' => $validated['routing_mode']], $request);

        return back()->with('success', 'Smart printer routing settings updated.');
    }

    public function updatePriorities(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'service_type' => ['required', 'in:all,bw,color,duplex'],
            'printer_ids' => ['required', 'array'],
            'printer_ids.*' => ['integer'],
        ]);

        $validPrinterIds = $shop->printers()->pluck('id')->all();

        foreach ($validated['printer_ids'] as $index => $printerId) {
            if (!in_array((int) $printerId, $validPrinterIds, true)) {
                continue;
            }
            PrinterRoutingRule::updateOrCreate(
                [
                    'shop_id' => $shop->id,
                    'service_type' => $validated['service_type'],
                    'printer_id' => (int) $printerId,
                ],
                [
                    'priority' => $index + 1,
                    'is_enabled' => true,
                ]
            );
        }

        return back()->with('success', 'Printer priority order saved.');
    }
}
