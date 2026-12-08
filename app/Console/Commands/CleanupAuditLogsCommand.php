<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class CleanupAuditLogsCommand extends Command
{
    protected $signature = 'printkaro:cleanup-audit-logs {--days= : Delete audit logs older than this many days (defaults to admin setting, 2)}';
    protected $description = 'Automatically delete system audit log entries older than the configured retention window (default 2 days)';

    public function handle(): int
    {
        $optDays = $this->option('days');
        $days = ($optDays !== null && $optDays !== '')
            ? max(1, (int) $optDays)
            : AuditLog::retentionDays();

        $deleted = AuditLog::pruneOlderThanDays($days);

        $this->info("Deleted {$deleted} audit log(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
