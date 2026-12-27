<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Shop;
use App\Services\DocumentService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPortalApiController extends Controller
{
    public function __construct(
        private readonly DocumentService $documentService,
        private readonly PricingService $pricingService
    ) {
    }

    public function shop(string $slug): JsonResponse
    {
        $shop = Shop::with('settings')->where('slug', $slug)->firstOrFail();

        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json([
                'success' => false,
                'message' => 'Shop portal is unavailable.',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            app(\App\Services\PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Shop license is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $shop->id,
                'name' => $shop->name,
                'slug' => $shop->slug,
                'city' => $shop->city,
                'state' => $shop->state,
                'max_file_size_mb' => \App\Models\SystemSetting::getMaxUploadMb('standard'),
                'upload_limits_mb' => \App\Models\SystemSetting::getAllMaxUploadLimits(),
                'currency' => $shop->settings?->currency ?? 'INR',
            ],
        ]);
    }

    public function pricing(string $slug): JsonResponse
    {
        $shop = Shop::where('slug', $slug)
            ->where('status', Shop::STATUS_ACTIVE)
            ->where('qr_enabled', true)
            ->firstOrFail();
        $this->pricingService->ensureDefaultRules($shop);

        return response()->json([
            'success' => true,
            'data' => [
                'rules' => $shop->pricingRules()->where('is_active', true)->get(),
                'services' => $shop->services()->where('is_active', true)->get(),
            ],
        ]);
    }

    public function printers(string $slug): JsonResponse
    {
        $shop = Shop::where('slug', $slug)
            ->where('status', Shop::STATUS_ACTIVE)
            ->where('qr_enabled', true)
            ->firstOrFail();
        $printers = $shop->printers()->with('capabilities')->where('is_enabled', true)->get();

        return response()->json([
            'success' => true,
            'data' => $printers,
        ]);
    }

    public function uploadDocument(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'file' => ['required', 'file'],
            'upload_mode' => ['nullable', 'string', 'in:standard,pdf,passport,passport_photo,macro,macro_print,id_card'],
            'replace_document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'replace_upload_token' => ['nullable', 'string', 'size:64'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_mobile' => ['nullable', 'string', 'max:20'],
        ]);

        $shop = Shop::with('settings')->where('slug', $validated['shop_slug'])->firstOrFail();
        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json([
                'success' => false,
                'message' => 'Shop is not accepting uploads.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($shop->isCurrentlyClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'This shop is currently closed. Please visit again during working hours.',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            app(\App\Services\PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Shop license is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        $customer = null;
        if (!empty($validated['customer_mobile']) || !empty($validated['customer_name'])) {
            $customer = Customer::firstOrCreate(
                ['shop_id' => $shop->id, 'mobile' => $validated['customer_mobile'] ?? null],
                ['name' => $validated['customer_name'] ?? 'Guest Customer', 'user_id' => $request->user()?->id]
            );
        }

        $document = $this->documentService->upload($shop, $request->file('file'), $customer, $validated['upload_mode'] ?? 'standard');

        if (!empty($validated['replace_document_id']) && !empty($validated['replace_upload_token'])) {
            $oldDoc = Document::where('id', (int) $validated['replace_document_id'])
                ->where('shop_id', $shop->id)
                ->where('status', '!=', 'deleted')
                ->whereDoesntHave('orderItems')
                ->first();
            if ($oldDoc && $oldDoc->id !== $document->id && $oldDoc->verifyUploadToken((string) $validated['replace_upload_token'])) {
                $this->documentService->purgeStoredFilesAndMarkDeleted($oldDoc, 'replaced_by_edit', 'Original draft image deleted after edited replacement upload.');
            }
        }

        $previewUrl = URL::temporarySignedRoute(
            'api.v1.documents.preview',
            now()->addMinutes(30),
            ['document' => $document->id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Document uploaded successfully.',
            'data' => [
                'id' => $document->id,
                'upload_token' => $document->uploadToken(),
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'file_size_bytes' => $document->file_size_bytes,
                'page_count' => $document->page_count,
                'preview_url' => $previewUrl,
            ],
        ], Response::HTTP_CREATED);
    }

    public function uploadIdCard(Request $request, \App\Services\PassportPhotoService $passportService): JsonResponse
    {
        $maxIdCardMb = \App\Models\SystemSetting::getMaxUploadMb('id_card');
        $maxIdCardKb = $maxIdCardMb * 1024;
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'front_image' => ['required', 'file', 'mimetypes:image/jpeg,image/pjpeg,image/jpg,image/jfif,image/png,image/x-png,image/webp,image/bmp,image/gif', "max:{$maxIdCardKb}"],
            'back_image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/pjpeg,image/jpg,image/jfif,image/png,image/x-png,image/webp,image/bmp,image/gif', "max:{$maxIdCardKb}"],
            'layout' => ['nullable', 'in:horizontal,vertical'],
        ], [
            'front_image.max' => "Front image exceeds the maximum upload limit of {$maxIdCardMb} MB for Aadhar / PAN mode.",
            'back_image.max' => "Back image exceeds the maximum upload limit of {$maxIdCardMb} MB for Aadhar / PAN mode.",
        ]);

        $shop = Shop::with('settings')->where('slug', $validated['shop_slug'])->firstOrFail();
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
            app(\App\Services\PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Shop license is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        $frontBytes = (string) file_get_contents($validated['front_image']->getRealPath());
        $backBytes = $request->hasFile('back_image')
            ? (string) file_get_contents($validated['back_image']->getRealPath())
            : null;
        $layout = (string) ($validated['layout'] ?? 'horizontal');
        $pngBytes = $passportService->generateIdCardSheetBytes($frontBytes, $backBytes, 300, $layout);

        $quota = app(\App\Services\PlanQuotaService::class);
        $reservation = $quota->reserveStorageBytes($shop, strlen($pngBytes));

        $storedName = 'id_card_' . \Illuminate\Support\Str::uuid() . '.png';
        $storedPath = "documents/{$shop->id}/{$storedName}";
        try {
            Storage::disk('local')->put($storedPath, $pngBytes);

            $retentionMinutes = \App\Models\SystemSetting::getDocumentRetentionMinutes();
            $document = Document::create([
                'shop_id' => $shop->id,
                'user_id' => $request->user()?->id,
                'original_name' => 'aadhar-pan-a4-sheet.png',
                'stored_name' => $storedName,
                'stored_path' => $storedPath,
                'mime_type' => 'image/png',
                'file_size_bytes' => strlen($pngBytes),
                'page_count' => 1,
                'file_hash' => hash('sha256', $pngBytes),
                'status' => 'processed',
                'expires_at' => now()->addMinutes($retentionMinutes),
            ]);

            $quota->commitStorageReservation($reservation, strlen($pngBytes));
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
            'message' => 'ID Card A4 sheet generated successfully.',
            'data' => [
                'id' => $document->id,
                'upload_token' => $document->uploadToken(),
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'file_size_bytes' => $document->file_size_bytes,
                'page_count' => 1,
                'preview_url' => $previewUrl,
            ],
        ], Response::HTTP_CREATED);
    }

    public function showDocument(Request $request, Document $document): JsonResponse
    {
        if (!$request->hasValidSignature() && !$request->user()?->belongsToShop($document->shop)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized document access.'], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $document->id,
                'shop_id' => $document->shop_id,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'page_count' => $document->page_count,
                'status' => $document->status,
            ],
        ]);
    }

    public function previewDocument(Request $request, Document $document): StreamedResponse|JsonResponse
    {
        if (!$request->hasValidSignature()) {
            return response()->json(['success' => false, 'message' => 'Invalid or expired preview link.'], Response::HTTP_FORBIDDEN);
        }

        if (!Storage::disk('local')->exists($document->stored_path)) {
            return response()->json(['success' => false, 'message' => 'Document file not found.'], Response::HTTP_NOT_FOUND);
        }

        return Storage::disk('local')->response($document->stored_path, basename((string) $document->original_name), [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; object-src 'self'; script-src 'none'; frame-ancestors 'self'",
        ]);
    }

    public function calculateOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shop_slug' => ['required', 'string', 'exists:shops,slug'],
            'document_id' => ['required', 'integer', 'exists:documents,id'],
            'upload_token' => ['required', 'string', 'size:64'],
            'printer_id' => ['nullable', 'integer'],
            'print_category' => ['nullable', 'in:pdf,passport_photo,id_card'],
            'paper_size' => ['required', \App\Models\PricingRule::paperSizeValidationRule()],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double,double_long,double_short'],
            'duplex_edge' => ['nullable', 'in:long_edge,short_edge'],
            'page_range' => ['nullable', 'string', 'max:120'],
            'color_pages' => ['nullable', 'string', 'max:120'],
            'clamp_color_pages' => ['nullable', 'boolean'],
            'copies' => ['required', 'integer', 'min:1', 'max:200'],
            'photo_count_per_sheet' => ['nullable', 'integer', 'min:1', 'max:48'],
            'service_id' => ['nullable', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ]);

        $normalizedDuplex = \App\Models\OrderSetting::normalizeDuplexSelection(
            $validated['print_side'],
            $validated['duplex_edge'] ?? null
        );
        $validated['print_side'] = $normalizedDuplex['print_side'];
        $validated['duplex_edge'] = $normalizedDuplex['duplex_edge'];

        $shop = Shop::with('settings')->where('slug', $validated['shop_slug'])->firstOrFail();
        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            return response()->json([
                'success' => false,
                'message' => 'Shop is not accepting orders.',
            ], Response::HTTP_FORBIDDEN);
        }
        $document = Document::where('id', $validated['document_id'])
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        if (!$document->verifyUploadToken($validated['upload_token'])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid document upload token. Please re-upload your document.',
            ], Response::HTTP_FORBIDDEN);
        }

        $calculation = $this->pricingService->calculateWithSplit($shop, $document, $validated);

        /** @var \App\Services\SmartPrinterRoutingService $routingService */
        $routingService = app(\App\Services\SmartPrinterRoutingService::class);
        $splitEntries = $this->pricingService->buildSplitEntries($shop, $document, $validated);
        $unavailableModes = [];
        foreach ($splitEntries as $entry) {
            $cfg = $entry['config'] ?? $validated;
            if (!$routingService->hasCompatibleOnlinePrinter($shop, $cfg)) {
                $modeLabel = match ($cfg['print_mode'] ?? 'bw') {
                    'color' => 'Color',
                    'grayscale' => 'Grayscale',
                    default => 'B&W',
                };
                if (($cfg['print_side'] ?? 'single') === 'double') {
                    $modeLabel .= ' (Double-Sided)';
                }
                $unavailableModes[$modeLabel] = true;
            }
        }

        $calculation['printer_available'] = empty($unavailableModes);
        $calculation['printer_warning'] = empty($unavailableModes)
            ? null
            : ('Selected printer mode (' . implode(' + ', array_keys($unavailableModes)) . ') is currently offline at the shop. Please switch print mode or ask the shopkeeper to turn ON that printer before paying online.');

        return response()->json([
            'success' => true,
            'data' => $calculation,
        ]);
    }
}
