<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\DocumentProcessingLog;
use App\Models\SystemSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredDocumentsCommand extends Command
{
    protected $signature = 'printkaro:cleanup-documents';
    protected $description = 'Delete expired customer documents from private storage according to admin retention policy';

    public function handle(): int
    {
        $retentionMinutes = SystemSetting::getDocumentRetentionMinutes();
        $cutoff = now()->subMinutes($retentionMinutes);
        $orphanCutoff = now()->subMinutes(15);
        $count = 0;

        do {
            $expired = Document::where('status', '!=', 'deleted')
                ->where(function ($q) use ($cutoff, $orphanCutoff): void {
                    $q->where(function ($eq): void {
                        $eq->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    })->orWhere(function ($nq) use ($cutoff): void {
                        $nq->whereNull('expires_at')
                            ->where('created_at', '<=', $cutoff);
                    })->orWhere(function ($oq) use ($orphanCutoff): void {
                        $oq->where('created_at', '<=', $orphanCutoff)
                            ->whereDoesntHave('orderItems');
                    });
                })
                ->limit(500)
                ->get();

            $docService = app(\App\Services\DocumentService::class);
            foreach ($expired as $doc) {
                if ($docService->purgeStoredFilesAndMarkDeleted($doc, 'retention_cleanup', 'Expired document securely deleted from private storage.')) {
                    $count++;
                }
            }
        } while ($expired->count() === 500);

        // Clean up any abandoned Macro Print batch temp directories older than 15 minutes
        $disk = Storage::disk('local');
        if ($disk->exists('private/macro_batches')) {
            $batchCutoffTs = $orphanCutoff->getTimestamp();
            foreach ($disk->directories('private/macro_batches') as $shopBatchDir) {
                foreach ($disk->directories($shopBatchDir) as $batchDir) {
                    $files = $disk->files($batchDir);
                    $latestTs = 0;
                    foreach ($files as $bf) {
                        $ts = (int) $disk->lastModified($bf);
                        if ($ts > $latestTs) {
                            $latestTs = $ts;
                        }
                    }
                    if ($latestTs === 0 || $latestTs <= $batchCutoffTs) {
                        $disk->deleteDirectory($batchDir);
                    }
                }
            }
        }

        $this->info("Deleted {$count} expired document(s).");
        return self::SUCCESS;
    }
}
