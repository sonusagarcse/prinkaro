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
    ];

    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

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
            if ($isPdf) {
                $pdfMeta = $this->inspectPdfMetadata($file->getRealPath());
                $pageCount = $pdfMeta['page_count'];
                $orientationInfo = $pdfMeta['orientation_info'];
            } else {
                $pageCount = 1;
                $orientationInfo = ['summary' => 'portrait', 'orientations' => ['portrait']];
            }

            $retentionHours = max(1, (int) SystemSetting::getValue('file_retention_hours', 1));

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
}
