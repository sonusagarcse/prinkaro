<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\DocumentProcessingLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredDocumentsCommand extends Command
{
    protected $signature = 'printkaro:cleanup-documents';
    protected $description = 'Delete expired customer documents from private storage according to retention policy';

    public function handle(): int
    {
        $expired = Document::whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->where('status', '!=', 'deleted')
            ->limit(200)
            ->get();

        $count = 0;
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

        $this->info("Deleted {$count} expired document(s).");
        return self::SUCCESS;
    }
}
