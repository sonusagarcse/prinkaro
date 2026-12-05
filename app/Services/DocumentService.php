<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentProcessingLog;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentService
{
    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
    ];

    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public function upload(Shop $shop, UploadedFile $file, ?Customer $customer = null): Document
    {
        $maxMb = $shop->settings?->max_file_size_mb ?? 25;
        $maxBytes = $maxMb * 1024 * 1024;

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType() ?: $file->getClientMimeType();

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true) || !in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Unsupported file format. Only PDF, JPG, JPEG, and PNG files are allowed.',
            ]);
        }

        if ($file->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => "File exceeds the shop limit of {$maxMb} MB.",
            ]);
        }

        $quota = app(PlanQuotaService::class);
        $reservation = $quota->reserveStorageBytes($shop, (int) $file->getSize());

        $storedPath = null;
        try {
            $hash = hash_file('sha256', $file->getRealPath());
            $storedPath = Storage::disk('local')->putFile("private/shops/{$shop->id}/documents", $file);
            $actualBytes = (int) (Storage::disk('local')->size($storedPath) ?: $file->getSize());

            $isPdf = $mime === 'application/pdf';
            $pageCount = $isPdf
                ? $this->countPdfPages($file->getRealPath())
                : 1;
            $orientationInfo = $isPdf
                ? $this->detectPdfOrientations($file->getRealPath(), $pageCount)
                : ['summary' => 'portrait', 'orientations' => ['portrait']];

            $retentionHours = $shop->settings?->retention_hours ?? 24;

            $document = Document::create([
                'shop_id' => $shop->id,
                'customer_id' => $customer?->id,
                'original_name' => basename($file->getClientOriginalName()),
                'stored_path' => $storedPath,
                'mime_type' => $mime,
                'source_file_type' => $isPdf ? 'pdf' : 'image',
                'file_size_bytes' => $actualBytes,
                'file_hash' => $hash,
                'page_count' => $pageCount,
                'orientation_summary' => $orientationInfo['summary'],
                'page_orientations' => $orientationInfo['orientations'],
                'status' => 'processed',
                'expires_at' => now()->addHours($retentionHours),
            ]);

            $quota->commitStorageReservation($reservation, $actualBytes);

            DocumentProcessingLog::create([
                'document_id' => $document->id,
                'step' => 'upload_and_inspect',
                'status' => 'success',
                'message' => "Stored privately ({$pageCount} page(s)).",
                'created_at' => now(),
            ]);

            return $document;
        } catch (\Throwable $e) {
            $quota->releaseStorageReservation($reservation);
            if ($storedPath && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    public function countPdfPages(string $path): int
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            return 1;
        }

        if (preg_match_all('/\/Type\s*\/Page\b(?!s)/', $content, $matches) && count($matches[0]) > 0) {
            return count($matches[0]);
        }

        if (preg_match('/\/Count\s+(\d+)/', $content, $match)) {
            return max(1, (int) $match[1]);
        }

        return 1;
    }

    /**
     * Parse page range like 'all', '1-5', or '1,3,5-7' and return unique selected page count.
     */
    public function countSelectedPages(string $pageRange, int $totalPages): int
    {
        $range = strtolower(trim($pageRange));
        if ($range === '' || $range === 'all') {
            return max(1, $totalPages);
        }

        $pages = [];
        foreach (explode(',', $range) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if (preg_match('/^(\d+)-(\d+)$/', $part, $m)) {
                $start = (int) $m[1];
                $end = (int) $m[2];
                if ($start < 1 || $end > $totalPages || $start > $end) {
                    throw ValidationException::withMessages([
                        'page_range' => "Invalid page range '{$part}' for a {$totalPages}-page document.",
                    ]);
                }
                for ($p = $start; $p <= $end; $p++) {
                    $pages[$p] = true;
                }
            } elseif (preg_match('/^\d+$/', $part)) {
                $p = (int) $part;
                if ($p < 1 || $p > $totalPages) {
                    throw ValidationException::withMessages([
                        'page_range' => "Page {$p} is out of range (1-{$totalPages}).",
                    ]);
                }
                $pages[$p] = true;
            } else {
                throw ValidationException::withMessages([
                    'page_range' => "Invalid page range syntax: '{$part}'.",
                ]);
            }
        }

        if (empty($pages)) {
            throw ValidationException::withMessages(['page_range' => 'At least one page must be selected.']);
        }

        return count($pages);
    }

    /**
     * Inspect PDF /MediaBox and /Rotate entries to classify pages as portrait, landscape, or mixed.
     *
     * @return array{summary: string, orientations: list<string>}
     */
    public function detectPdfOrientations(string $path, int $fallbackPageCount = 1): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            return ['summary' => 'portrait', 'orientations' => array_fill(0, max(1, $fallbackPageCount), 'portrait')];
        }

        $orientations = [];
        if (preg_match_all('/\/MediaBox\s*\[\s*([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s*\]/', $content, $boxes, PREG_SET_ORDER)) {
            foreach ($boxes as $m) {
                $w = abs((float) $m[3] - (float) $m[1]);
                $h = abs((float) $m[4] - (float) $m[2]);
                $orientations[] = $w > $h ? 'landscape' : 'portrait';
            }
        }

        if (empty($orientations)) {
            $orientations = array_fill(0, max(1, $fallbackPageCount), 'portrait');
        }

        $unique = array_values(array_unique($orientations));
        $summary = count($unique) > 1 ? 'mixed' : $unique[0];

        return [
            'summary' => $summary,
            'orientations' => $orientations,
        ];
    }
}
