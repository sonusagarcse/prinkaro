<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgentBroadcast;
use App\Models\AgentHeartbeat;
use App\Models\DuplexJob;
use App\Models\DuplexProfile;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Notification;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\PrintJob;
use App\Models\PrintJobLog;
use App\Models\Shop;
use App\Services\DuplexJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentController extends Controller
{
    public function __construct(
        private readonly \App\Services\PrinterQueueMetricService $metricService,
        private readonly \App\Services\SmartPrinterRoutingService $routingService,
        private readonly DuplexJobService $duplexJobService
    ) {
    }
    public function connect(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');
        /** @var License $license */
        $license = $request->attributes->get('current_license');

        $validated = $request->validate([
            'agent_name' => ['required', 'string', 'max:150'],
            'version' => ['required', 'string', 'max:32'],
            'system_info' => ['nullable', 'array'],
            'printers' => ['nullable', 'array'],
            'printers.*.name' => ['required', 'string', 'max:180'],
            'printers.*.driver_name' => ['nullable', 'string', 'max:180'],
            'printers.*.port_name' => ['nullable', 'string', 'max:255'],
            'printers.*.is_default' => ['nullable', 'boolean'],
            'printers.*.status' => ['nullable', 'string', 'max:32'],
            'printers.*.supports_color' => ['nullable', 'boolean'],
            'printers.*.supports_duplex' => ['nullable', 'boolean'],
            'printers.*.supported_paper_sizes' => ['nullable', 'array'],
            'printers.*.supported_resolutions' => ['nullable', 'array'],
            'printers.*.max_dpi' => ['nullable', 'integer', 'min:72', 'max:9600'],
        ]);

        $agent = PrintAgent::updateOrCreate(
            ['shop_id' => $shop->id, 'license_device_id' => $device->id],
            [
                'name' => $validated['agent_name'],
                'version' => $validated['version'],
                'status' => PrintAgent::STATUS_ONLINE,
                'last_heartbeat_at' => now(),
                'ip_address' => $request->ip(),
                'system_info' => $validated['system_info'] ?? null,
            ]
        );

        $syncedPrinters = [];
        $maxPrinters = (int) $license->max_printers;

        $pooledShopIds = app(\App\Services\PlanQuotaService::class)->pooledShopIdsForShop($shop, $license);
        DB::transaction(function () use ($shop, $agent, $validated, $maxPrinters, $pooledShopIds, &$syncedPrinters): void {
            $enabledCount = Printer::whereIn('shop_id', $pooledShopIds)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->count();

            foreach ($validated['printers'] ?? [] as $pData) {
                $name = trim((string) $pData['name']);
                $port = isset($pData['port_name']) ? mb_substr((string) $pData['port_name'], 0, 100) : null;
                $hwKey = hash('sha256', strtolower($name) . '|' . strtolower((string) $port));

                $existing = Printer::with('printAgent.device')->where('shop_id', $shop->id)
                    ->where(function ($q) use ($name, $hwKey): void {
                        $q->where('name', $name)->orWhere('device_hardware_key', $hwKey);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($existing
                    && $existing->print_agent_id
                    && (int) $existing->print_agent_id !== (int) $agent->id
                    && $existing->printAgent?->device?->status === LicenseDevice::STATUS_ACTIVE
                    && $existing->printAgent?->last_heartbeat_at?->gt(now()->subMinutes(5))
                ) {
                    continue;
                }

                $shouldEnable = $existing ? $existing->is_enabled : ($enabledCount < $maxPrinters);
                if (!$existing && $shouldEnable) {
                    $enabledCount++;
                }

                $printer = Printer::updateOrCreate(
                    ['shop_id' => $shop->id, 'name' => $existing ? $existing->name : $name],
                    [
                        'print_agent_id' => $agent->id,
                        'driver_name' => isset($pData['driver_name']) ? mb_substr($pData['driver_name'], 0, 180) : null,
                        'port_name' => $port,
                        'device_hardware_key' => $hwKey,
                        'is_default' => (bool) ($pData['is_default'] ?? false),
                        'status' => $pData['status'] ?? Printer::STATUS_UNKNOWN,
                        'is_enabled' => $shouldEnable,
                    ]
                );

                if (!$existing) {
                    PrinterCapability::create([
                        'printer_id' => $printer->id,
                        'supports_color' => (bool) ($pData['supports_color'] ?? false),
                        'supports_duplex' => (bool) ($pData['supports_duplex'] ?? false),
                        'supported_paper_sizes' => $pData['supported_paper_sizes'] ?? ['A4'],
                        'supported_resolutions' => $pData['supported_resolutions'] ?? null,
                        'max_dpi' => $pData['max_dpi'] ?? null,
                    ]);
                } else {
                    $existing->capabilities()?->update([
                        'supported_paper_sizes' => $pData['supported_paper_sizes'] ?? ($existing->capabilities?->supported_paper_sizes ?? ['A4']),
                        'supported_resolutions' => $pData['supported_resolutions'] ?? $existing->capabilities?->supported_resolutions,
                        'max_dpi' => $pData['max_dpi'] ?? $existing->capabilities?->max_dpi,
                    ]);
                }

                $syncedPrinters[] = $printer->load('capabilities');
            }
        });

        $this->routingService->reconcileWaitingJobsOnPrinterOnline($shop);

        return response()->json([
            'success' => true,
            'message' => 'Print agent connected.',
            'data' => [
                'agent_id' => $agent->id,
                'shop' => ['id' => $shop->id, 'name' => $shop->name],
                'printers_synced' => count($syncedPrinters),
                'max_printers' => $maxPrinters,
                'printers' => $syncedPrinters,
                'broadcast' => AgentBroadcast::resolveForShop($shop),
            ],
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        $validated = $request->validate([
            'cpu_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'memory_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'active_jobs_count' => ['nullable', 'integer', 'min:0'],
            'printers_snapshot' => ['nullable', 'array'],
            'printers_snapshot.*.name' => ['required_with:printers_snapshot', 'string', 'max:180'],
            'printers_snapshot.*.status' => ['required_with:printers_snapshot', 'string', 'max:32'],
        ]);

        $agent = PrintAgent::where('shop_id', $shop->id)
            ->where('license_device_id', $device->id)
            ->firstOrFail();

        $agent->update([
            'status' => PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        $device->forceFill(['last_seen_at' => now()])->save();

        AgentHeartbeat::create([
            'print_agent_id' => $agent->id,
            'cpu_percent' => $validated['cpu_percent'] ?? null,
            'memory_percent' => $validated['memory_percent'] ?? null,
            'active_jobs_count' => $validated['active_jobs_count'] ?? 0,
            'printers_snapshot' => $validated['printers_snapshot'] ?? null,
            'created_at' => now(),
        ]);

        $printerRecovered = false;
        foreach ($validated['printers_snapshot'] ?? [] as $snap) {
            if (!empty($snap['name']) && !empty($snap['status'])) {
                $printer = Printer::where('shop_id', $shop->id)
                    ->where('print_agent_id', $agent->id)
                    ->where('name', $snap['name'])
                    ->first()
                    ?? Printer::where('shop_id', $shop->id)
                        ->whereNull('print_agent_id')
                        ->where('name', $snap['name'])
                        ->first();
                if ($printer) {
                    $prev = $printer->status;
                    $printer->update(['status' => $snap['status']]);
                    if ($prev !== Printer::STATUS_ONLINE && $snap['status'] === Printer::STATUS_ONLINE) {
                        $printerRecovered = true;
                    }
                    if ($prev !== Printer::STATUS_OFFLINE && $snap['status'] === Printer::STATUS_OFFLINE) {
                        Notification::create([
                            'user_id' => $shop->owner_id,
                            'shop_id' => $shop->id,
                            'type' => 'printer.offline',
                            'title' => "Printer Offline: {$printer->name}",
                            'body' => "Print agent reported {$printer->name} is offline.",
                        ]);
                    }
                }
            }
        }

        if (
            $printerRecovered
            || PrintJob::where('shop_id', $shop->id)
                ->where('status', PrintJob::STATUS_QUEUED)
                ->where('waiting_for_printer', true)
                ->where('awaiting_confirmation', false)
                ->exists()
        ) {
            $this->routingService->reconcileWaitingJobsOnPrinterOnline($shop);
        }

        $this->metricService->recalculateForShop($shop);

        $pendingCashQuery = Order::with(['items.document', 'customer'])
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected', 'refunded']);

        $pendingCashCount = (clone $pendingCashQuery)->count();
        $pendingCashOrders = (clone $pendingCashQuery)
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (Order $o) => $this->formatCashOrderForAgent($o))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'server_time' => now()->toIso8601String(),
                'pending_cash_count' => $pendingCashCount,
                'pending_cash_orders' => $pendingCashOrders,
                'dashboard_active' => \Illuminate\Support\Facades\Cache::has("shop_dashboard_active:{$shop->id}"),
                'waiting_confirmations' => $this->formatWaitingConfirmationsForAgent($shop),
                'broadcast' => AgentBroadcast::resolveForShop($shop),
            ],
        ]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice|null $device */
        $device = $request->attributes->get('current_device');

        if ($device) {
            PrintAgent::where('shop_id', $shop->id)
                ->where('license_device_id', $device->id)
                ->update(['status' => PrintAgent::STATUS_OFFLINE]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Agent marked offline.',
        ]);
    }

    private function touchAgentPresence(Shop $shop, ?LicenseDevice $device): void
    {
        if (!$device) {
            return;
        }

        $device->forceFill(['last_seen_at' => now()])->save();
        PrintAgent::where('shop_id', $shop->id)
            ->where('license_device_id', $device->id)
            ->update([
                'status' => PrintAgent::STATUS_ONLINE,
                'last_heartbeat_at' => now(),
            ]);
    }

    public function cashOrders(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice|null $device */
        $device = $request->attributes->get('current_device');
        $this->touchAgentPresence($shop, $device);

        $orders = Order::with(['items.document', 'customer'])
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected', 'refunded'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (Order $o) => $this->formatCashOrderForAgent($o))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    public function approveCashOrder(
        Request $request,
        Order $order,
        \App\Services\CashOrderService $cashOrderService
    ): JsonResponse {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $order->shop_id !== (int) $shop->id) {
            return response()->json([
                'success' => false,
                'message' => 'Cross-tenant cash order access denied.',
            ], Response::HTTP_FORBIDDEN);
        }

        $shop->loadMissing('owner');
        if (!$shop->owner) {
            return response()->json([
                'success' => false,
                'message' => 'Shop owner account not found for cash approval.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $cashOrderService->approveCashOrder($shop, $order, $shop->owner, $request);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        \App\Models\AuditLog::record('agent.cash_order_approved', $shop->owner, $order, null, [
            'device_id' => $device->id,
            'device_uid' => $device->device_uid,
            'print_code' => $order->print_code,
        ], $request);

        return response()->json([
            'success' => true,
            'message' => "Cash order {$order->print_code} approved and queued for printing.",
            'data' => [
                'order_number' => $order->order_number,
                'print_code' => $order->print_code,
                'already_approved' => (bool) ($result['already_approved'] ?? false),
                'pending_cash_orders' => $this->pendingCashOrdersPayload($shop),
            ],
        ]);
    }

    public function rejectCashOrder(
        Request $request,
        Order $order,
        \App\Services\CashOrderService $cashOrderService
    ): JsonResponse {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $order->shop_id !== (int) $shop->id) {
            return response()->json([
                'success' => false,
                'message' => 'Cross-tenant cash order access denied.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $shop->loadMissing('owner');
        if (!$shop->owner) {
            return response()->json([
                'success' => false,
                'message' => 'Shop owner account not found for cash rejection.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $rejected = $cashOrderService->rejectCashOrder(
                $shop,
                $order,
                $shop->owner,
                $validated['reason'] ?? 'Rejected at counter via Windows Agent',
                $request
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        \App\Models\AuditLog::record('agent.cash_order_rejected', $shop->owner, $rejected, null, [
            'device_id' => $device->id,
            'device_uid' => $device->device_uid,
            'print_code' => $rejected->print_code,
        ], $request);

        return response()->json([
            'success' => true,
            'message' => "Cash order {$rejected->print_code} rejected.",
            'data' => [
                'order_number' => $rejected->order_number,
                'print_code' => $rejected->print_code,
                'pending_cash_orders' => $this->pendingCashOrdersPayload($shop),
            ],
        ]);
    }

    public function retryJob(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json([
                'success' => false,
                'message' => 'Cross-tenant print job access denied.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (!in_array($job->status, [PrintJob::STATUS_FAILED, PrintJob::STATUS_CANCELLED], true)) {
            return response()->json([
                'success' => false,
                'message' => "Only FAILED or CANCELLED jobs can be retried (current: {$job->status}).",
            ], Response::HTTP_CONFLICT);
        }

        $job->loadMissing('order');
        if (!$job->order || $job->order->payment_status !== 'paid' || $job->order->approval_status === Order::APPROVAL_REJECTED) {
            return response()->json([
                'success' => false,
                'message' => 'Order is not authorized for reprinting.',
            ], Response::HTTP_FORBIDDEN);
        }

        $job->update([
            'status' => PrintJob::STATUS_QUEUED,
            'device_id' => null,
            'failure_reason' => null,
            'queued_at' => now(),
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => "Re-queued from Windows Agent ({$device->device_name}).",
            'created_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Print job {$job->job_uid} re-queued for printing.",
            'data' => [
                'id' => $job->id,
                'job_uid' => $job->job_uid,
                'status' => $job->status,
            ],
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function pendingCashOrdersPayload(Shop $shop)
    {
        return Order::with(['items.document', 'customer'])
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected', 'refunded'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (Order $o) => $this->formatCashOrderForAgent($o))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCashOrderForAgent(Order $order): array
    {
        $firstItem = $order->items->first();
        $docName = $firstItem?->document?->original_name ?? 'Print Document';

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'print_code' => $order->print_code,
            'total_amount' => (float) $order->total_amount,
            'currency' => $order->currency ?: 'INR',
            'customer_name' => $order->customer?->name ?: 'Walk-in Customer',
            'document_name' => $docName,
            'approval_status' => $order->approval_status,
            'created_at' => $order->created_at?->timezone('Asia/Kolkata')->format('h:i A, d M'),
        ];
    }

    public function jobs(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var License $license */
        $license = $request->attributes->get('current_license');
        /** @var LicenseDevice|null $device */
        $device = $request->attributes->get('current_device');
        $this->touchAgentPresence($shop, $device);
        $shop->loadMissing('settings');

        $currentAgentId = $device
            ? PrintAgent::where('shop_id', $shop->id)
                ->where('license_device_id', $device->id)
                ->value('id')
            : null;

        $autoPrint = $shop->settings?->auto_print_enabled ?? true;
        $authService = app(\App\Services\PrintAuthorizationService::class);

        $jobs = PrintJob::with(['document', 'printer', 'order.items.document', 'shop'])
            ->where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_QUEUED)
            ->where('waiting_for_printer', false)
            ->where('awaiting_confirmation', false)
            ->whereDoesntHave('duplexJob', fn ($dq) => $dq->where('duplex_mode', DuplexProfile::MODE_MANUAL))
            ->whereHas('order', function ($q) use ($autoPrint) {
                $q->where('payment_status', 'paid')
                  ->where('approval_status', '!=', \App\Models\Order::APPROVAL_REJECTED);
                if (!$autoPrint) {
                    $q->where('source', 'manual');
                }
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->limit(20)
            ->get()
            ->filter(function (PrintJob $job) use ($authService, $license, $currentAgentId): bool {
                if (!$authService->canDispatchPrintJob($job, $license)) {
                    return false;
                }
                if ($job->printer_id !== null) {
                    $p = $job->printer;
                    $isStrictPassportJob = (($job->configuration['print_category'] ?? 'pdf') === 'passport_photo');
                    if (!$p || !$p->is_enabled || in_array($p->status, [Printer::STATUS_OFFLINE, Printer::STATUS_ERROR], true)) {
                        if ($isStrictPassportJob) {
                            if (!$job->waiting_for_printer) {
                                $job->update(['waiting_for_printer' => true]);
                            }
                            return false;
                        }
                        $queuedAt = $job->queued_at ?? $job->created_at;
                        if ($queuedAt && $queuedAt->gte(now()->subMinutes(PrintJob::AUTO_RECOVER_MAX_AGE_MINUTES))) {
                            $reassigned = $this->routingService->reassignWithFallback($job, 'Assigned printer is offline.');
                            if ($reassigned) {
                                $job->setRelation('printer', $reassigned);
                                $job->printer_id = $reassigned->id;
                            } else {
                                return false;
                            }
                        } else {
                            $job->update(['awaiting_confirmation' => true]);
                            return false;
                        }
                    }
                    $assignedPrinter = $job->printer;
                    if ($currentAgentId && $assignedPrinter && $assignedPrinter->print_agent_id && (int) $assignedPrinter->print_agent_id !== (int) $currentAgentId) {
                        return false;
                    }
                }
                return true;
            })
            ->values()
            ->map(fn (PrintJob $job) => [
                'id' => $job->id,
                'job_uid' => $job->job_uid,
                'print_code' => $job->order?->print_code,
                'order_number' => $job->order?->order_number,
                'printer_name' => $job->printer?->name,
                'strict_printer' => $job->printer_id !== null,
                'pages_count' => $job->pages_count,
                'copies' => $job->copies,
                'configuration' => $job->configuration,
                'document' => [
                    'original_name' => $job->document?->original_name,
                    'mime_type' => $job->document?->mime_type,
                    'file_hash' => $job->document?->file_hash,
                ],
                'queued_at' => $job->queued_at?->toIso8601String(),
            ]);

        $pendingDuplexCount = DuplexJob::where('shop_id', $shop->id)
            ->where('duplex_mode', DuplexProfile::MODE_MANUAL)
            ->whereNotIn('current_stage', [DuplexJob::STAGE_COMPLETED, DuplexJob::STAGE_CANCELLED])
            ->count();

        $pendingCashBase = Order::where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected', 'refunded']);

        $pendingCashCount = (clone $pendingCashBase)->count();
        $latestCashId = $pendingCashCount > 0 ? (int) ((clone $pendingCashBase)->max('id') ?? 0) : 0;

        $waitingConfirmationCount = PrintJob::where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_QUEUED)
            ->where('awaiting_confirmation', true)
            ->count();

        return response()->json([
            'success' => true,
            'data' => $jobs,
            'meta' => [
                'pending_duplex_count' => $pendingDuplexCount,
                'pending_cash_count' => $pendingCashCount,
                'latest_cash_id' => $latestCashId,
                'waiting_confirmation_count' => $waitingConfirmationCount,
                'dashboard_active' => \Illuminate\Support\Facades\Cache::has("shop_dashboard_active:{$shop->id}"),
            ],
        ]);
    }

    /**
     * Format waiting (>5 min) jobs needing shopkeeper confirmation on Windows Agent.
     *
     * @return list<array<string, mixed>>
     */
    private function formatWaitingConfirmationsForAgent(Shop $shop): array
    {
        $waiting = PrintJob::with(['order', 'document'])
            ->where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_QUEUED)
            ->where('awaiting_confirmation', true)
            ->orderBy('id')
            ->limit(10)
            ->get();

        if ($waiting->isEmpty()) {
            return [];
        }

        $onlinePrinters = Printer::with('capabilities')
            ->where('shop_id', $shop->id)
            ->where('is_enabled', true)
            ->whereNotIn('status', [Printer::STATUS_OFFLINE, Printer::STATUS_ERROR])
            ->orderBy('name')
            ->get()
            ->map(fn (Printer $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'supports_color' => (bool) ($p->capabilities?->supports_color),
            ])
            ->values()
            ->all();

        return $waiting->map(function (PrintJob $job) use ($onlinePrinters) {
            $queuedAt = $job->queued_at ?? $job->created_at;
            $cfg = is_array($job->configuration) ? $job->configuration : [];
            $printCategory = (string) ($cfg['print_category'] ?? 'pdf');
            $isGlossyPaperConfirm = $printCategory === 'passport_photo' && empty($cfg['passport_paper_confirmed']);

            return [
                'id' => $job->id,
                'job_uid' => $job->job_uid,
                'print_code' => $job->order?->print_code,
                'order_number' => $job->order?->order_number,
                'document_name' => $job->document?->original_name ?? 'Document',
                'pages_count' => (int) $job->pages_count,
                'copies' => (int) $job->copies,
                'print_mode' => (string) ($cfg['print_mode'] ?? 'bw'),
                'print_category' => $printCategory,
                'confirmation_reason' => $isGlossyPaperConfirm ? 'glossy_paper' : 'stale_wait',
                'alert_message' => $isGlossyPaperConfirm
                    ? 'Passport Photo Order — Load glossy photo paper, then click Print Now.'
                    : 'Waiting job needs confirmation before printing.',
                'wait_minutes' => $queuedAt ? max(1, (int) $queuedAt->diffInMinutes(now())) : 5,
                'online_printers' => $onlinePrinters,
            ];
        })->values()->all();
    }

    public function confirmWaitingJob(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant job access denied.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'printer_id' => ['nullable', 'integer'],
        ]);

        $targetPrinter = null;
        if (!empty($validated['printer_id'])) {
            $targetPrinter = Printer::where('shop_id', $shop->id)
                ->where('id', (int) $validated['printer_id'])
                ->where('is_enabled', true)
                ->whereNotIn('status', [Printer::STATUS_OFFLINE, Printer::STATUS_ERROR])
                ->first();
            if (!$targetPrinter) {
                return response()->json(['success' => false, 'message' => 'Selected printer is offline or unavailable.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $assigned = $this->routingService->confirmAndPrintWaitingJob($job, $targetPrinter);
        if (!$assigned) {
            return response()->json(['success' => false, 'message' => 'No compatible online printer is currently available.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'message' => "Job {$job->job_uid} queued on {$assigned->name}.",
            'data' => [
                'job_uid' => $job->job_uid,
                'printer_name' => $assigned->name,
                'waiting_confirmations' => $this->formatWaitingConfirmationsForAgent($shop),
            ],
        ]);
    }

    public function markJobCompletedManually(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant job access denied.'], Response::HTTP_FORBIDDEN);
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return response()->json(['success' => false, 'message' => "Job is already {$job->status}."], Response::HTTP_CONFLICT);
        }

        $this->routingService->markPrintedManually($job, 'Marked as printed manually from Windows Agent.');
        $job->loadMissing('document');
        app(\App\Services\DocumentService::class)->schedulePostPrintExpiry($job->document, 1);

        return response()->json([
            'success' => true,
            'message' => "Job {$job->job_uid} marked as completed.",
            'data' => [
                'job_uid' => $job->job_uid,
                'waiting_confirmations' => $this->formatWaitingConfirmationsForAgent($shop),
            ],
        ]);
    }

    public function cancelWaitingJob(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant job access denied.'], Response::HTTP_FORBIDDEN);
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return response()->json(['success' => false, 'message' => "Job is already {$job->status}."], Response::HTTP_CONFLICT);
        }

        $job->update([
            'status' => PrintJob::STATUS_CANCELLED,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_CANCELLED,
            'message' => 'Waiting job cancelled from Windows Agent.',
            'created_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Job {$job->job_uid} cancelled.",
            'data' => [
                'job_uid' => $job->job_uid,
                'waiting_confirmations' => $this->formatWaitingConfirmationsForAgent($shop),
            ],
        ]);
    }

    public function acceptJob(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant job access denied.'], Response::HTTP_FORBIDDEN);
        }

        $job->loadMissing('printer');
        $currentAgentId = $device
            ? PrintAgent::where('shop_id', $shop->id)
                ->where('license_device_id', $device->id)
                ->value('id')
            : null;
        if ($currentAgentId && $job->printer && $job->printer->print_agent_id && (int) $job->printer->print_agent_id !== (int) $currentAgentId) {
            return response()->json([
                'success' => false,
                'message' => 'This print job is assigned to a printer on another PC.',
            ], Response::HTTP_CONFLICT);
        }

        $license = $request->attributes->get('current_license');
        $authService = app(\App\Services\PrintAuthorizationService::class);

        $claimed = DB::transaction(function () use ($job, $device, $license, $authService) {
            /** @var PrintJob $locked */
            $locked = PrintJob::with(['order.items.document', 'document', 'shop'])->lockForUpdate()->findOrFail($job->id);
            if ($locked->status !== PrintJob::STATUS_QUEUED) {
                return null;
            }
            if (!$authService->canDispatchPrintJob($locked, $license)) {
                return false;
            }

            $locked->update([
                'status' => PrintJob::STATUS_ASSIGNED,
                'device_id' => $device->id,
                'attempts' => $locked->attempts + 1,
                'started_at' => now(),
            ]);

            PrintJobLog::create([
                'print_job_id' => $locked->id,
                'status' => PrintJob::STATUS_ASSIGNED,
                'message' => "Claimed by device {$device->device_name}.",
                'created_at' => now(),
            ]);

            return $locked->load('document', 'printer');
        });

        if ($claimed === false) {
            return response()->json([
                'success' => false,
                'message' => 'Order is not authorized for printing.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (!$claimed) {
            return response()->json([
                'success' => false,
                'message' => 'Job is no longer available in QUEUED state.',
            ], Response::HTTP_CONFLICT);
        }

        $downloadUrl = URL::temporarySignedRoute(
            'api.v1.agent.jobs.download',
            now()->addMinutes(10),
            ['job' => $claimed->id]
        );

        $docMeta = $this->resolvePrintableDocumentMeta($claimed->document);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $claimed->id,
                'job_uid' => $claimed->job_uid,
                'download_url' => $downloadUrl,
                'file_hash' => $docMeta['hash'],
                'mime_type' => $docMeta['mime'],
                'original_name' => $claimed->document?->original_name,
                'printer_name' => $claimed->printer?->name,
                'copies' => $claimed->copies,
                'configuration' => $claimed->configuration,
            ],
        ]);
    }

    public function downloadJobDocument(Request $request, PrintJob $job): StreamedResponse|JsonResponse
    {
        if (!$request->hasValidSignature()) {
            return response()->json(['success' => false, 'message' => 'Invalid or expired download URL.'], Response::HTTP_FORBIDDEN);
        }

        $job->loadMissing(['order', 'device', 'document']);
        if ($job->status === PrintJob::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Print job was cancelled.'], Response::HTTP_FORBIDDEN);
        }
        if ($job->device_id && $job->device && $job->device->status !== LicenseDevice::STATUS_ACTIVE) {
            return response()->json(['success' => false, 'message' => 'Assigned device is no longer active.'], Response::HTTP_FORBIDDEN);
        }
        if (!$job->order || $job->order->payment_status !== 'paid' || $job->order->approval_status === \App\Models\Order::APPROVAL_REJECTED) {
            return response()->json(['success' => false, 'message' => 'Order is not authorized for download.'], Response::HTTP_FORBIDDEN);
        }

        $doc = $job->document;
        $docMeta = $this->resolvePrintableDocumentMeta($doc);
        if (!$doc || empty($docMeta['path']) || !Storage::disk('local')->exists($docMeta['path'])) {
            return response()->json(['success' => false, 'message' => 'Document not found.'], Response::HTTP_NOT_FOUND);
        }

        return Storage::disk('local')->response($docMeta['path'], basename((string) $doc->original_name), [
            'Content-Type' => $docMeta['mime'],
        ]);
    }

    /**
     * Prefer generated print-ready sheet (e.g. Passport Photo sheet) when present on the Document.
     *
     * @return array{path: ?string, hash: ?string, mime: string}
     */
    private function resolvePrintableDocumentMeta(?\App\Models\Document $doc): array
    {
        if (!$doc) {
            return ['path' => null, 'hash' => null, 'mime' => 'application/pdf'];
        }

        if (!empty($doc->rendered_pdf_path) && Storage::disk('local')->exists($doc->rendered_pdf_path)) {
            $bytes = (string) Storage::disk('local')->get($doc->rendered_pdf_path);
            $mime = str_ends_with(strtolower($doc->rendered_pdf_path), '.pdf') ? 'application/pdf' : 'image/png';
            return [
                'path' => $doc->rendered_pdf_path,
                'hash' => hash('sha256', $bytes),
                'mime' => $mime,
            ];
        }

        return [
            'path' => $doc->stored_path,
            'hash' => $doc->file_hash,
            'mime' => (string) ($doc->mime_type ?: 'application/pdf'),
        ];
    }

    public function updateJobStatus(Request $request, PrintJob $job): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $job->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant job access denied.'], Response::HTTP_FORBIDDEN);
        }

        $job->loadMissing('printer');
        $currentAgentId = $device
            ? PrintAgent::where('shop_id', $shop->id)
                ->where('license_device_id', $device->id)
                ->value('id')
            : null;
        if ($currentAgentId && $job->printer && $job->printer->print_agent_id && (int) $job->printer->print_agent_id !== (int) $currentAgentId) {
            return response()->json([
                'success' => false,
                'message' => 'This print job is assigned to a printer on another PC.',
            ], Response::HTTP_CONFLICT);
        }

        if ($job->device_id !== null && (int) $job->device_id !== (int) $device->id) {
            return response()->json(['success' => false, 'message' => 'Job is assigned to a different device.'], Response::HTTP_FORBIDDEN);
        }

        if (in_array($job->status, [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_CANCELLED], true)) {
            return response()->json(['success' => false, 'message' => "Cannot transition terminal job in {$job->status} state."], Response::HTTP_CONFLICT);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:DOWNLOADING,PRINTING,SUBMITTED_TO_SPOOLER,COMPLETED,FAILED'],
            'spooler_job_id' => ['nullable', 'string', 'max:64'],
            'failure_reason' => ['nullable', 'string', 'max:1000'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $updates = ['status' => $validated['status']];
        if (!empty($validated['spooler_job_id'])) {
            $updates['spooler_job_id'] = $validated['spooler_job_id'];
        }
        if ($validated['status'] === PrintJob::STATUS_FAILED) {
            $updates['failure_reason'] = $validated['failure_reason'] ?? 'Unknown print error';
            Notification::create([
                'user_id' => $shop->owner_id,
                'shop_id' => $shop->id,
                'type' => 'print_job.failed',
                'title' => "Print Job {$job->job_uid} Failed",
                'body' => $updates['failure_reason'],
                'data' => ['print_job_id' => $job->id, 'job_uid' => $job->job_uid],
            ]);
        }
        if (in_array($validated['status'], [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER], true)) {
            $updates['completed_at'] = now();
        }

        $job->update($updates);

        // Sync auto-duplex lifecycle stage alongside hardware PrintJob updates
        $autoStage = match ($validated['status']) {
            PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING => DuplexJob::STAGE_FIRST_PASS_PRINTING,
            PrintJob::STATUS_SUBMITTED_TO_SPOOLER, PrintJob::STATUS_COMPLETED => DuplexJob::STAGE_COMPLETED,
            PrintJob::STATUS_FAILED => DuplexJob::STAGE_FAILED,
            default => null,
        };
        if ($autoStage !== null) {
            DuplexJob::where('print_job_id', $job->id)
                ->where('duplex_mode', DuplexProfile::MODE_AUTO)
                ->update([
                    'first_pass_status' => $autoStage,
                    'current_stage' => $autoStage,
                ]);
        }

        if (in_array($validated['status'], [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER], true)) {
            $job->loadMissing('document');
            app(\App\Services\DocumentService::class)->schedulePostPrintExpiry($job->document, 1);
        }

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => $validated['status'],
            'message' => $validated['message'] ?? $validated['failure_reason'] ?? "Status updated to {$validated['status']}.",
            'metadata' => ['spooler_job_id' => $validated['spooler_job_id'] ?? null],
            'created_at' => now(),
        ]);

        if ($job->printer) {
            $this->metricService->recalculateForPrinter($job->printer);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'job_uid' => $job->job_uid,
                'status' => $job->status,
            ],
        ]);
    }

    public function duplexJobs(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var License $license */
        $license = $request->attributes->get('current_license');
        $authService = app(\App\Services\PrintAuthorizationService::class);

        $jobs = DuplexJob::with(['printJob.order.items.document', 'printJob.document', 'printJob.shop', 'printer.duplexProfile'])
            ->where('shop_id', $shop->id)
            ->where('duplex_mode', DuplexProfile::MODE_MANUAL)
            ->whereNotIn('current_stage', [DuplexJob::STAGE_COMPLETED, DuplexJob::STAGE_CANCELLED])
            ->orderBy('id')
            ->limit(25)
            ->get()
            ->filter(function (DuplexJob $dj) use ($authService, $license): bool {
                $pj = $dj->printJob;
                $order = $pj?->order;
                if (!$pj || !$order || !$pj->document) {
                    return false;
                }
                if ($order->payment_mode === \App\Models\Order::MODE_CASH) {
                    return $authService->canDispatchPrintJob($pj, $license);
                }
                return $order->payment_status === 'paid'
                    && $order->approval_status !== \App\Models\Order::APPROVAL_REJECTED
                    && !in_array($order->status, ['cancelled', 'refunded', 'failed'], true);
            })
            ->values()
            ->map(function (DuplexJob $dj) {
                $profile = $dj->printer?->duplexProfile;
                $docMeta = $this->resolvePrintableDocumentMeta($dj->printJob?->document);
                $downloadUrl = $dj->printJob ? URL::temporarySignedRoute(
                    'api.v1.agent.jobs.download',
                    now()->addMinutes(15),
                    ['job' => $dj->print_job_id]
                ) : null;

                $oddPages = [];
                $evenPages = [];
                for ($p = 1; $p <= (int) $dj->total_pages; $p++) {
                    if ($p % 2 === 1) {
                        $oddPages[] = $p;
                    } else {
                        $evenPages[] = $p;
                    }
                }
                if (($profile?->even_page_order ?? 'normal') === 'reverse') {
                    $evenPages = array_reverse($evenPages);
                }

                return [
                    'id' => $dj->id,
                    'print_job_id' => $dj->print_job_id,
                    'job_uid' => $dj->printJob?->job_uid,
                    'order_number' => $dj->printJob?->order?->order_number,
                    'document_name' => $dj->printJob?->document?->original_name,
                    'file_hash' => $docMeta['hash'],
                    'mime_type' => $docMeta['mime'],
                    'download_url' => $downloadUrl,
                    'printer_id' => $dj->printer_id,
                    'printer_name' => $dj->printer?->name,
                    'total_pages' => $dj->total_pages,
                    'total_sheets' => $dj->total_sheets,
                    'copies' => max(1, (int) ($dj->printJob?->copies ?? 1)),
                    'odd_pages' => $oddPages,
                    'even_pages' => $evenPages,
                    'stage' => $dj->current_stage,
                    'first_pass_status' => $dj->first_pass_status,
                    'second_pass_status' => $dj->second_pass_status,
                    'operator_confirmation' => (bool) $dj->operator_confirmation,
                    'reinsertion_confirmed_at' => $dj->confirmed_at?->toIso8601String(),
                    'configuration' => $dj->printJob?->configuration ?? [],
                    'profile' => $profile ? [
                        'feed_orientation' => $profile->feed_orientation,
                        'feed_edge' => $profile->feed_edge,
                        'binding_edge' => $profile->binding_edge,
                        'even_page_order' => $profile->even_page_order,
                        'paper_orientation' => $profile->paper_orientation,
                        'paper_size' => $profile->paper_size,
                        'input_tray' => $profile->input_tray,
                        'instructions_text' => $profile->formattedInstructions(),
                    ] : null,
                ];
            });

        $pendingDuplexCount = DuplexJob::where('shop_id', $shop->id)
            ->where('duplex_mode', DuplexProfile::MODE_MANUAL)
            ->whereNotIn('current_stage', [DuplexJob::STAGE_COMPLETED, DuplexJob::STAGE_CANCELLED])
            ->count();

        $pendingCashCount = Order::where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected', 'refunded'])
            ->count();

        return response()->json([
            'success' => true,
            'data' => $jobs,
            'meta' => [
                'pending_duplex_count' => $pendingDuplexCount,
                'pending_cash_count' => $pendingCashCount,
                'dashboard_active' => \Illuminate\Support\Facades\Cache::has("shop_dashboard_active:{$shop->id}"),
            ],
        ]);
    }

    public function updateDuplexJobStatus(Request $request, DuplexJob $duplexJob): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $duplexJob->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant duplex job access denied.'], Response::HTTP_FORBIDDEN);
        }

        $duplexJob->loadMissing('printJob');
        if ($duplexJob->printJob?->device_id !== null && (int) $duplexJob->printJob->device_id !== (int) $device->id) {
            return response()->json(['success' => false, 'message' => 'Duplex job is assigned to a different device.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'pass_number' => ['required', 'integer', 'in:1,2'],
            'status' => ['required', 'string', 'in:printing,submitted,completed,failed,cancelled'],
            'error_message' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $updated = $this->duplexJobService->updatePassStatus(
                $duplexJob,
                (int) $validated['pass_number'],
                $validated['status'],
                $validated['error_message'] ?? null
            );
        } catch (\Illuminate\Validation\ValidationException|\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $updated->id,
                'stage' => $updated->current_stage,
                'first_pass_status' => $updated->first_pass_status,
                'second_pass_status' => $updated->second_pass_status,
                'operator_confirmation' => (bool) $updated->operator_confirmation,
            ],
        ]);
    }

    public function confirmDuplexReinsertion(Request $request, DuplexJob $duplexJob): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        /** @var LicenseDevice $device */
        $device = $request->attributes->get('current_device');

        if ((int) $duplexJob->shop_id !== (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Cross-tenant duplex job access denied.'], Response::HTTP_FORBIDDEN);
        }

        $duplexJob->loadMissing('printJob');
        if ($duplexJob->printJob?->device_id !== null && (int) $duplexJob->printJob->device_id !== (int) $device->id) {
            return response()->json(['success' => false, 'message' => 'Duplex job is assigned to a different device.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $updated = $this->duplexJobService->confirmPaperReinserted($duplexJob);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $updated->id,
                'stage' => $updated->current_stage,
                'operator_confirmation' => (bool) $updated->operator_confirmation,
                'reinsertion_confirmed_at' => $updated->confirmed_at?->toIso8601String(),
            ],
        ]);
    }

    public function version(): JsonResponse
    {
        $exePath = \App\Services\AgentReleaseSyncService::resolveBinaryPath();
        if (!file_exists($exePath)) {
            try {
                app(\App\Services\AgentReleaseSyncService::class)->syncFromGitHub(true);
                $exePath = \App\Services\AgentReleaseSyncService::resolveBinaryPath();
            } catch (\Throwable) {
            }
        }

        $sha256 = file_exists($exePath) ? hash_file('sha256', $exePath) : null;
        $latest = (string) \App\Models\SystemSetting::getValue('agent_latest_version', '1.1.1');
        $downloadUrl = route('agent.download');
        $minSupported = (string) config('license.min_agent_version', '1.0.0');

        $crypto = app(\App\Services\LicenseCryptoService::class);
        $manifest = $crypto->signUpdateManifest($latest, $downloadUrl, $sha256, $minSupported);

        $deltaManifest = null;
        $onedirInfo = \App\Services\AgentReleaseSyncService::loadOnedirManifest();
        if ($onedirInfo !== null && $onedirInfo['total_files'] > 0) {
            $deltaManifest = $crypto->signDeltaManifest(
                $onedirInfo['version'],
                route('agent.delta.manifest'),
                $onedirInfo['sha256'],
                route('agent.delta.file'),
                $onedirInfo['total_files'],
                $onedirInfo['total_bytes'],
                $minSupported
            );
        }

        return response()->json([
            'success' => true,
            'data' => [
                'latest_version' => $latest,
                'min_supported_version' => $minSupported,
                'download_url' => $downloadUrl,
                'sha256' => $sha256,
                'release_notes' => "v{$latest}: Latest EazyPrynt Windows Print Agent.",
                'manifest' => $manifest,
                'delta_manifest' => $deltaManifest,
                'public_keys' => $crypto->publicVerificationKeys(),
            ],
        ]);
    }
}
