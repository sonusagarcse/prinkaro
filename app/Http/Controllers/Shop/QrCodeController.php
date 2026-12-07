<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shop;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class QrCodeController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $qrSvg = $this->renderSvg($shop->portalUrl());

        return view('shop.qr.index', compact('shop', 'qrSvg'));
    }

    public function download(Request $request): Response
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $format = strtolower((string) $request->query('format', 'svg'));
        if ($format === 'png') {
            $png = $this->renderPng($shop->portalUrl());
            return response($png, 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'attachment; filename="' . $shop->slug . '-qr.png"',
            ]);
        }

        $svg = $this->renderSvg($shop->portalUrl());

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="' . $shop->slug . '-qr.svg"',
        ]);
    }

    public function poster(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $url = $shop->portalUrl();
        $qrSvg = $this->renderSvg($url, 1);
        $qrPngDataUri = 'data:image/png;base64,' . base64_encode($this->renderPng($url, 1));

        return view('shop.qr.poster', compact('shop', 'qrSvg', 'qrPngDataUri'));
    }

    public function regenerate(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $shop->update(['qr_code_token' => Str::random(32)]);
        AuditLog::record('shop.qr_regenerated', $request->user(), $shop, null, null, $request);

        return back()->with('success', 'QR code token regenerated.');
    }

    public function toggle(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $shop->update(['qr_enabled' => !$shop->qr_enabled]);
        AuditLog::record('shop.qr_toggled', $request->user(), $shop, null, ['qr_enabled' => $shop->qr_enabled], $request);

        return back()->with('success', 'QR portal status updated.');
    }

    private function renderSvg(string $url, int $quietzone = 4): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'quietzoneSize' => $quietzone,
            'outputBase64' => false,
        ]);

        return (new QRCode($options))->render($url);
    }

    private function renderPng(string $url, int $quietzone = 4): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 14,
            'quietzoneSize' => $quietzone,
            'outputBase64' => false,
        ]);

        return (new QRCode($options))->render($url);
    }
}
