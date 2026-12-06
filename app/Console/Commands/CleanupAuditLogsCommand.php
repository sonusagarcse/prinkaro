<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class CleanupAuditLogsCommand extends Command
{
    protected $signature = 'printkaro:cleanup-audit-logs {--days=5 : Delete audit logs older than this many days}';
    protected $description = 'Automatically delete system audit log entries older than 5 days';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $deleted = AuditLog::pruneOlderThanDays($days);

        $this->info("Deleted {$deleted} audit log(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
