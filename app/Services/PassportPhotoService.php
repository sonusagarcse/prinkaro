<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Shop;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PassportPhotoService
{
    private const PAPER_MM = [
        'A4' => ['w' => 210, 'h' => 297],
        'A3' => ['w' => 297, 'h' => 420],
        '4x6' => ['w' => 101.6, 'h' => 152.4],
    ];

    /**
     * Generate a 300-DPI print-ready passport photo sheet using PHP GD, preserving the original image.
     *
     * @return array{rendered_path: string, paper_size: string, count: int, photo_dimensions: array<string, int|float>}
     */
    public function generateSheet(
        Shop $shop,
        Document $document,
        string $paperSize,
        int $count,
        string $orientation = 'portrait',
        array $caption = []
    ): array
    {
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['passport' => 'PHP GD extension is required for passport sheet generation.']);
        }

        if (!in_array($document->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['passport' => 'Passport Photo mode requires a JPG, JPEG, JFIF, PNG, or WEBP image.']);
        }

        $shop->loadMissing('settings');
        $cfg = $shop->settings ? $shop->settings->effectivePassportConfig() : \App\Models\ShopSetting::defaultPassportConfig();

        $enabledSizes = $cfg['enabled_sizes'] ?? ['A4', 'A3'];
        if (!in_array($paperSize, $enabledSizes, true) || !isset(self::PAPER_MM[$paperSize])) {
            throw ValidationException::withMessages(['paper_size' => "Paper size {$paperSize} is not enabled for Passport Photo printing."]);
        }

        $allowedCounts = array_map('intval', $cfg['counts_by_size'][$paperSize] ?? []);
        if (!in_array($count, $allowedCounts, true)) {
            throw ValidationException::withMessages(['photo_count' => "{$count} photos per {$paperSize} sheet is not enabled."]);
        }

        $dpi = max(150, (int) ($cfg['dpi'] ?? 300));
        $mmToPx = static fn (float $mm): int => (int) round(($mm / 25.4) * $dpi);

        $isLandscape = strtolower($orientation) === 'landscape';
        $mmW = (float) self::PAPER_MM[$paperSize]['w'];
        $mmH = (float) self::PAPER_MM[$paperSize]['h'];
        if ($isLandscape && $mmW < $mmH) {
            [$mmW, $mmH] = [$mmH, $mmW];
        }

        $sheetW = $mmToPx($mmW);
        $sheetH = $mmToPx($mmH);
        $photoW = $mmToPx((float) ($cfg['photo_width_mm'] ?? 35));
        $photoH = $mmToPx((float) ($cfg['photo_height_mm'] ?? 45));
        $marginPx = $mmToPx((float) ($cfg['margin_mm'] ?? 3));
        $spacingPx = $mmToPx((float) ($cfg['spacing_mm'] ?? 2));

        $usableW = $sheetW - (2 * $marginPx);
        $usableH = $sheetH - (2 * $marginPx);
        $configuredPerRow = (int) ($cfg['photos_per_row_by_size'][$paperSize] ?? ($cfg['photos_per_row'] ?? 0));
        if ($configuredPerRow > 0) {
            $maxCols = $configuredPerRow;
            $photoW = max(20, (int) floor(($usableW - ($maxCols - 1) * $spacingPx) / $maxCols));
            $aspect = (float) ($cfg['photo_height_mm'] ?? 45) / max(1.0, (float) ($cfg['photo_width_mm'] ?? 35));
            $photoH = max(20, (int) round($photoW * $aspect));

            $rowsNeeded = max(1, (int) ceil($count / $maxCols));
            $maxRowH = max(20, (int) floor(($usableH - ($rowsNeeded - 1) * $spacingPx) / $rowsNeeded));
            if ($photoH > $maxRowH) {
                $photoH = $maxRowH;
                $photoW = max(20, (int) round($photoH / max(0.1, $aspect)));
            }
        } else {
            $maxCols = max(1, (int) floor(($usableW + $spacingPx) / ($photoW + $spacingPx)));
        }
        $maxRows = max(1, (int) floor(($usableH + $spacingPx) / ($photoH + $spacingPx)));

        if ($count > ($maxCols * $maxRows)) {
            throw ValidationException::withMessages([
                'photo_count' => "Layout overflow: {$count} photos ({$cfg['photo_width_mm']}x{$cfg['photo_height_mm']}mm) do not fit on {$paperSize} with current margins.",
            ]);
        }

        $rawBytes = Storage::disk('local')->get($document->stored_path);
        if (!$rawBytes) {
            throw ValidationException::withMessages(['document' => 'Original uploaded image could not be read.']);
        }

        $this->assertSafeImageDimensions($rawBytes, 'document');
        $srcImg = @imagecreatefromstring($rawBytes);
        if (!$srcImg) {
            throw ValidationException::withMessages(['document' => 'Invalid or corrupted image file.']);
        }

        $srcW = imagesx($srcImg);
        $srcH = imagesy($srcImg);
        $sheet = imagecreatetruecolor($sheetW, $sheetH);
        $white = imagecolorallocate($sheet, 255, 255, 255);
        $borderGray = imagecolorallocate($sheet, 180, 188, 198);
        $black = imagecolorallocate($sheet, 15, 23, 42);
        imagefilledrectangle($sheet, 0, 0, $sheetW, $sheetH, $white);

        $captionLines = $this->resolveCaptionLines($caption);
        $footerH = 0;
        if (!empty($captionLines)) {
            $footerFrac = count($captionLines) >= 2 ? 0.19 : 0.14;
            $footerH = max(22, (int) round($photoH * $footerFrac));
        }
        $photoImgH = max(20, $photoH - $footerH);

        // Fill full photo width edge-to-edge; when Name/DOB footer is active, anchor near top (~4%) so head stays untouched
        $srcRatio = $srcW / max(1, $srcH);
        $dstRatio = $photoW / max(1, $photoImgH);
        if ($srcRatio > $dstRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $dstRatio);
            $cropX = (int) round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $dstRatio);
            $cropX = 0;
            $topBias = $footerH > 0 ? 0.04 : 0.12;
            $cropY = (int) round(($srcH - $cropH) * $topBias);
        }

        $cols = $configuredPerRow > 0 ? $configuredPerRow : min($count, $maxCols);
        for ($i = 0; $i < $count; $i++) {
            $r = intdiv($i, $cols);
            $c = $i % $cols;
            $dx = $marginPx + $c * ($photoW + $spacingPx);
            $dy = $marginPx + $r * ($photoH + $spacingPx);

            imagecopyresampled($sheet, $srcImg, $dx, $dy, $cropX, $cropY, $photoW, $photoImgH, $cropW, $cropH);
            if ($footerH > 0) {
                imagefilledrectangle($sheet, $dx, $dy + $photoImgH, $dx + $photoW - 1, $dy + $photoH - 1, $white);
                imageline($sheet, $dx, $dy + $photoImgH, $dx + $photoW - 1, $dy + $photoImgH, $borderGray);
                $this->drawPassportCaptionLines($sheet, $captionLines, $dx, $dy + $photoImgH, $photoW, $footerH, $black);
            }
            imagerectangle($sheet, $dx, $dy, $dx + $photoW - 1, $dy + $photoH - 1, $borderGray);
        }

        imagedestroy($srcImg);

        $captionSuffix = !empty($captionLines) ? '_' . substr(md5(implode('|', array_column($captionLines, 'text'))), 0, 8) : '';
        $renderedPath = "private/shops/{$shop->id}/rendered/passport_{$document->id}_{$paperSize}_{$count}{$captionSuffix}.png";
        ob_start();
        imagepng($sheet, null, 6);
        $pngData = ob_get_clean();
        imagedestroy($sheet);

        Storage::disk('local')->put($renderedPath, (string) $pngData);
        $document->update(['rendered_pdf_path' => $renderedPath]);

        return [
            'rendered_path' => $renderedPath,
            'paper_size' => $paperSize,
            'count' => $count,
            'photo_dimensions' => [
                'width_mm' => (float) ($cfg['photo_width_mm'] ?? 35),
                'height_mm' => (float) ($cfg['photo_height_mm'] ?? 45),
                'dpi' => $dpi,
            ],
        ];
    }

    /**
     * Generate a fast base64 PNG preview of a Passport Photo sheet without persisting an order.
     */
    public function generatePassportPreviewDataUri(Shop $shop, string $imageBytes, string $paperSize, int $count): string
    {
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['passport' => 'PHP GD extension is required for passport preview.']);
        }

        $shop->loadMissing('settings');
        $cfg = $shop->settings ? $shop->settings->effectivePassportConfig() : \App\Models\ShopSetting::defaultPassportConfig();

        $enabledSizes = $cfg['enabled_sizes'] ?? ['A4', 'A3'];
        if (!in_array($paperSize, $enabledSizes, true) || !isset(self::PAPER_MM[$paperSize])) {
            throw ValidationException::withMessages(['paper_size' => "Paper size {$paperSize} is not enabled for Passport Photo printing."]);
        }

        $allowedCounts = array_map('intval', $cfg['counts_by_size'][$paperSize] ?? []);
        if (!in_array($count, $allowedCounts, true)) {
            throw ValidationException::withMessages(['photo_count' => "{$count} photos per {$paperSize} sheet is not enabled."]);
        }

        $this->assertSafeImageDimensions($imageBytes, 'image');
        $src = @imagecreatefromstring($imageBytes);
        if (!$src) {
            throw ValidationException::withMessages(['image' => 'Invalid image file.']);
        }

        $dpi = 150; // Fast preview DPI
        $mmToPx = static fn (float $mm): int => (int) round(($mm / 25.4) * $dpi);
        $sheetW = $mmToPx(self::PAPER_MM[$paperSize]['w']);
        $sheetH = $mmToPx(self::PAPER_MM[$paperSize]['h']);
        $photoW = $mmToPx((float) ($cfg['photo_width_mm'] ?? 35));
        $photoH = $mmToPx((float) ($cfg['photo_height_mm'] ?? 45));
        $spacing = $mmToPx((float) ($cfg['spacing_mm'] ?? 4) + (float) ($cfg['cutting_gap_mm'] ?? 2));
        $margin = $mmToPx((float) ($cfg['margin_mm'] ?? 10));

        $sheet = imagecreatetruecolor($sheetW, $sheetH);
        $white = imagecolorallocate($sheet, 255, 255, 255);
        $border = imagecolorallocate($sheet, 200, 205, 215);
        imagefill($sheet, 0, 0, $white);

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $targetRatio = $photoW / max(1, $photoH);
        $srcRatio = $srcW / max(1, $srcH);
        if ($srcRatio > $targetRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $targetRatio);
            $cropX = (int) round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $targetRatio);
            $cropX = 0;
            $cropY = (int) round(($srcH - $cropH) / 2);
        }

        $previewPerRow = (int) ($cfg['photos_per_row_by_size'][$paperSize] ?? ($cfg['photos_per_row'] ?? 0));
        $cols = $previewPerRow > 0
            ? $previewPerRow
            : max(1, (int) floor(($sheetW - 2 * $margin + $spacing) / ($photoW + $spacing)));
        $x = $margin;
        $y = $margin;
        for ($i = 0; $i < $count; $i++) {
            if ($i > 0 && $i % $cols === 0) {
                $x = $margin;
                $y += $photoH + $spacing;
            }
            if ($y + $photoH > $sheetH - $margin) {
                break;
            }
            imagecopyresampled($sheet, $src, $x, $y, $cropX, $cropY, $photoW, $photoH, $cropW, $cropH);
            imagerectangle($sheet, $x, $y, $x + $photoW - 1, $y + $photoH - 1, $border);
            $x += $photoW + $spacing;
        }

        ob_start();
        imagepng($sheet, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($sheet);

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Generate a single A4 sheet with Front (top-center) or Front and Back ID card images placed horizontally or vertically.
     */
    public function generateIdCardSheetDataUri(string $frontBytes, ?string $backBytes = null, int $dpi = 150, string $layout = 'horizontal'): string
    {
        $png = $this->generateIdCardSheetBytes($frontBytes, $backBytes, $dpi, $layout);

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Generate raw PNG bytes for a single A4 sheet with Front (top-center) or Front and Back ID card images.
     */
    public function generateIdCardSheetBytes(string $frontBytes, ?string $backBytes = null, int $dpi = 300, string $layout = 'horizontal'): string
    {
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['id_card' => 'PHP GD extension is required for ID card sheet generation.']);
        }

        $this->assertSafeImageDimensions($frontBytes, 'id_card');
        $front = @imagecreatefromstring($frontBytes);
        if (!$front) {
            throw ValidationException::withMessages(['id_card' => 'Front image must be a valid JPG/PNG file.']);
        }

        $back = null;
        if ($backBytes !== null && $backBytes !== '') {
            $this->assertSafeImageDimensions($backBytes, 'id_card');
            $back = @imagecreatefromstring($backBytes);
            if (!$back) {
                imagedestroy($front);
                throw ValidationException::withMessages(['id_card' => 'Back image must be a valid JPG/PNG file.']);
            }
        }

        $mmToPx = static fn (float $mm): int => (int) round(($mm / 25.4) * $dpi);
        $sheetW = $mmToPx(210); // A4 width
        $sheetH = $mmToPx(297); // A4 height
        $margin = $mmToPx(12);
        $gap = $mmToPx(8);

        $cardW = (int) floor(($sheetW - 2 * $margin - $gap) / 2);
        $cardH = (int) round($cardW * (54.0 / 85.6));

        $sheet = imagecreatetruecolor($sheetW, $sheetH);
        $white = imagecolorallocate($sheet, 255, 255, 255);
        $border = imagecolorallocate($sheet, 200, 205, 215);
        imagefill($sheet, 0, 0, $white);

        $mode = strtolower(trim($layout)) === 'vertical' ? 'vertical' : 'horizontal';

        if (!$back) {
            // Single Front side only -> placed at top center of A4 sheet
            $x = (int) round(($sheetW - $cardW) / 2);
            $y = $margin;
            imagecopyresampled($sheet, $front, $x, $y, 0, 0, $cardW, $cardH, imagesx($front), imagesy($front));
            imagerectangle($sheet, $x, $y, $x + $cardW - 1, $y + $cardH - 1, $border);
        } elseif ($mode === 'vertical') {
            // Front + Back stacked vertically, centered at top of A4 sheet
            $x = (int) round(($sheetW - $cardW) / 2);
            $y1 = $margin;
            $y2 = $margin + $cardH + $gap;

            imagecopyresampled($sheet, $front, $x, $y1, 0, 0, $cardW, $cardH, imagesx($front), imagesy($front));
            imagerectangle($sheet, $x, $y1, $x + $cardW - 1, $y1 + $cardH - 1, $border);

            imagecopyresampled($sheet, $back, $x, $y2, 0, 0, $cardW, $cardH, imagesx($back), imagesy($back));
            imagerectangle($sheet, $x, $y2, $x + $cardW - 1, $y2 + $cardH - 1, $border);
        } else {
            // Default horizontal side-by-side at top of A4 sheet
            $y = $margin;
            $x1 = $margin;
            $x2 = $margin + $cardW + $gap;

            imagecopyresampled($sheet, $front, $x1, $y, 0, 0, $cardW, $cardH, imagesx($front), imagesy($front));
            imagerectangle($sheet, $x1, $y, $x1 + $cardW - 1, $y + $cardH - 1, $border);

            imagecopyresampled($sheet, $back, $x2, $y, 0, 0, $cardW, $cardH, imagesx($back), imagesy($back));
            imagerectangle($sheet, $x2, $y, $x2 + $cardW - 1, $y + $cardH - 1, $border);
        }

        ob_start();
        imagepng($sheet, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($front);
        if ($back) {
            imagedestroy($back);
        }
        imagedestroy($sheet);

        return $png;
    }

    private function assertSafeImageDimensions(string $bytes, string $errorKey): void
    {
        $info = @getimagesizefromstring($bytes);
        if (!is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            throw ValidationException::withMessages([$errorKey => 'Invalid or corrupted image file.']);
        }

        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w > 10000 || $h > 10000 || ($w * $h) > 45_000_000) {
            throw ValidationException::withMessages([
                $errorKey => 'Image resolution exceeds maximum allowed 45 megapixels.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $caption
     * @return list<array{text: string, kind: string}>
     */
    private function resolveCaptionLines(array $caption): array
    {
        $name = mb_substr(trim((string) ($caption['name'] ?? '')), 0, 40);
        $dobRaw = mb_substr(trim((string) ($caption['dob'] ?? '')), 0, 25);
        $lines = [];

        if ($name !== '') {
            $lines[] = [
                'text' => function_exists('mb_strtoupper') ? mb_strtoupper($name, 'UTF-8') : strtoupper($name),
                'kind' => 'name',
            ];
        }
        if ($dobRaw !== '') {
            $lines[] = [
                'text' => function_exists('mb_strtoupper') ? mb_strtoupper($dobRaw, 'UTF-8') : strtoupper($dobRaw),
                'kind' => 'dob',
            ];
        }

        return $lines;
    }

    private function resolveBoldFontPath(): ?string
    {
        $candidates = [
            storage_path('fonts/passport-bold.ttf'),
            public_path('fonts/passport-bold.ttf'),
            'C:/Windows/Fonts/arialbd.ttf',
            'C:/Windows/Fonts/arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        ];
        foreach ($candidates as $path) {
            if ($path && is_file($path) && is_readable($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * @param  list<array{text: string, kind: string}>  $lines
     */
    private function drawPassportCaptionLines(\GdImage $sheet, array $lines, int $x, int $y, int $w, int $h, int $color): void
    {
        $count = count($lines);
        if ($count === 0 || $w <= 10 || $h <= 6) {
            return;
        }

        $fontPath = $this->resolveBoldFontPath();

        if ($fontPath && function_exists('imagettftext') && function_exists('imagettfbbox')) {
            $measured = [];
            $gapY = $count >= 2 ? max(5, (int) round($h * 0.14)) : 0;

            foreach ($lines as $entry) {
                $text = $entry['text'];
                $isName = $entry['kind'] === 'name';
                $targetRatio = $count >= 2 ? ($isName ? 0.31 : 0.23) : ($isName ? 0.48 : 0.40);
                $fontSize = max(7.0, min(26.0, ($h * $targetRatio) - ($isName ? 1.5 : 0.0)));

                while ($fontSize > 6.5) {
                    $box = @imagettfbbox($fontSize, 0, $fontPath, $text);
                    if (!$box) {
                        break;
                    }
                    $tw = abs($box[2] - $box[0]);
                    if ($tw <= ($w - 10)) {
                        break;
                    }
                    $fontSize -= 0.8;
                }
                $box = @imagettfbbox($fontSize, 0, $fontPath, $text);
                $tw = $box ? abs($box[2] - $box[0]) : 0;
                $th = $box ? abs($box[7] - $box[1]) : (int) round($fontSize);
                $measured[] = ['text' => $text, 'size' => $fontSize, 'tw' => $tw, 'th' => $th];
            }

            $totalH = array_sum(array_column($measured, 'th')) + ($gapY * max(0, $count - 1));
            $curY = $y + max(2.0, ($h - $totalH) / 2.0);
            foreach ($measured as $m) {
                $tx = (int) round($x + max(4, ($w - $m['tw']) / 2));
                $baselineY = (int) round($curY + $m['th']);
                @imagettftext($sheet, $m['size'], 0, $tx, $baselineY, $color, $fontPath, $m['text']);
                $curY += $m['th'] + $gapY;
            }
            return;
        }

        // Crisp scaled GD built-in font fallback if no TTF is installed
        $slotH = $h / $count;
        foreach ($lines as $idx => $entry) {
            $text = $entry['text'];
            $centerY = $y + ($slotH * ($idx + 0.5));
            $gdFont = 5;
            $cw = imagefontwidth($gdFont) * strlen($text);
            $ch = imagefontheight($gdFont);
            if ($cw > 0 && $ch > 0) {
                $tmp = imagecreatetruecolor($cw, $ch);
                $bg = imagecolorallocate($tmp, 255, 255, 255);
                $fg = imagecolorallocate($tmp, 15, 23, 42);
                imagefill($tmp, 0, 0, $bg);
                imagestring($tmp, $gdFont, 0, 0, $text, $fg);

                $ratio = $entry['kind'] === 'name' ? 0.80 : 0.58;
                $scale = min(($w - 8) / $cw, ($slotH * $ratio) / $ch);
                $dw = max(1, (int) round($cw * $scale));
                $dh = max(1, (int) round($ch * $scale));
                $dx = (int) round($x + ($w - $dw) / 2);
                $dy = (int) round($centerY - ($dh / 2));
                imagecopyresampled($sheet, $tmp, $dx, $dy, 0, 0, $dw, $dh, $cw, $ch);
                imagedestroy($tmp);
            }
        }
    }
}
