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
        $posterQrSvg = $this->renderSvg($shop->portalUrl(), 1);
        $templates = $this->posterTemplates();
        $selectedTemplate = $this->resolvePosterTemplate((string) $request->query('template', ''), $templates);

        return view('shop.qr.index', compact('shop', 'qrSvg', 'posterQrSvg', 'templates', 'selectedTemplate'));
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

        return $this->renderPosterView($shop, (string) $request->query('template', ''));
    }

    public function renderPosterView(
        Shop $shop,
        string $requestedTemplate = '',
        ?string $backUrl = null,
        ?string $backLabel = null,
        ?string $posterUrlBase = null
    ): View {
        $url = $shop->portalUrl();
        $qrSvg = $this->renderSvg($url, 1);
        $qrPngDataUri = 'data:image/png;base64,' . base64_encode($this->renderPng($url, 1));
        $templates = $this->posterTemplates();
        $activeTemplate = $this->resolvePosterTemplate($requestedTemplate, $templates);

        return view('shop.qr.poster', compact(
            'shop',
            'qrSvg',
            'qrPngDataUri',
            'templates',
            'activeTemplate',
            'backUrl',
            'backLabel',
            'posterUrlBase'
        ));
    }

    /**
     * Poster template definitions with distinct QR code and shop-name coordinates per image.
     *
     * @return array<string, array<string, mixed>>
     */
    private function posterTemplates(): array
    {
        return [
            'classic' => [
                'key' => 'classic',
                'name' => 'Classic Counter Poster',
                'badge' => 'English',
                'description' => 'Clean blue & orange counter stand design',
                'image' => 'images/qr-poster-template.jpg',
                'aspect' => '724 / 1024',
                'width' => 1754,
                'height' => 2480,
                'qr' => [
                    'center_x' => 47.72,
                    'center_y' => 41.94,
                    'size' => 32.80,
                    'radius' => 6,
                ],
                'shop_name' => [
                    'left' => 32.60,
                    'top' => 18.16,
                    'width' => 53.87,
                    'height' => 6.84,
                    'color' => '#0b2d6b',
                ],
            ],
            'hindi_story' => [
                'key' => 'hindi_story',
                'name' => 'Hindi Story Poster',
                'badge' => 'Hindi Special',
                'description' => 'Babumoshai comic style with Hindi service highlights',
                'image' => 'images/qr-poster-hindi-story.jpg',
                'aspect' => '724 / 1024',
                'width' => 1754,
                'height' => 2480,
                'qr' => [
                    'center_x' => 50.76,
                    'center_y' => 55.52,
                    'size' => 24.50,
                    'radius' => 6,
                ],
                'shop_name' => [
                    'left' => 21.00,
                    'top' => 70.31,
                    'width' => 70.80,
                    'height' => 4.69,
                    'color' => '#0b2d6b',
                ],
            ],
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $templates
     * @return array<string, mixed>
     */
    private function resolvePosterTemplate(string $requestedKey, array $templates): array
    {
        $key = strtolower(trim($requestedKey));

        return $templates[$key] ?? $templates['classic'];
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
