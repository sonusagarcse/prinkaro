<?php

namespace App\Services;

use App\Models\DuplexJob;
use App\Models\DuplexProfile;
use App\Models\Notification;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrinterQueueMetric;
use App\Models\PrinterRoundRobinCursor;
use App\Models\PrinterRoutingHistory;
use App\Models\PrinterRoutingRule;
use App\Models\PrinterRoutingSetting;
use App\Models\PrintJob;
use App\Models\PrintJobLog;
use App\Models\Shop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SmartPrinterRoutingService
{
    public function __construct(
        private readonly PrinterQueueMetricService $metricService,
        private readonly DuplexJobService $duplexJobService
    ) {
    }

    public function getOrCreateSettings(Shop $shop): PrinterRoutingSetting
    {
        return PrinterRoutingSetting::firstOrCreate(
            ['shop_id' => $shop->id],
            [
                'routing_mode' => PrinterRoutingSetting::MODE_HYBRID,
                'load_balancing_enabled' => true,
                'round_robin_enabled' => true,
                'priority_routing_enabled' => true,
                'fallback_enabled' => true,
                'max_queue_length' => 25,
                'max_waiting_time' => 1800,
                'busy_printer_handling' => 'fallback',
                'offline_printer_handling' => 'fallback',
                'manual_approval_required' => false,
                'scoring_weights' => PrinterRoutingSetting::defaultWeights(),
            ]
        );
    }

    public function routeJob(PrintJob $job, ?int $excludePrinterId = null, bool $isFallback = false): ?Printer
    {
        $shop = Shop::with('settings')->findOrFail($job->shop_id);
        $settings = $this->getOrCreateSettings($shop);
        $config = $job->configuration ?? [];
        $serviceType = $this->resolveServiceType($config);

        return DB::transaction(function () use ($job, $shop, $settings, $config, $serviceType, $excludePrinterId, $isFallback) {
            /** @var PrintJob $lockedJob */
            $lockedJob = PrintJob::lockForUpdate()->findOrFail($job->id);

            // Prevent duplicate physical prints if already sent to spooler or completed
            if (in_array($lockedJob->status, [PrintJob::STATUS_SUBMITTED_TO_SPOOLER, PrintJob::STATUS_COMPLETED], true)) {
                return $lockedJob->printer;
            }

            $printers = Printer::with(['capabilities', 'duplexProfile', 'printAgent', 'queueMetric'])
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->get();

            $needsPaperConfirm = ($config['print_category'] ?? 'pdf') === 'passport_photo'
                && (bool) ($shop->settings?->requiresPassportPaperConfirmation())
                && empty($config['passport_paper_confirmed']);

            // Strict dedicated Passport Photo printer lock: NEVER fall back to another printer
            $dedicatedPassportPrinterId = $this->resolveDedicatedPassportPrinterId($shop, $config, $lockedJob->printer_id);
            if ($dedicatedPassportPrinterId !== null) {
                $dedicated = $printers->firstWhere('id', $dedicatedPassportPrinterId);
                if ($dedicated && $this->isPrinterEligible($dedicated, $config, null, $shop)) {
                    if ($needsPaperConfirm) {
                        $this->pausePassportJobForPaperConfirmation($shop, $lockedJob, $dedicated);
                        return null;
                    }
                    $this->assignPrinter(
                        $shop,
                        $lockedJob,
                        $dedicated,
                        'passport_dedicated',
                        0.0,
                        "Dedicated Passport Photo printer '{$dedicated->name}' selected (fallback disabled).",
                        false
                    );
                    return $dedicated;
                }

                $lockedJob->update([
                    'printer_id' => $dedicated ? $dedicated->id : $dedicatedPassportPrinterId,
                    'waiting_for_printer' => true,
                ]);
                $this->recordHistory(
                    $shop,
                    $lockedJob,
                    null,
                    'passport_dedicated',
                    null,
                    'Dedicated Passport Photo printer is offline/unavailable (fallback blocked).',
                    false
                );
                $this->notifyOwner(
                    $shop,
                    'routing.passport_printer_offline',
                    'Passport Printer Offline',
                    "Passport job {$lockedJob->job_uid} is waiting because the dedicated Passport Printer is offline. Fallback to other printers is blocked."
                );
                return null;
            }

            $eligible = $this->filterEligiblePrinters($printers, $config, $excludePrinterId, $shop);

            if ($eligible->isEmpty()) {
                $hasEnabledPrinters = $printers->where('is_enabled', true)->isNotEmpty();
                $lockedJob->update([
                    'printer_id' => null,
                    'waiting_for_printer' => $hasEnabledPrinters,
                ]);
                $this->recordHistory($shop, $lockedJob, null, $settings->routing_mode, null, 'No compatible online printer available.', $isFallback);
                $this->notifyOwner($shop, 'routing.no_compatible_printer', 'No Compatible Printer Available', "Job {$lockedJob->job_uid} could not be routed to any online compatible printer.");
                return null;
            }

            // For B&W jobs, prefer dedicated B&W printers if available (keep Color printers as fallback)
            if (($config['print_mode'] ?? 'bw') === 'bw') {
                $bwOnly = $eligible->filter(fn (Printer $p) => !($p->capabilities?->supports_color))->values();
                if ($bwOnly->isNotEmpty()) {
                    $eligible = $bwOnly;
                }
            }

            // Refresh queue metrics for eligible printers
            foreach ($eligible as $p) {
                $metric = $this->metricService->recalculateForPrinter($p);
                $p->setRelation('queueMetric', $metric);
            }

            // Filter by max_queue_length / max_waiting_time if configured
            $underThreshold = $eligible->filter(function (Printer $p) use ($settings) {
                $m = $p->queueMetric;
                $totalQ = ($m?->pending_jobs ?? 0) + ($m?->active_jobs ?? 0);
                $wait = $m?->estimated_wait_seconds ?? 0;
                return $totalQ < $settings->max_queue_length && $wait <= $settings->max_waiting_time;
            })->values();

            if ($underThreshold->isEmpty()) {
                $this->notifyOwner($shop, 'routing.queue_threshold_exceeded', 'Printer Queue Threshold Exceeded', "All eligible printers exceeded max queue ({$settings->max_queue_length}) or wait time.");
                if ($settings->busy_printer_handling === 'reject') {
                    $this->recordHistory($shop, $lockedJob, null, $settings->routing_mode, null, 'Rejected: all eligible printers exceed queue limits.', $isFallback);
                    return null;
                }
                $candidates = $eligible;
            } else {
                $candidates = $underThreshold;
            }

            // Manual mode: respect requested printer if eligible
            $mode = $settings->routing_mode;
            if ($lockedJob->printer_id && !$isFallback && $mode === PrinterRoutingSetting::MODE_MANUAL) {
                $manual = $candidates->firstWhere('id', $lockedJob->printer_id);
                if ($manual) {
                    $this->assignPrinter($shop, $lockedJob, $manual, $mode, 0.0, 'Manual printer assignment.', false);
                    return $manual;
                }
                if (!$settings->fallback_enabled) {
                    $this->recordHistory($shop, $lockedJob, null, $mode, null, 'Manual printer unavailable and fallback disabled.', false);
                    return null;
                }
                $isFallback = true;
            }

            [$selected, $score, $reason] = $this->selectPrinterByMode($shop, $candidates, $mode, $serviceType, $settings);

            if (!$selected) {
                return null;
            }

            if ($needsPaperConfirm) {
                $this->pausePassportJobForPaperConfirmation($shop, $lockedJob, $selected);
                return null;
            }

            $this->assignPrinter($shop, $lockedJob, $selected, $mode, $score, $reason, $isFallback);

            if ($isFallback) {
                $this->notifyOwner($shop, 'routing.fallback_used', 'Automatic Printer Fallback Used', "Job {$lockedJob->job_uid} was automatically routed to {$selected->name}.");
            }

            return $selected;
        });
    }

    public function reassignWithFallback(PrintJob $job, string $reason): ?Printer
    {
        if (in_array($job->status, [PrintJob::STATUS_SUBMITTED_TO_SPOOLER, PrintJob::STATUS_COMPLETED], true)) {
            return null;
        }

        $shop = Shop::with('settings')->find($job->shop_id);
        $config = $job->configuration ?? [];
        if ($shop && $this->resolveDedicatedPassportPrinterId($shop, $config, $job->printer_id) !== null) {
            $job->update([
                'waiting_for_printer' => true,
            ]);
            PrintJobLog::create([
                'print_job_id' => $job->id,
                'status' => PrintJob::STATUS_QUEUED,
                'message' => "Automatic fallback blocked: Passport Photo job is locked to its dedicated printer ({$reason}).",
                'created_at' => now(),
            ]);
            $this->notifyOwner(
                $shop,
                'routing.passport_printer_offline',
                'Passport Printer Offline',
                "Passport job {$job->job_uid} stayed queued because fallback to another printer is disabled."
            );
            return null;
        }

        $failedPrinterId = $job->printer_id;
        $job->update([
            'printer_id' => null,
            'status' => PrintJob::STATUS_QUEUED,
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => "Automatic fallback triggered: {$reason}",
            'created_at' => now(),
        ]);

        return $this->routeJob($job->fresh(), $failedPrinterId, true);
    }

    /**
     * Resolve the pinned dedicated Passport Photo printer ID for a passport job, if configured.
     */
    public function resolveDedicatedPassportPrinterId(Shop $shop, array $config, ?int $jobPrinterId = null): ?int
    {
        if (($config['print_category'] ?? 'pdf') !== 'passport_photo') {
            return null;
        }

        $shop->loadMissing('settings');
        $configuredId = (int) ($shop->settings?->effectivePassportConfig()['passport_printer_id'] ?? 0);
        if ($configuredId > 0) {
            return $configuredId;
        }

        return ($jobPrinterId && $jobPrinterId > 0) ? $jobPrinterId : null;
    }

    /**
     * Check whether the shop currently has at least one enabled online printer compatible with the job config.
     * For Passport Photo jobs with a dedicated printer configured, checks ONLY that dedicated printer.
     * Shops with zero enabled printers yet return true so initial onboarding/testing flows remain unblocked.
     */
    public function hasCompatibleOnlinePrinter(Shop $shop, array $config): bool
    {
        $shop->loadMissing('settings');
        $enabledPrinters = Printer::with(['capabilities', 'duplexProfile', 'printAgent'])
            ->where('shop_id', $shop->id)
            ->where('is_enabled', true)
            ->get();

        if ($enabledPrinters->isEmpty()) {
            return true;
        }

        $dedicatedPassportId = $this->resolveDedicatedPassportPrinterId(
            $shop,
            $config,
            isset($config['printer_id']) ? (int) $config['printer_id'] : null
        );
        if ($dedicatedPassportId !== null) {
            $dedicated = $enabledPrinters->firstWhere('id', $dedicatedPassportId);
            return $dedicated ? $this->isPrinterEligible($dedicated, $config, null, $shop) : false;
        }

        return $enabledPrinters->contains(fn (Printer $p) => $this->isPrinterEligible($p, $config, null, $shop));
    }

    /**
     * Exclude the dedicated Passport Printer from normal (non-passport) jobs when Passport Only mode is ON.
     */
    private function isExcludedAsExclusivePassportPrinter(Shop $shop, Printer $printer, array $config): bool
    {
        if (($config['print_category'] ?? 'pdf') === 'passport_photo') {
            return false;
        }

        $shop->loadMissing('settings');
        $cfg = $shop->settings?->effectivePassportConfig() ?? [];
        $passportPrinterId = (int) ($cfg['passport_printer_id'] ?? 0);

        return !empty($cfg['passport_printer_exclusive']) && $passportPrinterId > 0 && $passportPrinterId === (int) $printer->id;
    }

    /**
     * Check if a single printer is enabled, online, and capable of handling the given configuration.
     */
    public function isPrinterEligible(Printer $p, array $config, ?int $excludePrinterId = null, ?Shop $shop = null): bool
    {
        $paperSize = $config['paper_size'] ?? 'A4';
        $printMode = $config['print_mode'] ?? 'bw';
        $printSide = $config['print_side'] ?? 'single';

        if ($excludePrinterId && (int) $p->id === (int) $excludePrinterId) {
            return false;
        }
        if ($shop !== null && $this->isExcludedAsExclusivePassportPrinter($shop, $p, $config)) {
            return false;
        }
        if (!$p->is_enabled) {
            return false;
        }
        if (in_array($p->status, [Printer::STATUS_OFFLINE, Printer::STATUS_ERROR], true)) {
            return false;
        }
        // Check authorized agent connection freshness if printer is linked to an agent
        if ($p->print_agent_id && $p->printAgent) {
            if ($p->printAgent->status !== PrintAgent::STATUS_ONLINE) {
                return false;
            }
            if ($p->printAgent->last_heartbeat_at && $p->printAgent->last_heartbeat_at->lt(now()->subMinutes(5))) {
                return false;
            }
        }

        $caps = $p->capabilities;
        $duplexProfile = $p->duplexProfile;
        if ($caps) {
            if ($printMode === 'color' && !$caps->supports_color) {
                return false;
            }
            if (in_array($printMode, ['bw', 'grayscale'], true) && !($caps->supports_bw ?? true)) {
                return false;
            }
            if ($printSide === 'double') {
                $hasAuto = (bool) $caps->supports_duplex;
                $hasManual = (bool) ($duplexProfile?->isManualDuplexReady());
                if (!$hasAuto && !$hasManual) {
                    return false;
                }
            }
            if (!empty($caps->supported_paper_sizes) && !in_array($paperSize, $caps->supported_paper_sizes, true)) {
                if (!($paperSize === '4x6' && in_array('A4', $caps->supported_paper_sizes, true))) {
                    return false;
                }
            }
        } elseif ($printSide === 'double' && !($duplexProfile?->isManualDuplexReady())) {
            return false;
        }

        return true;
    }

    /**
     * @param  Collection<int, Printer>  $printers
     * @return Collection<int, Printer>
     */
    private function filterEligiblePrinters(Collection $printers, array $config, ?int $excludePrinterId = null, ?Shop $shop = null): Collection
    {
        return $printers
            ->filter(fn (Printer $p) => $this->isPrinterEligible($p, $config, $excludePrinterId, $shop))
            ->values();
    }

    /**
     * Read-only prediction of which printer a job config will route to using the exact live routing rules
     * (does not mutate jobs, history, metrics, or round-robin cursor).
     *
     * @return array{
     *     printer: ?Printer,
     *     status: string,
     *     routing_mode: string,
     *     reason: string,
     *     queue_jobs: int,
     *     est_wait_seconds: int,
     *     is_passport_photo: bool,
     *     is_exclusive_passport: bool,
     *     excluded_passport_printer_name: ?string,
     *     manual_duplex_required: bool
     * }
     */
    public function previewRouteForConfig(Shop $shop, array $config, ?int $requestedPrinterId = null): array
    {
        $shop->loadMissing('settings');
        $settings = $this->getOrCreateSettings($shop);
        $serviceType = $this->resolveServiceType($config);
        $isPassport = ($config['print_category'] ?? 'pdf') === 'passport_photo';
        $pCfg = $shop->settings?->effectivePassportConfig() ?? [];
        $passportPrinterId = (int) ($pCfg['passport_printer_id'] ?? 0);
        $isExclusive = !empty($pCfg['passport_printer_exclusive']) && $passportPrinterId > 0;

        $printers = Printer::with(['capabilities', 'duplexProfile', 'printAgent', 'queueMetric'])
            ->where('shop_id', $shop->id)
            ->get();

        $excludedPassportPrinterName = null;
        if (!$isPassport && $isExclusive) {
            $excludedPrinter = $printers->firstWhere('id', $passportPrinterId);
            $excludedPassportPrinterName = $excludedPrinter?->name;
        }

        $baseResult = [
            'printer' => null,
            'status' => 'unavailable',
            'routing_mode' => $settings->routing_mode,
            'reason' => 'No compatible online printer available.',
            'queue_jobs' => 0,
            'est_wait_seconds' => 0,
            'is_passport_photo' => $isPassport,
            'is_exclusive_passport' => $isExclusive,
            'excluded_passport_printer_name' => $excludedPassportPrinterName,
            'manual_duplex_required' => false,
        ];

        $formatPrinterResult = function (Printer $p, string $mode, string $reason) use ($baseResult, $config): array {
            $m = $p->queueMetric;
            $queueJobs = (int) (($m?->pending_jobs ?? 0) + ($m?->active_jobs ?? 0));
            $waitSec = (int) ($m?->estimated_wait_seconds ?? 0);
            $manualDuplex = ($config['print_side'] ?? 'single') === 'double'
                && !((bool) ($p->capabilities?->supports_duplex));

            return array_merge($baseResult, [
                'printer' => $p,
                'status' => 'ready',
                'routing_mode' => $mode,
                'reason' => $reason,
                'queue_jobs' => $queueJobs,
                'est_wait_seconds' => $waitSec,
                'manual_duplex_required' => $manualDuplex,
            ]);
        };

        $dedicatedPassportPrinterId = $this->resolveDedicatedPassportPrinterId($shop, $config, $requestedPrinterId);
        if ($dedicatedPassportPrinterId !== null) {
            $dedicated = $printers->firstWhere('id', $dedicatedPassportPrinterId);
            if ($dedicated && $this->isPrinterEligible($dedicated, $config, null, $shop)) {
                return $formatPrinterResult(
                    $dedicated,
                    'passport_dedicated',
                    "Dedicated Passport Photo printer '{$dedicated->name}' (fallback blocked)."
                );
            }

            return array_merge($baseResult, [
                'printer' => $dedicated,
                'status' => 'offline',
                'routing_mode' => 'passport_dedicated',
                'reason' => $dedicated
                    ? "Dedicated Passport Printer '{$dedicated->name}' is offline/unavailable (fallback blocked)."
                    : 'Dedicated Passport Printer is unavailable (fallback blocked).',
            ]);
        }

        $eligible = $this->filterEligiblePrinters($printers, $config, null, $shop);
        if ($eligible->isEmpty()) {
            if ($excludedPassportPrinterName !== null && ($config['print_mode'] ?? 'bw') === 'color') {
                return array_merge($baseResult, [
                    'reason' => "No normal Color printer online ('{$excludedPassportPrinterName}' is locked to Passport Only).",
                ]);
            }
            return $baseResult;
        }

        $bwPreferred = false;
        if (($config['print_mode'] ?? 'bw') === 'bw') {
            $bwOnly = $eligible->filter(fn (Printer $p) => !($p->capabilities?->supports_color))->values();
            if ($bwOnly->isNotEmpty()) {
                $eligible = $bwOnly;
                $bwPreferred = true;
            }
        }

        $underThreshold = $eligible->filter(function (Printer $p) use ($settings) {
            $m = $p->queueMetric;
            $totalQ = ($m?->pending_jobs ?? 0) + ($m?->active_jobs ?? 0);
            $wait = $m?->estimated_wait_seconds ?? 0;
            return $totalQ < $settings->max_queue_length && $wait <= $settings->max_waiting_time;
        })->values();

        if ($underThreshold->isEmpty()) {
            if ($settings->busy_printer_handling === 'reject') {
                return array_merge($baseResult, [
                    'reason' => "All eligible printers exceed max queue limit ({$settings->max_queue_length} jobs).",
                ]);
            }
            $candidates = $eligible;
        } else {
            $candidates = $underThreshold;
        }

        $mode = $settings->routing_mode;
        if ($requestedPrinterId && $mode === PrinterRoutingSetting::MODE_MANUAL) {
            $manual = $candidates->firstWhere('id', $requestedPrinterId);
            if ($manual) {
                return $formatPrinterResult($manual, $mode, 'Manual printer assignment.');
            }
            if (!$settings->fallback_enabled) {
                return array_merge($baseResult, [
                    'reason' => 'Assigned manual printer is unavailable and fallback is disabled.',
                ]);
            }
        }

        [$selected, , $reason] = $this->selectPrinterByMode($shop, $candidates, $mode, $serviceType, $settings, true);
        if (!$selected) {
            return $baseResult;
        }

        if ($bwPreferred) {
            $reason = "B&W printer preferred • {$reason}";
        }

        return $formatPrinterResult($selected, $mode, $reason);
    }

    /**
     * @param  Collection<int, Printer>  $candidates
     * @return array{0: ?Printer, 1: float, 2: string}
     */
    private function selectPrinterByMode(
        Shop $shop,
        Collection $candidates,
        string $mode,
        string $serviceType,
        PrinterRoutingSetting $settings,
        bool $dryRun = false
    ): array {
        $priorities = $this->getPriorityMap($shop, $serviceType);

        if ($mode === PrinterRoutingSetting::MODE_PRIORITY) {
            $sorted = $candidates->sortBy([
                fn (Printer $a, Printer $b) => ($priorities[$a->id] ?? 999) <=> ($priorities[$b->id] ?? 999),
                fn (Printer $a, Printer $b) => $a->id <=> $b->id,
            ])->values();
            $pick = $sorted->first();
            $prio = $priorities[$pick->id] ?? 999;
            return [$pick, (float) $prio, "Priority routing selected {$pick->name} (priority #{$prio})."];
        }

        if ($mode === PrinterRoutingSetting::MODE_LOAD_BALANCE) {
            $sorted = $candidates->sortBy([
                fn (Printer $a, Printer $b) => ($a->queueMetric?->estimated_wait_seconds ?? 0) <=> ($b->queueMetric?->estimated_wait_seconds ?? 0),
                fn (Printer $a, Printer $b) => ($a->queueMetric?->pending_jobs ?? 0) <=> ($b->queueMetric?->pending_jobs ?? 0),
                fn (Printer $a, Printer $b) => $a->id <=> $b->id,
            ])->values();
            $pick = $sorted->first();
            $q = $pick->queueMetric?->pending_jobs ?? 0;
            $w = $pick->queueMetric?->estimated_wait_seconds ?? 0;
            return [$pick, (float) $w, "Load balancing selected {$pick->name} (queue: {$q}, est wait: {$w}s)."];
        }

        if ($mode === PrinterRoutingSetting::MODE_ROUND_ROBIN) {
            $sorted = $candidates->sortBy('id')->values();
            if ($dryRun) {
                $cursor = PrinterRoundRobinCursor::where('shop_id', $shop->id)
                    ->where('service_type', $serviceType)
                    ->first();
                $lastId = $cursor?->last_selected_printer_id;
                $pick = $sorted->first(fn (Printer $p) => $lastId === null || $p->id > $lastId) ?? $sorted->first();
                return [$pick, 1.0, "Round robin next printer: {$pick->name}."];
            }

            $cursor = PrinterRoundRobinCursor::lockForUpdate()->firstOrCreate(
                ['shop_id' => $shop->id, 'service_type' => $serviceType],
                ['last_selected_printer_id' => null, 'updated_at' => now()]
            );

            $lastId = $cursor->last_selected_printer_id;
            $pick = $sorted->first(fn (Printer $p) => $lastId === null || $p->id > $lastId) ?? $sorted->first();

            $cursor->update([
                'last_selected_printer_id' => $pick->id,
                'updated_at' => now(),
            ]);

            return [$pick, 1.0, "Round robin selected {$pick->name} (cursor updated)."];
        }

        // Hybrid Smart Routing (lowest score wins)
        $weights = $settings->scoring_weights ?? PrinterRoutingSetting::defaultWeights();
        $wPrio = (float) ($weights['priority'] ?? 25);
        $wQueue = (float) ($weights['queue_length'] ?? 30);
        $wWait = (float) ($weights['wait_time'] ?? 30);
        $wFail = (float) ($weights['failure_rate'] ?? 15);

        $scored = $candidates->map(function (Printer $p) use ($priorities, $wPrio, $wQueue, $wWait, $wFail) {
            $m = $p->queueMetric;
            $prio = $priorities[$p->id] ?? 10;
            $pending = ($m?->pending_jobs ?? 0) + ($m?->active_jobs ?? 0);
            $waitMin = ($m?->estimated_wait_seconds ?? 0) / 60.0;
            $totalToday = ($m?->completed_today ?? 0) + ($m?->failed_today ?? 0);
            $failRate = $totalToday > 0 ? (($m?->failed_today ?? 0) / $totalToday) : 0.0;

            $score = ($prio * $wPrio * 0.1)
                + ($pending * $wQueue * 0.5)
                + ($waitMin * $wWait * 0.4)
                + ($failRate * $wFail * 10);

            return ['printer' => $p, 'score' => round($score, 2)];
        })->sortBy([
            fn ($a, $b) => $a['score'] <=> $b['score'],
            fn ($a, $b) => $a['printer']->id <=> $b['printer']->id,
        ])->values();

        $best = $scored->first();
        /** @var Printer $pick */
        $pick = $best['printer'];
        return [$pick, (float) $best['score'], "Hybrid smart routing selected {$pick->name} (score: {$best['score']})."];
    }

    private function assignPrinter(
        Shop $shop,
        PrintJob $job,
        Printer $printer,
        string $mode,
        float $score,
        string $reason,
        bool $isFallback
    ): void {
        $job->update([
            'printer_id' => $printer->id,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => $job->status,
            'message' => $reason,
            'metadata' => ['printer_id' => $printer->id, 'routing_mode' => $mode, 'score' => $score],
            'created_at' => now(),
        ]);

        $this->recordHistory($shop, $job, $printer->id, $mode, $score, $reason, $isFallback);
        $this->duplexJobService->ensureDuplexJobForPrintJob($job, $printer);
        $this->metricService->recalculateForPrinter($printer);
    }

    private function recordHistory(
        Shop $shop,
        PrintJob $job,
        ?int $printerId,
        string $mode,
        ?float $score,
        string $reason,
        bool $fallbackUsed
    ): void {
        PrinterRoutingHistory::create([
            'shop_id' => $shop->id,
            'print_job_id' => $job->id,
            'selected_printer_id' => $printerId,
            'routing_mode' => $mode,
            'routing_score' => $score,
            'routing_reason' => $reason,
            'fallback_used' => $fallbackUsed,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function getPriorityMap(Shop $shop, string $serviceType): array
    {
        $specific = PrinterRoutingRule::where('shop_id', $shop->id)
            ->where('service_type', $serviceType)
            ->where('is_enabled', true)
            ->pluck('priority', 'printer_id')
            ->all();

        if (!empty($specific)) {
            return $specific;
        }

        return PrinterRoutingRule::where('shop_id', $shop->id)
            ->where('service_type', 'all')
            ->where('is_enabled', true)
            ->pluck('priority', 'printer_id')
            ->all();
    }

    private function resolveServiceType(array $config): string
    {
        if (($config['print_side'] ?? 'single') === 'double') {
            return 'duplex';
        }
        if (($config['print_mode'] ?? 'bw') === 'color') {
            return 'color';
        }
        return 'bw';
    }

    /**
     * When a printer comes back online, auto-route fresh jobs (<= 5 min old)
     * and flag older waiting jobs (> 5 min old) for shopkeeper confirmation.
     *
     * @return array{auto_routed: int, flagged_for_confirmation: int}
     */
    public function reconcileWaitingJobsOnPrinterOnline(Shop $shop): array
    {
        $waitingJobs = PrintJob::with(['printer', 'order'])
            ->where('shop_id', $shop->id)
            ->where('status', PrintJob::STATUS_QUEUED)
            ->where('awaiting_confirmation', false)
            ->where(function ($q): void {
                $q->where('waiting_for_printer', true)
                    ->orWhereHas('printer', fn ($pq) => $pq->whereIn('status', [Printer::STATUS_OFFLINE, Printer::STATUS_ERROR]));
            })
            ->whereHas('order', function ($q): void {
                $q->where('payment_status', 'paid')
                    ->where('approval_status', '!=', \App\Models\Order::APPROVAL_REJECTED);
            })
            ->orderBy('id')
            ->limit(25)
            ->get();

        $autoRouted = 0;
        $flagged = 0;
        $cutoff = now()->subMinutes(PrintJob::AUTO_RECOVER_MAX_AGE_MINUTES);

        foreach ($waitingJobs as $job) {
            $config = $job->configuration ?? [];
            if (!$this->hasCompatibleOnlinePrinter($shop, $config)) {
                continue;
            }

            $queuedAt = $job->queued_at ?? $job->created_at;
            if ($queuedAt && $queuedAt->gte($cutoff)) {
                if ($this->routeJob($job->fresh())) {
                    $autoRouted++;
                }
            } else {
                $job->update([
                    'awaiting_confirmation' => true,
                    'waiting_for_printer' => false,
                ]);
                PrintJobLog::create([
                    'print_job_id' => $job->id,
                    'status' => PrintJob::STATUS_QUEUED,
                    'message' => 'Compatible printer is back online after 5+ min wait. Confirmation required (Print Now / Mark Done / Cancel).',
                    'created_at' => now(),
                ]);
                $this->notifyOwner(
                    $shop,
                    'routing.stale_job_confirmation',
                    "Confirm Old Waiting Job: {$job->job_uid}",
                    "Job {$job->job_uid} waited over 5 minutes while printer was offline. Choose Print Now, Mark Printed Manually, or Cancel."
                );
                $flagged++;
            }
        }

        return [
            'auto_routed' => $autoRouted,
            'flagged_for_confirmation' => $flagged,
        ];
    }

    /**
     * Redirect an existing job to another enabled online printer on the same shop.
     */
    public function rerouteToPrinter(PrintJob $job, Printer $targetPrinter, string $reason = 'Manually routed to another online printer.'): PrintJob
    {
        $job->update([
            'printer_id' => $targetPrinter->id,
            'device_id' => null,
            'status' => PrintJob::STATUS_QUEUED,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
            'failure_reason' => null,
            'queued_at' => now(),
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => $reason . " Assigned to {$targetPrinter->name}.",
            'metadata' => ['printer_id' => $targetPrinter->id],
            'created_at' => now(),
        ]);

        $shop = Shop::findOrFail($job->shop_id);
        $this->recordHistory($shop, $job, $targetPrinter->id, 'manual_override', 1.0, $reason, true);
        $this->duplexJobService->ensureDuplexJobForPrintJob($job->fresh(), $targetPrinter);
        $this->metricService->recalculateForPrinter($targetPrinter);

        return $job->fresh('printer');
    }

    private function pausePassportJobForPaperConfirmation(Shop $shop, PrintJob $job, Printer $printer): void
    {
        $job->update([
            'printer_id' => $printer->id,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => true,
        ]);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_QUEUED,
            'message' => "Passport Photo paused for glossy paper confirmation on '{$printer->name}'. Click Print Now after loading photo paper.",
            'metadata' => ['printer_id' => $printer->id, 'confirmation_reason' => 'glossy_paper'],
            'created_at' => now(),
        ]);

        $this->recordHistory(
            $shop,
            $job,
            $printer->id,
            'passport_paper_confirmation',
            0.0,
            "Paused on '{$printer->name}' — waiting for shopkeeper to load glossy photo paper.",
            false
        );

        $this->notifyOwner(
            $shop,
            'routing.passport_paper_confirmation',
            "Load Glossy Photo Paper: {$job->job_uid}",
            "Passport Photo order ({$job->job_uid}) is ready on '{$printer->name}'. Please load glossy photo paper and click Print Now."
        );
    }

    /**
     * Confirm a paused job (stale >5 min or glossy photo paper confirmation) and queue it immediately.
     */
    public function confirmAndPrintWaitingJob(PrintJob $job, ?Printer $targetPrinter = null): ?Printer
    {
        $cfg = is_array($job->configuration) ? $job->configuration : [];
        if (($cfg['print_category'] ?? 'pdf') === 'passport_photo') {
            $cfg['passport_paper_confirmed'] = true;
            $job->update(['configuration' => $cfg]);
        }

        if ($targetPrinter !== null) {
            $this->rerouteToPrinter($job->fresh(), $targetPrinter, 'Shopkeeper confirmed waiting job and selected printer.');
            return $targetPrinter;
        }

        $job->update([
            'status' => PrintJob::STATUS_QUEUED,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
            'failure_reason' => null,
            'queued_at' => now(),
        ]);

        return $this->routeJob($job->fresh());
    }

    /**
     * Mark a job as completed manually (e.g., printed outside EazyPrynt) so it never re-prints automatically.
     */
    public function markPrintedManually(PrintJob $job, string $message = 'Marked as printed manually by shop staff.'): PrintJob
    {
        $job->update([
            'status' => PrintJob::STATUS_COMPLETED,
            'waiting_for_printer' => false,
            'awaiting_confirmation' => false,
            'completed_at' => $job->completed_at ?? now(),
        ]);

        DuplexJob::where('print_job_id', $job->id)
            ->update([
                'first_pass_status' => DuplexJob::STAGE_COMPLETED,
                'current_stage' => DuplexJob::STAGE_COMPLETED,
            ]);

        $job->loadMissing(['document', 'printer']);
        app(DocumentService::class)->deleteIfAllPrintJobsCompleted($job->document);

        PrintJobLog::create([
            'print_job_id' => $job->id,
            'status' => PrintJob::STATUS_COMPLETED,
            'message' => $message,
            'created_at' => now(),
        ]);

        if ($job->printer) {
            $this->metricService->recalculateForPrinter($job->printer);
        }

        return $job->fresh();
    }

    private function notifyOwner(Shop $shop, string $type, string $title, string $body): void
    {
        Notification::create([
            'user_id' => $shop->owner_id,
            'shop_id' => $shop->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
        ]);
    }
}
