<?php

namespace App\Services;

use App\Models\Printer;
use App\Models\PrinterQueueMetric;
use App\Models\PrintJob;
use App\Models\Shop;

class PrinterQueueMetricService
{
    public function recalculateForPrinter(Printer $printer): PrinterQueueMetric
    {
        $pendingJobs = PrintJob::where('printer_id', $printer->id)
            ->whereIn('status', [PrintJob::STATUS_QUEUED, PrintJob::STATUS_ASSIGNED])
            ->get(['pages_count', 'copies']);

        $activeJobs = PrintJob::where('printer_id', $printer->id)
            ->whereIn('status', [PrintJob::STATUS_DOWNLOADING, PrintJob::STATUS_PRINTING])
            ->count();

        $completedToday = PrintJob::where('printer_id', $printer->id)
            ->whereIn('status', [PrintJob::STATUS_COMPLETED, PrintJob::STATUS_SUBMITTED_TO_SPOOLER])
            ->whereDate('completed_at', today())
            ->count();

        $failedToday = PrintJob::where('printer_id', $printer->id)
            ->where('status', PrintJob::STATUS_FAILED)
            ->whereDate('updated_at', today())
            ->count();

        $recentCompleted = PrintJob::where('printer_id', $printer->id)
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->latest('id')
            ->limit(20)
            ->get(['started_at', 'completed_at']);

        $avgSeconds = 20;
        if ($recentCompleted->isNotEmpty()) {
            $totalSec = $recentCompleted->sum(fn ($j) => max(5, $j->started_at->diffInSeconds($j->completed_at)));
            $avgSeconds = (int) max(5, round($totalSec / $recentCompleted->count()));
        }

        $pendingCount = $pendingJobs->count();
        $pendingPages = $pendingJobs->sum(fn ($j) => max(1, (int) $j->pages_count) * max(1, (int) $j->copies));
        $estimatedWaitSeconds = ($pendingPages * 4) + ($activeJobs * $avgSeconds);

        return PrinterQueueMetric::updateOrCreate(
            ['printer_id' => $printer->id],
            [
                'pending_jobs' => $pendingCount,
                'active_jobs' => $activeJobs,
                'completed_today' => $completedToday,
                'failed_today' => $failedToday,
                'estimated_wait_seconds' => $estimatedWaitSeconds,
                'average_print_seconds' => $avgSeconds,
                'last_calculated_at' => now(),
            ]
        );
    }

    public function recalculateForShop(Shop $shop): void
    {
        $shop->printers()->each(fn (Printer $printer) => $this->recalculateForPrinter($printer));
    }
}
