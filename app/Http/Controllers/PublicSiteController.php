<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function sitemapXml(): Response
    {
        $todayIso = now()->startOfDay()->toAtomString();
        $staticUrls = [
            ['loc' => route('home'), 'lastmod' => $todayIso, 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('about'), 'lastmod' => $todayIso, 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('contact'), 'lastmod' => $todayIso, 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => route('terms'), 'lastmod' => $todayIso, 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('privacy'), 'lastmod' => $todayIso, 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('refund'), 'lastmod' => $todayIso, 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('shipping'), 'lastmod' => $todayIso, 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('sitemap'), 'lastmod' => $todayIso, 'changefreq' => 'weekly', 'priority' => '0.4'],
        ];

        $shopUrls = Shop::query()
            ->where('status', Shop::STATUS_ACTIVE)
            ->where('qr_enabled', true)
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at'])
            ->map(fn (Shop $shop): array => [
                'loc' => route('customer.portal', $shop->slug),
                'lastmod' => $shop->updated_at?->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => '0.6',
            ]);

        return response()
            ->view('pages.sitemap-xml', compact('staticUrls', 'shopUrls'))
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }

    public function sitemapHtml(): View
    {
        $shops = Shop::query()
            ->where('status', Shop::STATUS_ACTIVE)
            ->where('qr_enabled', true)
            ->orderBy('name')
            ->limit(100)
            ->get(['name', 'slug', 'city', 'state']);

        return view('pages.sitemap', compact('shops'));
    }

    public function robotsTxt(): Response
    {
        $sitemapUrl = route('sitemap.xml');
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin/',
            'Disallow: /api/',
            'Disallow: /customer/',
            'Disallow: /download/',
            'Disallow: /select-plan/',
            'Disallow: /orders/',
            'Disallow: /shop/dashboard',
            'Disallow: /shop/setup-guide',
            'Disallow: /shop/onboarding',
            'Disallow: /shop/profile',
            'Disallow: /shop/staff',
            'Disallow: /shop/license',
            'Disallow: /shop/plans',
            'Disallow: /shop/qr',
            'Disallow: /shop/pricing',
            'Disallow: /shop/payment-settings',
            'Disallow: /shop/merchant-onboarding',
            'Disallow: /shop/payments',
            'Disallow: /shop/settlements',
            'Disallow: /shop/orders',
            'Disallow: /shop/queue',
            'Disallow: /shop/jobs',
            'Disallow: /shop/manual-print',
            'Disallow: /shop/printers',
            'Disallow: /shop/routing',
            'Disallow: /shop/duplex',
            'Disallow: /shop/reports',
            'Disallow: /shop/reviews',
            'Disallow: /shop/help-support',
            'Disallow: /shop/switch',
            'Disallow: /shop/settings',
            '',
            "Sitemap: {$sitemapUrl}",
        ];

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
