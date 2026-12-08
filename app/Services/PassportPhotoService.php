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
    ];

    /**
     * Generate a 300-DPI print-ready passport photo sheet using PHP GD, preserving the original image.
     *
     * @return array{rendered_path: string, paper_size: string, count: int, photo_dimensions: array<string, int|float>}
     */
    public function generateSheet(Shop $shop, Document $document, string $paperSize, int $count): array
    {
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['passport' => 'PHP GD extension is required for passport sheet generation.']);
        }

        if (!in_array($document->mime_type, ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['passport' => 'Passport Photo mode requires a JPG, JPEG, or PNG image.']);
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

        $sheetW = $mmToPx((float) self::PAPER_MM[$paperSize]['w']);
        $sheetH = $mmToPx((float) self::PAPER_MM[$paperSize]['h']);
        $photoW = $mmToPx((float) ($cfg['photo_width_mm'] ?? 35));
        $photoH = $mmToPx((float) ($cfg['photo_height_mm'] ?? 45));
        $marginPx = $mmToPx((float) ($cfg['margin_mm'] ?? 10));
        $spacingPx = $mmToPx((float) ($cfg['spacing_mm'] ?? 4));

        $usableW = $sheetW - (2 * $marginPx);
        $usableH = $sheetH - (2 * $marginPx);
        $configuredPerRow = (int) ($cfg['photos_per_row'] ?? 0);
        if ($configuredPerRow > 0) {
            $maxCols = $configuredPerRow;
            $photoW = max(20, (int) floor(($usableW - ($maxCols - 1) * $spacingPx) / $maxCols));
            $aspect = (float) ($cfg['photo_height_mm'] ?? 45) / max(1.0, (float) ($cfg['photo_width_mm'] ?? 35));
            $photoH = max(20, (int) round($photoW * $aspect));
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
        imagefilledrectangle($sheet, 0, 0, $sheetW, $sheetH, $white);

        // Aspect-preserving center-cover crop (no face stretching)
        $srcRatio = $srcW / max(1, $srcH);
        $dstRatio = $photoW / max(1, $photoH);
        if ($srcRatio > $dstRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $dstRatio);
            $cropX = (int) round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $dstRatio);
            $cropX = 0;
            $cropY = (int) round(($srcH - $cropH) / 2);
        }

        $cols = $configuredPerRow > 0 ? $configuredPerRow : min($count, $maxCols);
        for ($i = 0; $i < $count; $i++) {
            $r = intdiv($i, $cols);
            $c = $i % $cols;
            $dx = $marginPx + $c * ($photoW + $spacingPx);
            $dy = $marginPx + $r * ($photoH + $spacingPx);

            imagecopyresampled($sheet, $srcImg, $dx, $dy, $cropX, $cropY, $photoW, $photoH, $cropW, $cropH);
            imagerectangle($sheet, $dx, $dy, $dx + $photoW - 1, $dy + $photoH - 1, $borderGray);
        }

        imagedestroy($srcImg);

        $renderedPath = "private/shops/{$shop->id}/rendered/passport_{$document->id}_{$paperSize}_{$count}.png";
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

        $cols = (int) ($cfg['photos_per_row'] ?? 0) > 0
            ? (int) $cfg['photos_per_row']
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
     * Generate a single A4 sheet with Front and Back ID card images placed horizontally side-by-side (1 after 1).
     */
    public function generateIdCardSheetDataUri(string $frontBytes, string $backBytes, int $dpi = 150): string
    {
        $png = $this->generateIdCardSheetBytes($frontBytes, $backBytes, $dpi);

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Generate raw PNG bytes for a single A4 sheet with Front and Back ID card images placed horizontally side-by-side.
     */
    public function generateIdCardSheetBytes(string $frontBytes, string $backBytes, int $dpi = 300): string
    {
        if (!extension_loaded('gd')) {
            throw ValidationException::withMessages(['id_card' => 'PHP GD extension is required for ID card sheet generation.']);
        }

        $this->assertSafeImageDimensions($frontBytes, 'id_card');
        $this->assertSafeImageDimensions($backBytes, 'id_card');
        $front = @imagecreatefromstring($frontBytes);
        $back = @imagecreatefromstring($backBytes);
        if (!$front || !$back) {
            if ($front) {
                imagedestroy($front);
            }
            if ($back) {
                imagedestroy($back);
            }
            throw ValidationException::withMessages(['id_card' => 'Both Front and Back images must be valid JPG/PNG files.']);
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

        $y = $margin;
        $x1 = $margin;
        $x2 = $margin + $cardW + $gap;

        imagecopyresampled($sheet, $front, $x1, $y, 0, 0, $cardW, $cardH, imagesx($front), imagesy($front));
        imagerectangle($sheet, $x1, $y, $x1 + $cardW - 1, $y + $cardH - 1, $border);

        imagecopyresampled($sheet, $back, $x2, $y, 0, 0, $cardW, $cardH, imagesx($back), imagesy($back));
        imagerectangle($sheet, $x2, $y, $x2 + $cardW - 1, $y + $cardH - 1, $border);

        ob_start();
        imagepng($sheet, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($front);
        imagedestroy($back);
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
}
