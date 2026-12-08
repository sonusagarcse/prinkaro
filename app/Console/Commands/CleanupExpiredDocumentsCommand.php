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
        $retentionHours = max(1, (int) SystemSetting::getValue('file_retention_hours', 1));
        $cutoff = now()->subHours($retentionHours);
        $count = 0;

        do {
            $expired = Document::where('status', '!=', 'deleted')
                ->where(function ($q) use ($cutoff): void {
                    $q->where(function ($eq): void {
                        $eq->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    })->orWhere(function ($nq) use ($cutoff): void {
                        $nq->whereNull('expires_at')
                            ->where('created_at', '<=', $cutoff);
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
