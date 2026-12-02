<?php

namespace App\Console\Commands;

use App\Services\AgentReleaseSyncService;
use Illuminate\Console\Command;

class SyncAgentReleaseCommand extends Command
{
    protected $signature = 'printkaro:sync-agent-release {--force : Download even if version matches}';

    protected $description = 'Fetch latest PrintKaro-Agent.exe from GitHub Releases onto local server storage';

    public function handle(AgentReleaseSyncService $syncService): int
    {
        try {
            $res = $syncService->syncFromGitHub((bool) $this->option('force'));
            $this->info($res['message']);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
