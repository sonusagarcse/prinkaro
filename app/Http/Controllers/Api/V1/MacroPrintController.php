<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Shop;
use App\Models\SystemSetting;
use App\Services\MacroPrintService;
use App\Services\PlanQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class MacroPrintController extends Controller
{
    public function upload(Request $request, MacroPrintService $macroService, PlanQuotaService $quota): JsonResponse
    {
        $maxMacroMb = SystemSetting::getMaxUploadMb('macro');
        $maxMacroKb = $maxMacroMb * 1024;
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'images' => ['required', 'array', 'min:1', 'max:48'],
            'images.*' => ['required', 'file', 'mimetypes:image/jpeg,image/pjpeg,image/jpg,image/jfif,image/png,image/x-png,image/webp,image/bmp,image/gif', "max:{$maxMacroKb}"],
            'per_page' => ['nullable', 'integer', 'in:2,4,6,8,10,12'],
            'show_border' => ['nullable', 'boolean'],
            'batch_id' => ['nullable', 'string', 'regex:/^[a-zA-Z0-9\-]{16,64}$/'],
            'batch_index' => ['nullable', 'integer', 'min:0', 'max:20'],
            'batch_total' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'images.*.max' => "Each image exceeds the maximum upload limit of {$maxMacroMb} MB for Macro Print mode.",
        ]);

        $shop = Shop::where('slug', $validated['shop_slug'])->firstOrFail();
        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json([
                'success' => false,
                'message' => 'This shop is not accepting uploads right now.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($shop->isCurrentlyClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'This shop is currently closed. Please visit again during working hours.',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            $quota->assertShopLicenseAllowsOrders($shop);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Shop license is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isBatched = !empty($validated['batch_id']) && isset($validated['batch_index'], $validated['batch_total']);
        $batchDir = null;
        $filePaths = [];
        $totalBytes = 0;

        if ($isBatched) {
            $batchId = (string) $validated['batch_id'];
            $batchIndex = (int) $validated['batch_index'];
            $batchTotal = (int) $validated['batch_total'];
            if ($batchIndex >= $batchTotal) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Macro Print batch index.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $batchDir = "private/macro_batches/{$shop->id}/{$batchId}";
            $disk = Storage::disk('local');
            $existingFiles = $disk->exists($batchDir) ? $disk->files($batchDir) : [];
            $existingBytes = 0;
            foreach ($existingFiles as $ef) {
                $existingBytes += (int) ($disk->size($ef) ?: 0);
            }
            $incomingCount = count($validated['images']);
            if (count($existingFiles) + $incomingCount > 48) {
                $disk->deleteDirectory($batchDir);
                return response()->json([
                    'success' => false,
                    'message' => 'Maximum 48 photos allowed in Macro Print.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $incomingBytes = 0;
            foreach ($validated['images'] as $file) {
                $incomingBytes += (int) ($file->getSize() ?: 0);
            }
            if ($existingBytes + $incomingBytes > 45 * 1024 * 1024) {
                $disk->deleteDirectory($batchDir);
                return response()->json([
                    'success' => false,
                    'message' => 'Selected photos exceed the 45 MB combined Macro Print limit. Please upload fewer photos at once.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            foreach ($validated['images'] as $idx => $file) {
                $name = sprintf('%03d_%02d_%s.img', $batchIndex, $idx, Str::random(6));
                $disk->putFileAs($batchDir, $file, $name);
            }

            if ($batchIndex < $batchTotal - 1) {
                return response()->json([
                    'success' => true,
                    'batch_received' => true,
                    'batch_index' => $batchIndex,
                    'stored_count' => count($existingFiles) + $incomingCount,
                ]);
            }

            $allStored = $disk->files($batchDir);
            sort($allStored, SORT_STRING);
            foreach ($allStored as $sp) {
                $filePaths[] = $disk->path($sp);
            }
        } else {
            foreach ($validated['images'] as $file) {
                $totalBytes += (int) ($file->getSize() ?: 0);
                $filePaths[] = $file->getRealPath();
            }
            if ($totalBytes > 45 * 1024 * 1024) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected photos exceed the 45 MB combined Macro Print limit. Please upload fewer photos at once.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $perPage = (int) ($validated['per_page'] ?? 4);
        $showBorder = $request->has('show_border') ? $request->boolean('show_border') : true;
        try {
            $result = $macroService->generateMultiPageA4PdfFromPaths($filePaths, $perPage, $showBorder);
        } finally {
            if ($batchDir !== null && Storage::disk('local')->exists($batchDir)) {
                Storage::disk('local')->deleteDirectory($batchDir);
            }
        }
        $pdfBytes = $result['pdf_bytes'];

        $reservation = $quota->reserveStorageBytes($shop, strlen($pdfBytes));
        $storedName = 'macro_' . Str::uuid() . '.pdf';
        $storedPath = "documents/{$shop->id}/{$storedName}";

        try {
            Storage::disk('local')->put($storedPath, $pdfBytes);

            $retentionMinutes = SystemSetting::getDocumentRetentionMinutes();
            $document = Document::create([
                'shop_id' => $shop->id,
                'user_id' => $request->user()?->id,
                'original_name' => "macro-print-{$result['photo_count']}-photos.pdf",
                'stored_name' => $storedName,
                'stored_path' => $storedPath,
                'mime_type' => 'application/pdf',
                'file_size_bytes' => strlen($pdfBytes),
                'page_count' => $result['page_count'],
                'file_hash' => hash('sha256', $pdfBytes),
                'status' => 'processed',
                'expires_at' => now()->addMinutes($retentionMinutes),
            ]);

            $quota->commitStorageReservation($reservation, strlen($pdfBytes));
        } catch (\Throwable $e) {
            $quota->releaseStorageReservation($reservation);
            if (Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        $previewUrl = URL::temporarySignedRoute(
            'api.v1.documents.preview',
            now()->addMinutes(30),
            ['document' => $document->id]
        );

        return response()->json([
            'success' => true,
            'message' => "Macro Print A4 PDF generated ({$result['photo_count']} photos across {$result['page_count']} page(s)).",
            'data' => [
                'id' => $document->id,
                'upload_token' => $document->uploadToken(),
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'page_count' => $document->page_count,
                'photo_count' => $result['photo_count'],
                'file_size_bytes' => $document->file_size_bytes,
                'preview_url' => $previewUrl,
            ],
        ], Response::HTTP_CREATED);
    }
}
