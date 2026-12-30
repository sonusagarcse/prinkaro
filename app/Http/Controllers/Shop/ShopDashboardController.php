<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\Subscription;
use App\Services\RevenueLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShopDashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        $shop->loadCount([
            'staff' => fn ($q) => $q->where('is_active', true),
            'customers',
        ]);

        $revenueSummary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $todaySales = $revenueSummary['today_total_revenue'];
        $tz = $revenueSummary['timezone'];

        $todayOrders = $this->countTodayConfirmedOrders($shop, $tz);

        $pendingCashCount = Order::where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected'])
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
        $onlineAgents = $shop->onlineAgentsCount();
        $quotaService = app(\App\Services\PlanQuotaService::class);
        $mainShop = $quotaService->mainShopForOwner($shop);
        $isBranchShop = (int) $mainShop->id !== (int) $shop->id;
        if ($isBranchShop) {
            app(\App\Services\LicenseService::class)->ensureBranchLicense($shop, $request->user());
        }
        $license = $quotaService->effectiveLatestLicenseForShop($shop);

        $canManageLicense = Gate::allows('manageStaff', $shop);

        $hasPriorTrial = Subscription::where('shop_id', $shop->id)
            ->where('billing_cycle', 'trial')
            ->exists();
        $availableDemoPlan = (!$isBranchShop && !$license && !$hasPriorTrial)
            ? LicensePlan::activeDemoPlan()
            : null;

        $revMode = (string) $request->query('rev_mode', 'all');
        $tz = $revenueSummary['timezone'];
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        $revenueEntries = ShopRevenueEntry::with(['order.customer', 'order.printJobs'])
            ->where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->when(in_array($revMode, [Order::MODE_ONLINE, Order::MODE_CASH], true), fn ($q) => $q->where('payment_mode', $revMode))
            ->latest('recognized_at')
            ->paginate(10, ['*'], 'rev_page')
            ->withQueryString();

        $accessibleShops = $request->user()->accessibleShops();

        $prioritySupport = $quotaService->hasFeature($shop, 'priority_support');
        $branchQuota = $canManageLicense ? $quotaService->branchQuotaFor($request->user()) : null;

        $shop->loadMissing('settings');
        $setupData = $this->buildSetupProgress($shop, $license, $activePrinters, $onlineAgents);
        if (!$setupData['all_done'] && $canManageLicense) {
            return redirect()->route('shop.setup-guide');
        }

        $setupChecklist = $setupData['checklist'];
        $setupDoneCount = $setupData['done_count'];
        $setupAllDone = $setupData['all_done'];

        return view('shop.dashboard', compact(
            'shop',
            'accessibleShops',
            'todaySales',
            'revenueSummary',
            'revenueEntries',
            'revMode',
            'pendingCashCount',
            'todayOrders',
            'queuedJobs',
            'completedJobs',
            'failedJobs',
            'activePrinters',
            'onlineAgents',
            'license',
            'canManageLicense',
            'availableDemoPlan',
            'prioritySupport',
            'branchQuota',
            'isBranchShop',
            'mainShop',
            'setupChecklist',
            'setupDoneCount',
            'setupAllDone'
        ));
    }

    public function setupGuide(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        $shop->loadMissing('settings');

        $activePrinters = $shop->printers()->where('is_enabled', true)->count();
        $onlineAgents = $shop->onlineAgentsCount();
        $quotaService = app(\App\Services\PlanQuotaService::class);
        $license = $quotaService->effectiveLatestLicenseForShop($shop);
        $isBranchShop = $quotaService->isBranchShop($shop);
        $hasPriorTrial = Subscription::where('shop_id', $shop->id)->where('billing_cycle', 'trial')->exists();
        $availableDemoPlan = (!$isBranchShop && !$license && !$hasPriorTrial) ? LicensePlan::activeDemoPlan() : null;

        $setupData = $this->buildSetupProgress($shop, $license, $activePrinters, $onlineAgents);
        $support = \App\Services\SiteSettingsService::getShopSupportSettings();

        return view('shop.setup-guide', [
            'shop' => $shop,
            'license' => $license,
            'availableDemoPlan' => $availableDemoPlan,
            'activePrinters' => $activePrinters,
            'onlineAgents' => $onlineAgents,
            'setupChecklist' => $setupData['checklist'],
            'setupDoneCount' => $setupData['done_count'],
            'setupAllDone' => $setupData['all_done'],
            'whatsappUrl' => $support['whatsapp_url'] ?? null,
        ]);
    }

    public function setupGuideStatus(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        $shop->loadMissing('settings');

        $activePrinters = $shop->printers()->where('is_enabled', true)->count();
        $onlineAgents = $shop->onlineAgentsCount();
        $license = app(\App\Services\PlanQuotaService::class)->effectiveLatestLicenseForShop($shop);
        $setupData = $this->buildSetupProgress($shop, $license, $activePrinters, $onlineAgents);

        return response()->json([
            'done_count' => $setupData['done_count'],
            'total_count' => count($setupData['checklist']),
            'all_done' => $setupData['all_done'],
            'online_agents' => $onlineAgents,
            'active_printers' => $activePrinters,
            'step2_done' => (bool) ($setupData['checklist'][1]['done'] ?? false),
            'step3_done' => (bool) ($setupData['checklist'][2]['done'] ?? false),
            'step4_done' => (bool) ($setupData['checklist'][3]['done'] ?? false),
            'step5_done' => (bool) ($setupData['checklist'][4]['done'] ?? false),
        ]);
    }

    /**
     * @return array{checklist: array<int, array<string, mixed>>, done_count: int, all_done: bool}
     */
    private function buildSetupProgress(Shop $shop, ?License $license, int $activePrinters, int $onlineAgents): array
    {
        $hasValidLicense = $license !== null && $license->isValidForUse();
        $hasAgent = $onlineAgents > 0 || $shop->printAgents()->exists();
        $hasPrinters = $activePrinters > 0;
        $hasRates = $shop->pricingRules()->where('is_active', true)->exists();
        $hasPayMode = ($shop->settings?->online_payment_enabled ?? true) || ($shop->settings?->cash_payment_enabled ?? false);
        $qrReady = (bool) $shop->qr_enabled;

        $checklist = [
            [
                'key' => 'license',
                'title' => 'Activate Plan or Free Demo',
                'subtitle' => $hasValidLicense
                    ? ('Active: ' . ($license->plan?->name ?? 'Plan') . ' (' . $license->license_key . ')')
                    : 'Claim your free trial or purchase a plan to unlock your Windows Agent key.',
                'done' => $hasValidLicense,
                'action_label' => $hasValidLicense ? 'View License' : 'Activate Plan',
                'action_url' => $hasValidLicense ? route('shop.license.index') : route('shop.plans.index'),
            ],
            [
                'key' => 'agent',
                'title' => 'Install Windows Print Agent (.exe)',
                'subtitle' => $onlineAgents > 0
                    ? "{$onlineAgents} Windows Agent Online right now."
                    : ($hasAgent
                        ? 'Windows Agent linked (currently Offline — start EazyPrynt-Agent.exe on your PC to print).'
                        : 'Download & open EazyPrynt-Agent.exe on your shop PC and paste your License Key.'),
                'done' => $hasAgent,
                'action_label' => 'Download Agent (.exe)',
                'action_url' => route('agent.download'),
            ],
            [
                'key' => 'printer',
                'title' => 'Connect & Enable Your Printer',
                'subtitle' => $hasPrinters
                    ? "{$activePrinters} Printer(s) enabled and ready to receive jobs."
                    : 'Once Agent is running, your Windows printers sync automatically. Enable at least 1 printer.',
                'done' => $hasPrinters,
                'action_label' => 'Open Printers',
                'action_url' => route('shop.printers.index'),
            ],
            [
                'key' => 'pricing',
                'title' => 'Check Print Rates & Payment Mode',
                'subtitle' => ($hasRates && $hasPayMode)
                    ? 'Print rates & Cash/Online checkout are configured.'
                    : 'Set B&W, Color & Passport photo rates and choose Cash or Online payment.',
                'done' => $hasRates && $hasPayMode,
                'action_label' => 'Check Rates',
                'action_url' => route('shop.pricing.index'),
            ],
            [
                'key' => 'qr',
                'title' => 'Print & Paste Counter QR Poster',
                'subtitle' => $qrReady
                    ? "QR Portal is Live ({$shop->qr_scans_count} scans)."
                    : 'Enable QR orders and place the printed QR poster on your shop counter.',
                'done' => $qrReady,
                'action_label' => 'Download QR Poster',
                'action_url' => route('shop.qr.index'),
            ],
        ];

        $doneCount = collect($checklist)->where('done', true)->count();

        return [
            'checklist' => $checklist,
            'done_count' => $doneCount,
            'all_done' => $doneCount === count($checklist),
        ];
    }

    public function liveRevenue(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $shop->loadMissing('settings');
        $summary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $tz = $summary['timezone'];
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        $entries = ShopRevenueEntry::with(['order.customer', 'order.printJobs'])
            ->where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->latest('id')
            ->limit(10)
            ->get();

        $recent = $entries->map(fn (ShopRevenueEntry $e) => [
            'id' => (int) $e->id,
            'order_number' => $e->order?->order_number,
            'print_code' => $e->order?->print_code,
            'customer_name' => $e->order?->customer?->name ?: 'Walk-in / Guest',
            'payment_mode' => $e->payment_mode,
            'amount' => (float) $e->amount,
            'revenue_event' => $e->revenue_event,
            'recognized_at' => $e->recognized_at?->setTimezone($tz)->format('h:i:s A'),
            'order_status' => $e->order?->printJobs->first()?->status ?: $e->order?->status,
        ]);

        $latestOnlineId = (int) (ShopRevenueEntry::where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc])
            ->where('payment_mode', Order::MODE_ONLINE)
            ->where('revenue_event', ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED)
            ->max('id') ?? 0);

        if ($request->boolean('active', false)) {
            \Illuminate\Support\Facades\Cache::put("shop_dashboard_active:{$shop->id}", true, 25);
        }

        $pendingCashQuery = Order::with('customer')
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_CASH)
            ->where('approval_status', Order::APPROVAL_PENDING)
            ->whereNotIn('status', ['cancelled', 'rejected']);

        $pendingCashCount = (clone $pendingCashQuery)->count();
        $latestPendingCashId = (int) ((clone $pendingCashQuery)->max('id') ?? 0);
        $recentPendingCash = (clone $pendingCashQuery)
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Order $o) => [
                'id' => (int) $o->id,
                'order_number' => $o->order_number,
                'print_code' => $o->print_code,
                'customer_name' => $o->customer?->name ?: 'Walk-in / Guest',
                'amount' => (float) $o->total_amount,
                'created_at' => $o->created_at?->setTimezone($tz)->format('h:i:s A'),
                'review_url' => route('shop.cash-orders.show', $o),
            ]);

        $counts = [
            'today_orders' => $this->countTodayConfirmedOrders($shop, $tz),
            'pending_cash_count' => $pendingCashCount,
            'queued_jobs' => PrintJob::where('shop_id', $shop->id)
                ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_PRINTING])
                ->count(),
            'completed_jobs' => PrintJob::where('shop_id', $shop->id)
                ->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])
                ->count(),
            'failed_jobs' => PrintJob::where('shop_id', $shop->id)
                ->where('status', PrintJob::STATUS_FAILED)
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'shop_name' => $shop->name,
            'voice_alert_enabled' => (bool) ($shop->settings?->payment_voice_alert_enabled ?? true),
            'latest_online_id' => $latestOnlineId,
            'latest_pending_cash_id' => $latestPendingCashId,
            'summary' => $summary,
            'counts' => $counts,
            'recent' => $recent,
            'recent_pending_cash' => $recentPendingCash,
        ]);
    }

    private function countTodayConfirmedOrders(Shop $shop, string $tz): int
    {
        $startUtc = now($tz)->startOfDay()->utc();
        $endUtc = now($tz)->endOfDay()->utc();

        return Order::where('shop_id', $shop->id)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->whereNotIn('status', ['cancelled', 'rejected', 'failed'])
            ->where(function ($q): void {
                $q->where(function ($online): void {
                    $online->where(function ($m): void {
                        $m->where('payment_mode', Order::MODE_ONLINE)->orWhereNull('payment_mode');
                    })->where('payment_status', 'paid');
                })->orWhere(function ($cash): void {
                    $cash->where('payment_mode', Order::MODE_CASH)
                        ->where('approval_status', Order::APPROVAL_APPROVED);
                });
            })
            ->count();
    }
}
