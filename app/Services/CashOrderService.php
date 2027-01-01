<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderApprovalLog;
use App\Models\OrderItem;
use App\Models\OrderSetting;
use App\Models\OrderStatusLog;
use App\Models\PrintJob;
use App\Models\PrintJobLog;
use App\Models\Shop;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashOrderService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly SmartPrinterRoutingService $routingService,
        private readonly PrintAuthorizationService $authService,
        private readonly RevenueLedgerService $revenueService
    ) {
    }

    public function generateUniquePrintCode(?Shop $shop = null): string
    {
        if ($shop === null) {
            for ($i = 0; $i < 25; $i++) {
                $code = 'PK-' . random_int(100000, 999999);
                if (!Order::where('print_code', $code)->exists()) {
                    return $code;
                }
            }

            return 'PK-' . strtoupper(bin2hex(random_bytes(4)));
        }

        // Serialize per-shop sequential Print Code generation inside the active transaction
        Shop::where('id', $shop->id)->lockForUpdate()->first();

        $existingCodes = Order::where('shop_id', $shop->id)
            ->whereNotNull('print_code')
            ->pluck('print_code');

        $existingMap = [];
        $maxSequential = 0;
        foreach ($existingCodes as $code) {
            $codeStr = (string) $code;
            $existingMap[$codeStr] = true;
            if (preg_match('/^(?:PK-)?([1-9]\d*)$/', $codeStr, $m)) {
                $num = (int) $m[1];
                // Ignore legacy random 6-digit codes (e.g. PK-190668) so shops start cleanly from 1
                if ($num < 100000 && $num > $maxSequential) {
                    $maxSequential = $num;
                }
            }
        }

        $next = $maxSequential + 1;
        while (isset($existingMap[(string) $next])) {
            $next++;
        }

        return (string) $next;
    }

    public function createCashOrder(
        Shop $shop,
        Document|array $documents,
        array $config,
        ?Customer $customer = null,
        ?string $idempotencyKey = null
    ): Order {
        $shop->loadMissing('settings');
        app(PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        if (!($shop->settings?->cash_payment_enabled ?? false)) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Cash payment is not enabled for this shop.',
            ]);
        }

        if ($idempotencyKey) {
            $existing = Order::where('shop_id', $shop->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing->fresh(['items.settings']);
            }
        }

        $rawDocs = is_array($documents) ? array_values($documents) : [$documents];
        $entries = [];
        foreach ($rawDocs as $entry) {
            if ($entry instanceof Document) {
                $entries[] = ['doc' => $entry, 'config' => $config];
            } elseif (is_array($entry) && isset($entry['doc']) && $entry['doc'] instanceof Document) {
                $entries[] = ['doc' => $entry['doc'], 'config' => array_merge($config, $entry['config'] ?? [])];
            }
        }

        $agg = $this->pricingService->aggregateCalculations($shop, $entries, $config);
        $calcs = $agg['items'];
        $summary = $agg['summary'];
        $totalSubtotal = (float) $summary['subtotal'];
        $totalDiscount = (float) $summary['discount_amount'];
        $totalTax = (float) $summary['tax_amount'];
        $grandTotal = (float) $summary['total_amount'];
        $couponId = $summary['coupon_id'];
        $currency = $summary['currency'] ?? 'INR';

        $order = DB::transaction(function () use ($shop, $calcs, $config, $customer, $totalSubtotal, $totalDiscount, $totalTax, $grandTotal, $couponId, $currency, $idempotencyKey): Order {
            app(PlanQuotaService::class)->reserveMonthlyOrderSlot($shop);

            $printCode = $this->generateUniquePrintCode($shop);
            $orderNumber = 'PKO-' . date('Ymd') . '-' . strtoupper(Str::random(6));

            $order = Order::create([
                'order_number' => $orderNumber,
                'print_code' => $printCode,
                'shop_id' => $shop->id,
                'customer_id' => $customer?->id,
                'coupon_id' => $couponId,
                'subtotal' => round($totalSubtotal, 2),
                'discount_amount' => round($totalDiscount, 2),
                'tax_amount' => round($totalTax, 2),
                'total_amount' => round($grandTotal, 2),
                'currency' => $currency,
                'status' => 'awaiting_approval',
                'payment_status' => 'pending',
                'payment_mode' => Order::MODE_CASH,
                'payment_method' => 'cash',
                'approval_status' => Order::APPROVAL_PENDING,
                'print_authorized' => false,
                'source' => 'qr_portal',
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($calcs as $entry) {
                $doc = $entry['doc'];
                $calc = $entry['calc'];
                $itemCfg = $entry['config'] ?? $config;
                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'document_id' => $doc->id,
                    'printer_id' => $itemCfg['printer_id'] ?? null,
                    'service_id' => $itemCfg['service_id'] ?? null,
                    'pages_count' => $calc['selected_pages'],
                    'copies' => $calc['copies'],
                    'sheets_count' => $calc['sheets_count'],
                    'printed_sides_count' => $calc['printed_sides_count'],
                    'unit_price' => $calc['unit_price'],
                    'total_price' => $calc['subtotal'],
                ]);

                OrderSetting::create([
                    'order_item_id' => $item->id,
                    'print_category' => $itemCfg['print_category'] ?? 'pdf',
                    'paper_size' => $itemCfg['paper_size'] ?? 'A4',
                    'print_mode' => $itemCfg['print_mode'] ?? 'bw',
                    'print_side' => $itemCfg['print_side'] ?? 'single',
                    'duplex_edge' => $this->pricingService->resolveEffectiveDuplexEdge(
                        $shop,
                        $doc,
                        $itemCfg['print_side'] ?? 'single',
                        $itemCfg['duplex_edge'] ?? null,
                        $itemCfg['orientation'] ?? null
                    ),
                    'page_range' => $itemCfg['page_range'] ?? 'all',
                    'orientation' => $itemCfg['orientation'] ?? 'auto',
                    'scaling' => $itemCfg['scaling'] ?? 'fit_to_page',
                    'copies' => $calc['copies'],
                    'photo_count_per_sheet' => $itemCfg['photo_count_per_sheet'] ?? null,
                    'photo_dimensions' => $itemCfg['photo_dimensions'] ?? null,
                    'print_configuration_snapshot' => $itemCfg,
                ]);
            }

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'awaiting_approval',
                'note' => "Cash order submitted with Print Code {$printCode}. Awaiting cash collection & shopkeeper approval.",
                'created_at' => now(),
            ]);

            OrderApprovalLog::create([
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'user_id' => null,
                'action' => 'cash_order.submitted',
                'old_status' => null,
                'new_status' => Order::APPROVAL_PENDING,
                'metadata' => [
                    'print_code' => $printCode,
                    'total_amount' => (float) $order->total_amount,
                ],
                'created_at' => now(),
            ]);

            AuditLog::record('cash_order.created', null, $order, null, [
                'shop_id' => $shop->id,
                'print_code' => $printCode,
                'total_amount' => (float) $order->total_amount,
            ]);

            if ($shop->owner_id) {
                $docLabel = count($calcs) > 1
                    ? ($calcs[0]['doc']->original_name . ' (+' . (count($calcs) - 1) . ' more)')
                    : $calcs[0]['doc']->original_name;
                Notification::create([
                    'user_id' => $shop->owner_id,
                    'shop_id' => $shop->id,
                    'type' => 'cash_order.received',
                    'title' => "New Cash Order {$printCode}",
                    'body' => "Customer submitted {$docLabel} (₹" . number_format((float) $order->total_amount, 2) . "). Collect cash and approve before printing.",
                    'data' => ['order_id' => $order->id, 'print_code' => $printCode],
                ]);
            }

            return $order->fresh(['items.document', 'items.settings']);
        });

        return $order;
    }

    /**
     * @return array{found: bool, status_key: string, message: string, order: ?Order}
     */
    public function searchByPrintCode(Shop $shop, string $rawCode, User $actor, ?Request $request = null): array
    {
        $code = strtoupper(trim($rawCode));
        $order = Order::with(['customer', 'items.document', 'items.settings', 'printJobs'])
            ->where('shop_id', $shop->id)
            ->where('print_code', $code)
            ->first();

        AuditLog::record('cash_order.code_searched', $actor, $order, null, [
            'shop_id' => $shop->id,
            'code_query' => $code,
            'found' => $order !== null,
        ], $request);

        if (!$order) {
            return [
                'found' => false,
                'status_key' => 'invalid',
                'message' => 'No order found with this Print Code.',
                'order' => null,
            ];
        }

        if ($order->payment_mode !== Order::MODE_CASH) {
            return [
                'found' => false,
                'status_key' => 'not_cash',
                'message' => 'This Print Code is not associated with a cash order.',
                'order' => $order,
            ];
        }

        if ($order->approval_status === Order::APPROVAL_REJECTED || $order->status === 'rejected') {
            return ['found' => true, 'status_key' => 'rejected', 'message' => 'This order has been rejected.', 'order' => $order];
        }

        if ($order->status === 'cancelled') {
            return ['found' => true, 'status_key' => 'cancelled', 'message' => 'This order has been cancelled.', 'order' => $order];
        }

        $jobStatus = $order->printJobs->first()?->status;
        if ($jobStatus === PrintJob::STATUS_COMPLETED || $jobStatus === PrintJob::STATUS_SUBMITTED_TO_SPOOLER) {
            return ['found' => true, 'status_key' => 'completed', 'message' => 'This order is already completed.', 'order' => $order];
        }
        if (in_array($jobStatus, [PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING], true)) {
            return ['found' => true, 'status_key' => 'printing', 'message' => 'This order is currently printing.', 'order' => $order];
        }

        if ($order->approval_status === Order::APPROVAL_APPROVED) {
            return ['found' => true, 'status_key' => 'approved', 'message' => 'This order has already been approved.', 'order' => $order];
        }

        return ['found' => true, 'status_key' => 'pending', 'message' => 'Order Found — Awaiting Approval.', 'order' => $order];
    }

    /**
     * @return array{order: Order, print_job: PrintJob}
     */
    public function approveCashOrder(Shop $shop, Order $order, User $actor, ?Request $request = null): array
    {
        return DB::transaction(function () use ($shop, $order, $actor, $request): array {
            /** @var Order $locked */
            $locked = Order::with(['items.document', 'items.settings'])
                ->where('id', $order->id)
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->payment_mode !== Order::MODE_CASH) {
                throw ValidationException::withMessages(['order' => 'Only cash orders can be manually approved here.']);
            }

            if ($locked->approval_status === Order::APPROVAL_REJECTED || $locked->status === 'rejected') {
                throw ValidationException::withMessages(['order' => 'Rejected orders cannot be approved or printed.']);
            }

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['order' => 'Cancelled orders cannot be approved.']);
            }

            if ($locked->approval_status === Order::APPROVAL_APPROVED && $locked->print_authorized) {
                $existingJob = PrintJob::where('order_id', $locked->id)->first();
                if ($existingJob) {
                    return ['order' => $locked, 'print_job' => $existingJob];
                }
            }

            if ($locked->approval_status !== Order::APPROVAL_PENDING) {
                throw ValidationException::withMessages(['order' => "Order is not awaiting approval (current: {$locked->approval_status})."]);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages(['document' => 'Order document record is missing.']);
            }
            foreach ($locked->items as $chkItem) {
                $chkDoc = $chkItem->document;
                if (!$chkDoc) {
                    throw ValidationException::withMessages(['document' => 'Order document record is missing.']);
                }
                if (!$chkDoc->stored_path || !Storage::disk('local')->exists($chkDoc->stored_path)) {
                    throw ValidationException::withMessages(['document' => 'Document file is missing from private storage and cannot be approved.']);
                }
            }

            $quotaService = app(PlanQuotaService::class);
            $quotaService->assertShopLicenseAllowsOrders($shop);
            $activeLicense = $quotaService->activeLicenseForShop($shop);
            if ($activeLicense && (!$activeLicense->isValidForUse() || $activeLicense->status !== \App\Models\License::STATUS_ACTIVE)) {
                throw ValidationException::withMessages(['license' => 'Active shop license is required before approving print jobs.']);
            }

            if ($shop->isAgentOfflineForPrinting()) {
                throw ValidationException::withMessages([
                    'agent' => 'Windows Print Agent is currently OFFLINE. Please start EazyPrynt Agent on your counter PC before approving this cash order.',
                ]);
            }

            $now = now();
            $oldApproval = $locked->approval_status;

            $locked->update([
                'payment_status' => 'paid',
                'payment_method' => 'cash',
                'cash_received_at' => $now,
                'cash_received_by' => $actor->id,
                'approval_status' => Order::APPROVAL_APPROVED,
                'approved_at' => $now,
                'approved_by' => $actor->id,
                'print_authorized' => true,
                'print_authorized_at' => $now,
                'status' => 'paid',
            ]);

            $this->authService->assertOrderAuthorizedForPrint($locked->fresh(['items.document', 'shop']), $shop, $activeLicense);

            Invoice::firstOrCreate(
                ['order_id' => $locked->id],
                [
                    'invoice_number' => 'INV-' . date('Ymd') . '-' . str_pad((string) $locked->id, 5, '0', STR_PAD_LEFT),
                    'shop_id' => $shop->id,
                    'subtotal' => $locked->subtotal,
                    'tax_amount' => $locked->tax_amount,
                    'total_amount' => $locked->total_amount,
                    'issued_at' => $now,
                ]
            );

            Transaction::create([
                'shop_id' => $shop->id,
                'order_id' => $locked->id,
                'type' => 'credit',
                'amount' => $locked->total_amount,
                'description' => "Cash received for Print Code {$locked->print_code} ({$locked->order_number})",
                'created_at' => $now,
            ]);

            $firstJob = null;
            foreach ($locked->items as $orderItem) {
                $doc = $orderItem->document;
                $settings = $orderItem->settings;
                $job = PrintJob::firstOrCreate(
                    ['order_id' => $locked->id, 'order_item_id' => $orderItem->id],
                    [
                        'job_uid' => 'PJ-' . date('Ymd') . '-' . strtoupper(Str::random(6)),
                        'shop_id' => $shop->id,
                        'order_item_id' => $orderItem->id,
                        'customer_id' => $locked->customer_id,
                        'document_id' => $doc->id,
                        'printer_id' => $orderItem->printer_id,
                        'status' => PrintJob::STATUS_QUEUED,
                        'pages_count' => $orderItem->pages_count,
                        'copies' => $orderItem->copies,
                        'configuration' => [
                            'print_category' => $settings?->print_category ?? 'pdf',
                            'paper_size' => $settings?->paper_size ?? 'A4',
                            'print_mode' => $settings?->print_mode ?? 'bw',
                            'print_side' => $settings?->print_side ?? 'single',
                            'duplex_edge' => $settings?->duplex_edge ?? (($settings?->print_side ?? 'single') === 'double' ? 'long_edge' : null),
                            'page_range' => $settings?->page_range ?? 'all',
                            'orientation' => $settings?->orientation ?? 'auto',
                            'scaling' => $settings?->scaling ?? 'fit_to_page',
                            // Cash orders are already manually approved by the shopkeeper at counter.
                            'passport_paper_confirmed' => ($settings?->print_category ?? 'pdf') === 'passport_photo',
                        ],
                        'queued_at' => $now,
                    ]
                );

                if ($job->wasRecentlyCreated) {
                    PrintJobLog::create([
                        'print_job_id' => $job->id,
                        'status' => PrintJob::STATUS_QUEUED,
                        'message' => "Cash collected (₹{$locked->total_amount}) and approved by {$actor->name}.",
                        'created_at' => $now,
                    ]);
                    $this->routingService->routeJob($job);
                }
                if (!$firstJob) {
                    $firstJob = $job;
                }
            }

            $this->revenueService->recordCashReceivedAndApproved($locked->fresh(), $actor, $firstJob);

            OrderStatusLog::create([
                'order_id' => $locked->id,
                'from_status' => 'awaiting_approval',
                'to_status' => 'paid',
                'changed_by' => $actor->id,
                'note' => "Cash received and approved for printing ({$locked->print_code}).",
                'created_at' => $now,
            ]);

            OrderApprovalLog::create([
                'order_id' => $locked->id,
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'cash_order.approved',
                'old_status' => $oldApproval,
                'new_status' => Order::APPROVAL_APPROVED,
                'metadata' => [
                    'print_code' => $locked->print_code,
                    'print_job_id' => $job->id,
                    'amount' => (float) $locked->total_amount,
                ],
                'created_at' => $now,
            ]);

            AuditLog::record('cash_order.approved', $actor, $locked, ['approval_status' => $oldApproval], [
                'approval_status' => Order::APPROVAL_APPROVED,
                'print_code' => $locked->print_code,
                'cash_received_by' => $actor->id,
                'print_job_uid' => $job->job_uid,
            ], $request);

            return [
                'order' => $locked->fresh(['items.document', 'items.settings', 'printJobs']),
                'print_job' => $job->fresh(),
            ];
        });
    }

    public function rejectCashOrder(Shop $shop, Order $order, User $actor, ?string $reason = null, ?Request $request = null): Order
    {
        $cleanReason = trim((string) ($reason ?? ''));
        if ($cleanReason === '') {
            $cleanReason = 'Rejected by shopkeeper';
        }

        return DB::transaction(function () use ($shop, $order, $actor, $cleanReason, $request): Order {
            /** @var Order $locked */
            $locked = Order::where('id', $order->id)
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->payment_mode !== Order::MODE_CASH) {
                throw ValidationException::withMessages(['order' => 'Only cash orders can be rejected here.']);
            }

            if ($locked->approval_status !== Order::APPROVAL_PENDING) {
                throw ValidationException::withMessages(['order' => "Cannot reject order in {$locked->approval_status} state."]);
            }

            $oldApproval = $locked->approval_status;
            $now = now();

            $locked->update([
                'approval_status' => Order::APPROVAL_REJECTED,
                'status' => 'rejected',
                'rejected_at' => $now,
                'rejected_by' => $actor->id,
                'rejection_reason' => $cleanReason,
                'print_authorized' => false,
            ]);

            app(PlanQuotaService::class)->releaseMonthlyOrderSlot($shop);
            app(DocumentService::class)->deleteOrderDocumentsNow($locked, 'cash_order_rejected');

            OrderStatusLog::create([
                'order_id' => $locked->id,
                'from_status' => 'awaiting_approval',
                'to_status' => 'rejected',
                'changed_by' => $actor->id,
                'note' => 'Rejected: ' . $cleanReason,
                'created_at' => $now,
            ]);

            OrderApprovalLog::create([
                'order_id' => $locked->id,
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'cash_order.rejected',
                'old_status' => $oldApproval,
                'new_status' => Order::APPROVAL_REJECTED,
                'reason' => $cleanReason,
                'created_at' => $now,
            ]);

            AuditLog::record('cash_order.rejected', $actor, $locked, ['approval_status' => $oldApproval], [
                'approval_status' => Order::APPROVAL_REJECTED,
                'rejection_reason' => $cleanReason,
            ], $request);

            return $locked->fresh();
        });
    }
}
