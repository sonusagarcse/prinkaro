<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\PassportPhotoService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CustomerPortalController extends Controller
{
    public function __construct(private readonly PricingService $pricingService)
    {
    }

    public function show(Request $request, string $slug): View|Response
    {
        $shop = Shop::with(['settings', 'printers.capabilities', 'printers.duplexProfile'])
            ->where('slug', $slug)
            ->firstOrFail();

        if ($shop->status !== Shop::STATUS_ACTIVE) {
            abort(403, 'This shop printing portal is currently unavailable.');
        }

        if (!$shop->qr_enabled) {
            $shopHours = $shop->getScheduleSettings();
            $openTimeFormatted = Shop::formatTime12h($shopHours['open_time']);
            $closeTimeFormatted = Shop::formatTime12h($shopHours['close_time']);

            return response()->view('customer.shop-closed', [
                'shop' => $shop,
                'shopHours' => $shopHours,
                'openTimeFormatted' => $openTimeFormatted,
                'closeTimeFormatted' => $closeTimeFormatted,
                'closedMode' => 'qr_disabled',
            ], 403);
        }

        try {
            app(\App\Services\PlanQuotaService::class)->assertShopLicenseAllowsOrders($shop);
        } catch (\Illuminate\Validation\ValidationException $e) {
            abort(403, collect($e->errors())->flatten()->first() ?: 'This shop printing portal is currently unavailable.');
        }

        if ($shop->isCurrentlyClosed()) {
            $shopHours = $shop->getScheduleSettings();
            $openTimeFormatted = Shop::formatTime12h($shopHours['open_time']);
            $closeTimeFormatted = Shop::formatTime12h($shopHours['close_time']);

            return view('customer.shop-closed', compact('shop', 'shopHours', 'openTimeFormatted', 'closeTimeFormatted'));
        }

        $scanSessionKey = 'qr_scan_counted_' . $shop->id;
        if (!$request->session()->has($scanSessionKey)) {
            $shop->increment('qr_scans_count');
            $request->session()->put($scanSessionKey, true);
        }
        $rules = $shop->pricingRules()->where('is_active', true)->get();
        if ($rules->isEmpty()) {
            $this->pricingService->ensureDefaultRules($shop);
            $rules = $shop->pricingRules()->where('is_active', true)->get();
        }
        $printers = $shop->printers->where('is_enabled', true)->values();
        $services = collect();

        $hasAutoDuplex = $printers->contains(fn ($p) => (bool) ($p->capabilities?->supports_duplex));
        $hasManualDuplex = $printers->contains(fn ($p) => $p->duplexProfile && $p->duplexProfile->isManualDuplexReady());

        if ($hasAutoDuplex) {
            $duplexAvailability = 'automatic';
            $duplexLabel = 'Automatic Duplex';
            $duplexEta = 'Standard (~1-2 min)';
        } elseif ($hasManualDuplex) {
            $duplexAvailability = 'manual';
            $duplexLabel = 'Manual Duplex';
            $duplexEta = 'Two-Pass (~3-5 min)';
        } else {
            $duplexAvailability = 'unavailable';
            $duplexLabel = 'Unavailable';
            $duplexEta = null;
        }

        $gatewayEnabled = \App\Services\SiteSettingsService::isGatewayEnabled();
        $agentOffline = $shop->isAgentOfflineForPrinting();
        /** @var \App\Services\SmartPrinterRoutingService $routingService */
        $routingService = app(\App\Services\SmartPrinterRoutingService::class);
        $printerModeStatus = [
            'bw_online' => $routingService->hasCompatibleOnlinePrinter($shop, ['print_mode' => 'bw', 'print_side' => 'single', 'paper_size' => 'A4']),
            'color_online' => $routingService->hasCompatibleOnlinePrinter($shop, ['print_mode' => 'color', 'print_side' => 'single', 'paper_size' => 'A4']),
        ];

        $modeUploadLimitsMb = \App\Models\SystemSetting::getAllMaxUploadLimits();

        return view('customer.portal', compact('shop', 'rules', 'printers', 'services', 'duplexAvailability', 'duplexLabel', 'duplexEta', 'gatewayEnabled', 'agentOffline', 'printerModeStatus', 'modeUploadLimitsMb'));
    }

    public function passportPreview(Request $request, string $slug, PassportPhotoService $passportService): JsonResponse
    {
        $shop = Shop::with('settings')->where('slug', $slug)->firstOrFail();
        $validated = $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
            'paper_size' => ['required', 'string', 'in:A4,A3'],
            'photo_count' => ['required', 'integer', 'min:1', 'max:48'],
        ]);

        $bytes = file_get_contents($validated['image']->getRealPath());
        $dataUri = $passportService->generatePassportPreviewDataUri(
            $shop,
            (string) $bytes,
            $validated['paper_size'],
            (int) $validated['photo_count']
        );

        return response()->json(['preview_url' => $dataUri]);
    }

    public function idCardPreview(Request $request, string $slug, PassportPhotoService $passportService): JsonResponse
    {
        Shop::where('slug', $slug)->firstOrFail();
        $validated = $request->validate([
            'front_image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
            'back_image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
        ]);

        $frontBytes = (string) file_get_contents($validated['front_image']->getRealPath());
        $backBytes = (string) file_get_contents($validated['back_image']->getRealPath());

        $dataUri = $passportService->generateIdCardSheetDataUri($frontBytes, $backBytes);

        return response()->json(['preview_url' => $dataUri]);
    }
}
