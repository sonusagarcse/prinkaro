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

            foreach ($expired as $doc) {
                if ($doc->stored_path && Storage::disk('local')->exists($doc->stored_path)) {
                    Storage::disk('local')->delete($doc->stored_path);
                }

                $doc->update(['status' => 'deleted']);
                $doc->delete();

                DocumentProcessingLog::create([
                    'document_id' => $doc->id,
                    'step' => 'retention_cleanup',
                    'status' => 'deleted',
                    'message' => 'Expired document securely deleted from private storage.',
                    'created_at' => now(),
                ]);

                $count++;
            }
        } while ($expired->count() === 500);

        $this->info("Deleted {$count} expired document(s).");
        return self::SUCCESS;
    }
}
