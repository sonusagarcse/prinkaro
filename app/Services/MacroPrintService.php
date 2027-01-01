<?php

namespace App\Services;

use RuntimeException;

class MacroPrintService
{
    private const PAGE_WIDTH_PX = 2480;  // A4 @ 300 DPI
    private const PAGE_HEIGHT_PX = 3508;
    private const MARGIN_PX = 84;
    private const GAP_PX = 48;

    /**
     * Pack multiple uploaded image blobs onto one or more A4 pages and return multi-page PDF bytes.
     *
     * @param  array<int, string>  $imageBlobs
     * @return array{pdf_bytes: string, page_count: int, photo_count: int}
     */
    public function generateMultiPageA4Pdf(array $imageBlobs, int $perPage = 4, bool $showBorder = true): array
    {
        return $this->renderMultiPageA4Pdf($imageBlobs, $perPage, false, $showBorder);
    }

    /**
     * Memory-safe variant that reads one image file from disk at a time (prevents RAM spikes on shared hosting).
     *
     * @param  array<int, string>  $filePaths
     * @return array{pdf_bytes: string, page_count: int, photo_count: int}
     */
    public function generateMultiPageA4PdfFromPaths(array $filePaths, int $perPage = 4, bool $showBorder = true): array
    {
        return $this->renderMultiPageA4Pdf($filePaths, $perPage, true, $showBorder);
    }

    /**
     * @param  array<int, string>  $items
     * @return array{pdf_bytes: string, page_count: int, photo_count: int}
     */
    private function renderMultiPageA4Pdf(array $items, int $perPage, bool $isPaths, bool $showBorder = true): array
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('PHP GD extension is required for Macro Print.');
        }

        $perPage = in_array($perPage, [2, 4, 6, 8, 10, 12], true) ? $perPage : 4;
        $cols = match ($perPage) {
            2 => 1,
            12 => 3,
            default => 2,
        };
        $rows = (int) ceil($perPage / $cols);

        $usableW = self::PAGE_WIDTH_PX - (2 * self::MARGIN_PX) - (($cols - 1) * self::GAP_PX);
        $usableH = self::PAGE_HEIGHT_PX - (2 * self::MARGIN_PX) - (($rows - 1) * self::GAP_PX);
        $slotW = (int) floor($usableW / $cols);
        $slotH = (int) floor($usableH / $rows);

        $chunks = array_chunk($items, $perPage);
        $jpegPages = [];

        foreach ($chunks as $pageImages) {
            $canvas = imagecreatetruecolor(self::PAGE_WIDTH_PX, self::PAGE_HEIGHT_PX);
            if ($canvas === false) {
                throw new RuntimeException('Unable to allocate A4 canvas for Macro Print.');
            }
            $white = imagecolorallocate($canvas, 255, 255, 255);
            $border = imagecolorallocate($canvas, 203, 213, 225);
            imagefill($canvas, 0, 0, $white);

            foreach ($pageImages as $idx => $item) {
                $blob = $isPaths ? (string) @file_get_contents($item) : $item;
                $src = $blob !== '' ? @imagecreatefromstring($blob) : false;
                if ($src === false) {
                    unset($blob);
                    imagedestroy($canvas);
                    throw new RuntimeException('One of the uploaded files is not a valid JPG or PNG image.');
                }

                $src = $this->applyExifOrientation($src, $blob);
                unset($blob);
                $srcW = imagesx($src);
                $srcH = imagesy($src);

                $col = $idx % $cols;
                $row = (int) floor($idx / $cols);
                $slotX = self::MARGIN_PX + ($col * ($slotW + self::GAP_PX));
                $slotY = self::MARGIN_PX + ($row * ($slotH + self::GAP_PX));

                // Auto-rotate landscape image if it yields a noticeably larger fit inside portrait slot (or vice versa)
                $scaleNormal = min($slotW / max(1, $srcW), $slotH / max(1, $srcH));
                $scaleRotated = min($slotW / max(1, $srcH), $slotH / max(1, $srcW));
                if ($scaleRotated > $scaleNormal * 1.15) {
                    $rotated = imagerotate($src, 90, $white);
                    if ($rotated !== false) {
                        imagedestroy($src);
                        $src = $rotated;
                        $srcW = imagesx($src);
                        $srcH = imagesy($src);
                    }
                }

                $scale = min($slotW / max(1, $srcW), $slotH / max(1, $srcH));
                $drawW = max(1, (int) round($srcW * $scale));
                $drawH = max(1, (int) round($srcH * $scale));
                $drawX = $slotX + (int) floor(($slotW - $drawW) / 2);
                $drawY = $slotY + (int) floor(($slotH - $drawH) / 2);

                imagecopyresampled($canvas, $src, $drawX, $drawY, 0, 0, $drawW, $drawH, $srcW, $srcH);
                if ($showBorder) {
                    imagerectangle($canvas, $drawX, $drawY, $drawX + $drawW - 1, $drawY + $drawH - 1, $border);
                }
                imagedestroy($src);
            }

            ob_start();
            imagejpeg($canvas, null, 96);
            $jpegBytes = (string) ob_get_clean();
            imagedestroy($canvas);

            $jpegPages[] = [
                'bytes' => $jpegBytes,
                'width' => self::PAGE_WIDTH_PX,
                'height' => self::PAGE_HEIGHT_PX,
            ];
        }

        return [
            'pdf_bytes' => $this->buildPdfFromJpegs($jpegPages),
            'page_count' => count($jpegPages),
            'photo_count' => count($items),
        ];
    }

    private function applyExifOrientation(\GdImage $img, string $blob): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($blob));
        $orientation = (int) ($exif['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($img, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($img);
                return $rotated;
            }
        }
        return $img;
    }

    /**
     * Wrap JPEG page images into a valid multi-page A4 PDF (595.28 x 841.89 pt).
     *
     * @param  array<int, array{bytes: string, width: int, height: int}>  $pages
     */
    private function buildPdfFromJpegs(array $pages): string
    {
        $pageCount = count($pages);
        $objects = [];

        // Object 1: Catalog, Object 2: Pages
        $pageObjIds = [];
        $nextId = 3;
        foreach ($pages as $idx => $page) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $imageId = $nextId++;
            $pageObjIds[] = $pageId;

            $imgName = '/Im' . ($idx + 1);
            $contentStream = sprintf("q\n595.28 0 0 841.89 0 0 cm\n%s Do\nQ\n", $imgName);

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] "
                . "/Resources << /XObject << {$imgName} {$imageId} 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = "<< /Length " . strlen($contentStream) . " >>\nstream\n{$contentStream}endstream";
            $objects[$imageId] = "<< /Type /XObject /Subtype /Image /Width {$page['width']} /Height {$page['height']} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($page['bytes']) . " >>\n"
                . "stream\n{$page['bytes']}\nendstream";
        }

        $kids = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $pageObjIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [ {$kids} ] /Count {$pageCount} >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
