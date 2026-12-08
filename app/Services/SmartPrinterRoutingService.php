<?php

namespace App\Services;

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
        $shop = Shop::findOrFail($job->shop_id);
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

            $eligible = $this->filterEligiblePrinters($printers, $config, $excludePrinterId);

            if ($eligible->isEmpty()) {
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
     * @param  Collection<int, Printer>  $printers
     * @return Collection<int, Printer>
     */
    private function filterEligiblePrinters(Collection $printers, array $config, ?int $excludePrinterId = null): Collection
    {
        $paperSize = $config['paper_size'] ?? 'A4';
        $printMode = $config['print_mode'] ?? 'bw';
        $printSide = $config['print_side'] ?? 'single';

        return $printers->filter(function (Printer $p) use ($paperSize, $printMode, $printSide, $excludePrinterId) {
            if ($excludePrinterId && (int) $p->id === (int) $excludePrinterId) {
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
                    return false;
                }
            } elseif ($printSide === 'double' && !($duplexProfile?->isManualDuplexReady())) {
                return false;
            }

            return true;
        })->values();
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
        PrinterRoutingSetting $settings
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
        $job->update(['printer_id' => $printer->id]);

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
