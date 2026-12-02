<?php

namespace App\Console\Commands;

use App\Models\PrintJob;
use App\Models\PrintJobLog;
use Illuminate\Console\Command;

class RecoverStalePrintJobsCommand extends Command
{
    protected $signature = 'printkaro:recover-stale-jobs {--minutes=5 : Minutes after which assigned/downloading jobs are considered stale}';
    protected $description = 'Re-queue stale print jobs that were claimed by an agent that disconnected';

    public function handle(): int
    {
        $cutoff = now()->subMinutes((int) $this->option('minutes'));

        $staleJobs = PrintJob::whereIn('status', [PrintJob::STATUS_ASSIGNED, PrintJob::STATUS_DOWNLOADING])
            ->where('updated_at', '<=', $cutoff)
            ->where('attempts', '<', 3)
            ->get();

        foreach ($staleJobs as $job) {
            $job->update([
                'status' => PrintJob::STATUS_QUEUED,
                'device_id' => null,
            ]);

            PrintJobLog::create([
                'print_job_id' => $job->id,
                'status' => PrintJob::STATUS_QUEUED,
                'message' => 'Stale job automatically re-queued for recovery.',
                'created_at' => now(),
            ]);
        }

        $this->info("Recovered {$staleJobs->count()} stale job(s).");
        return self::SUCCESS;
    }
}
