<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentProcessingLog;
use App\Models\Shop;
use App\Models\SystemSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentService
{
    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/bmp',
        'image/gif',
        'image/avif',
    ];

    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'jpe', 'jfif', 'png', 'webp', 'bmp', 'gif', 'avif'];

    public function upload(Shop $shop, UploadedFile $file, ?Customer $customer = null, ?string $uploadMode = null): Document
    {
        $maxMb = SystemSetting::getMaxUploadMb($uploadMode ?: 'standard');
        $maxBytes = $maxMb * 1024 * 1024;

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));

        if ($extension === 'pdf') {
            $realPath = $file->getRealPath();
            $head = '';
            if ($realPath && is_file($realPath)) {
                $fh = @fopen($realPath, 'rb');
                $head = $fh ? (string) @fread($fh, 1024) : '';
                if ($fh) {
                    @fclose($fh);
                }
            }

            if (!str_contains($head, '%PDF-')) {
                throw ValidationException::withMessages([
                    'file' => 'Invalid or corrupted PDF file. Please upload a valid PDF document.',
                ]);
            }

            if (in_array($mime, ['application/pdf', 'application/x-pdf', 'application/octet-stream', 'binary/octet-stream', 'application/x-download', 'text/plain', ''], true)) {
                $mime = 'application/pdf';
            }
        } elseif (in_array($extension, ['jpg', 'jpeg', 'jpe', 'jfif', 'png', 'webp', 'bmp', 'gif', 'avif'], true)) {
            $realPath = $file->getRealPath();
            // Normalize browser/OS image MIME variants (e.g. .jfif -> image/jpeg, image/pjpeg -> image/jpeg, image/x-png -> image/png)
            $imgInfo = ($realPath && is_file($realPath)) ? @getimagesize($realPath) : false;
            if ($imgInfo && !empty($imgInfo['mime'])) {
                $detectedMime = strtolower((string) $imgInfo['mime']);
                if (in_array($detectedMime, self::ALLOWED_MIMES, true)) {
                    $mime = $detectedMime;
                }
            }
            if (in_array($mime, ['image/pjpeg', 'image/jpg', 'image/jfif'], true)) {
                $mime = 'image/jpeg';
            } elseif (in_array($mime, ['image/x-png'], true)) {
                $mime = 'image/png';
            } elseif (in_array($mime, ['image/x-ms-bmp', 'image/x-bmp'], true)) {
                $mime = 'image/bmp';
            }
            if ($extension === 'avif' && in_array($mime, ['application/octet-stream', ''], true)) {
                $head = ($realPath && is_file($realPath)) ? (string) @file_get_contents($realPath, false, null, 0, 16) : '';
                if (str_contains($head, 'ftypavif') || str_contains($head, 'ftypavis')) {
                    $mime = 'image/avif';
                }
            }
        }

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true) || !in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Unsupported file format. Allowed formats: PDF, JPG, JPEG, JFIF, PNG, WEBP, BMP, GIF, and AVIF.',
            ]);
        }

        if ($file->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => "File exceeds the maximum upload limit of {$maxMb} MB for this print mode.",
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
            if ($isPdf) {
                $pdfMeta = $this->inspectPdfMetadata($file->getRealPath());
                $pageCount = $pdfMeta['page_count'];
                $orientationInfo = $pdfMeta['orientation_info'];
            } else {
                $pageCount = 1;
                $orientationInfo = ['summary' => 'portrait', 'orientations' => ['portrait']];
            }

            $retentionMinutes = SystemSetting::getDocumentRetentionMinutes();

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
                'expires_at' => now()->addMinutes($retentionMinutes),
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

    /**
     * Parse PDF once to extract both exact page count and page orientations safely.
     *
     * @return array{page_count: int, orientation_info: array{summary: string, orientations: list<string>}}
     */
    private function inspectPdfMetadata(string $path): array
    {
        $pageCount = 0;
        $orientations = [];

        try {
            if (class_exists(\Smalot\PdfParser\Parser::class) && is_file($path) && filesize($path) > 0) {
                $pdf = (new \Smalot\PdfParser\Parser())->parseFile($path);
                $pages = $pdf->getPages();
                $pageCount = count($pages);
                foreach ($pages as $page) {
                    $details = $page->getDetails();
                    $box = $details['MediaBox'] ?? null;
                    if (is_array($box) && count($box) >= 4) {
                        $w = abs((float) $box[2] - (float) $box[0]);
                        $h = abs((float) $box[3] - (float) $box[1]);
                        $rotate = (int) ($details['Rotate'] ?? 0) % 360;
                        if (abs($rotate) === 90 || abs($rotate) === 270) {
                            [$w, $h] = [$h, $w];
                        }
                        $orientations[] = $w > $h ? 'landscape' : 'portrait';
                    }
                }
                unset($pdf, $pages);
            }
        } catch (\Throwable) {
            // Fall through to bounded pattern fallback below
        }

        if ($pageCount <= 0 || empty($orientations)) {
            $size = is_file($path) ? (int) filesize($path) : 0;
            $content = ($size > 0 && $size <= 26_214_400) ? @file_get_contents($path) : false;

            if ($pageCount <= 0) {
                if ($content !== false && preg_match_all('/\/Type\s*\/Page\b(?!s)/', $content, $matches) && count($matches[0]) > 0) {
                    $pageCount = count($matches[0]);
                } elseif ($content !== false && preg_match('/\/Count\s+(\d+)/', $content, $match)) {
                    $pageCount = max(1, (int) $match[1]);
                } else {
                    $pageCount = 1;
                }
            }

            if (empty($orientations) && $content !== false && preg_match_all('/\/MediaBox\s*\[\s*([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s*\]/', $content, $boxes, PREG_SET_ORDER)) {
                foreach ($boxes as $m) {
                    $w = abs((float) $m[3] - (float) $m[1]);
                    $h = abs((float) $m[4] - (float) $m[2]);
                    $orientations[] = $w > $h ? 'landscape' : 'portrait';
                }
            }
        }

        if (empty($orientations)) {
            $orientations = array_fill(0, max(1, $pageCount), 'portrait');
        }

        $unique = array_values(array_unique($orientations));
        $summary = count($unique) > 1 ? 'mixed' : $unique[0];

        return [
            'page_count' => max(1, $pageCount),
            'orientation_info' => [
                'summary' => $summary,
                'orientations' => $orientations,
            ],
        ];
    }

    public function countPdfPages(string $path): int
    {
        try {
            if (class_exists(\Smalot\PdfParser\Parser::class) && is_file($path) && filesize($path) > 0) {
                $pdf = (new \Smalot\PdfParser\Parser())->parseFile($path);
                $pages = count($pdf->getPages());
                if ($pages > 0) {
                    return $pages;
                }
            }
        } catch (\Throwable) {
            // Fall back to lightweight pattern scan for minimal/synthetic PDF streams.
        }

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
        return count($this->expandSelectedPages($pageRange, $totalPages));
    }

    /**
     * Expand page range string into a sorted unique list of 1-based page numbers.
     *
     * @return list<int>
     */
    public function expandSelectedPages(string $pageRange, int $totalPages, bool $clampToTotal = false): array
    {
        $totalPages = max(1, $totalPages);
        $range = strtolower(trim($pageRange));
        if ($range === '' || $range === 'all') {
            return range(1, $totalPages);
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
                if ($start < 1 || $start > $end || (! $clampToTotal && $end > $totalPages)) {
                    throw ValidationException::withMessages([
                        'page_range' => "Invalid page range '{$part}' for a {$totalPages}-page document.",
                    ]);
                }
                if ($start > $totalPages) {
                    continue;
                }
                $boundedEnd = min($end, $totalPages);
                for ($p = $start; $p <= $boundedEnd; $p++) {
                    $pages[$p] = true;
                }
            } elseif (preg_match('/^\d+$/', $part)) {
                $p = (int) $part;
                if ($p < 1 || (! $clampToTotal && $p > $totalPages)) {
                    throw ValidationException::withMessages([
                        'page_range' => "Page {$p} is out of range (1-{$totalPages}).",
                    ]);
                }
                if ($p > $totalPages) {
                    continue;
                }
                $pages[$p] = true;
            } else {
                throw ValidationException::withMessages([
                    'page_range' => "Invalid page range syntax: '{$part}'.",
                ]);
            }
        }

        if (empty($pages)) {
            if ($clampToTotal) {
                return [];
            }
            throw ValidationException::withMessages(['page_range' => 'At least one page must be selected.']);
        }

        $result = array_keys($pages);
        sort($result);
        return $result;
    }

    /**
     * Convert a sorted list of page numbers like [2, 3, 4, 5] into '2-5'.
     *
     * @param  list<int>  $pages
     */
    public static function formatCompactPageRange(array $pages): string
    {
        if (empty($pages)) {
            return '';
        }

        $sorted = array_values(array_unique(array_map('intval', $pages)));
        sort($sorted);

        $parts = [];
        $start = $sorted[0];
        $prev = $sorted[0];

        for ($i = 1, $len = count($sorted); $i < $len; $i++) {
            $cur = $sorted[$i];
            if ($cur === $prev + 1) {
                $prev = $cur;
                continue;
            }
            $parts[] = ($start === $prev) ? (string) $start : "{$start}-{$prev}";
            $start = $cur;
            $prev = $cur;
        }
        $parts[] = ($start === $prev) ? (string) $start : "{$start}-{$prev}";

        return implode(',', $parts);
    }

    /**
     * Split selected document pages into Color subset and remaining B&W subset.
     *
     * @return array{color_range: string, bw_range: string, color_pages: int, bw_pages: int}
     */
    public function splitColorAndBwPageRanges(string $basePageRange, string $colorPageRange, int $totalPages, bool $clampColorToTotal = false): array
    {
        $basePages = $this->expandSelectedPages($basePageRange, $totalPages);
        $colorClean = trim($colorPageRange);
        if ($colorClean === '') {
            return [
                'color_range' => '',
                'bw_range' => self::formatCompactPageRange($basePages),
                'color_pages' => 0,
                'bw_pages' => count($basePages),
            ];
        }

        try {
            $requestedColor = $this->expandSelectedPages($colorClean, $totalPages, $clampColorToTotal);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([
                'color_pages' => collect($e->errors())->flatten()->first() ?: 'Invalid color page selection.',
            ]);
        }

        $colorPages = array_values(array_intersect($basePages, $requestedColor));
        $bwPages = array_values(array_diff($basePages, $colorPages));

        return [
            'color_range' => self::formatCompactPageRange($colorPages),
            'bw_range' => self::formatCompactPageRange($bwPages),
            'color_pages' => count($colorPages),
            'bw_pages' => count($bwPages),
        ];
    }

    /**
     * Inspect PDF /MediaBox and /Rotate entries to classify pages as portrait, landscape, or mixed.
     *
     * @return array{summary: string, orientations: list<string>}
     */
    public function detectPdfOrientations(string $path, int $fallbackPageCount = 1): array
    {
        $orientations = [];

        try {
            if (class_exists(\Smalot\PdfParser\Parser::class) && is_file($path) && filesize($path) > 0) {
                $pdf = (new \Smalot\PdfParser\Parser())->parseFile($path);
                foreach ($pdf->getPages() as $page) {
                    $details = $page->getDetails();
                    $box = $details['MediaBox'] ?? null;
                    if (is_array($box) && count($box) >= 4) {
                        $w = abs((float) $box[2] - (float) $box[0]);
                        $h = abs((float) $box[3] - (float) $box[1]);
                        $rotate = (int) ($details['Rotate'] ?? 0) % 360;
                        if (abs($rotate) === 90 || abs($rotate) === 270) {
                            [$w, $h] = [$h, $w];
                        }
                        $orientations[] = $w > $h ? 'landscape' : 'portrait';
                    }
                }
                unset($pdf, $pages);
            }
        } catch (\Throwable) {
            $orientations = [];
        }

        if (empty($orientations)) {
            $content = @file_get_contents($path);
            if ($content === false) {
                return ['summary' => 'portrait', 'orientations' => array_fill(0, max(1, $fallbackPageCount), 'portrait')];
            }

            if (preg_match_all('/\/MediaBox\s*\[\s*([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s*\]/', $content, $boxes, PREG_SET_ORDER)) {
                foreach ($boxes as $m) {
                    $w = abs((float) $m[3] - (float) $m[1]);
                    $h = abs((float) $m[4] - (float) $m[2]);
                    $orientations[] = $w > $h ? 'landscape' : 'portrait';
                }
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

    /**
     * Safely delete the stored document file once all linked print & duplex jobs are completed/cancelled.
     */
    public function deleteIfAllPrintJobsCompleted(?Document $document): bool
    {
        if (!$document || $document->status === 'deleted' || !$document->stored_path) {
            return false;
        }

        $hasPendingPrintJob = \App\Models\PrintJob::where('document_id', $document->id)
            ->whereNotIn('status', [\App\Models\PrintJob::STATUS_COMPLETED, \App\Models\PrintJob::STATUS_CANCELLED])
            ->exists();
        if ($hasPendingPrintJob) {
            return false;
        }

        $hasPendingDuplexJob = \App\Models\DuplexJob::whereHas('printJob', fn ($q) => $q->where('document_id', $document->id))
            ->whereNotIn('current_stage', [\App\Models\DuplexJob::STAGE_COMPLETED, \App\Models\DuplexJob::STAGE_CANCELLED])
            ->exists();
        if ($hasPendingDuplexJob) {
            return false;
        }

        $hasPendingOrderItem = \App\Models\OrderItem::where('document_id', $document->id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['pending', 'awaiting_approval'])
                ->where('approval_status', '!=', \App\Models\Order::APPROVAL_REJECTED))
            ->exists();
        if ($hasPendingOrderItem) {
            return false;
        }

        if (Storage::disk('local')->exists($document->stored_path)) {
            Storage::disk('local')->delete($document->stored_path);
        }

        $bytes = (int) ($document->file_size_bytes ?? 0);
        if ($bytes > 0 && $document->shop_id) {
            $shop = Shop::find($document->shop_id);
            if ($shop && isset($shop->storage_used_bytes)) {
                $shop->update(['storage_used_bytes' => max(0, (int) $shop->storage_used_bytes - $bytes)]);
            }
        }

        $document->update([
            'status' => 'deleted',
            'deleted_at' => now(),
        ]);

        return true;
    }
}
