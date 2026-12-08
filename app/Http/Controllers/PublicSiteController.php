<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function sitemapXml(): Response
    {
        $staticUrls = [
            ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('about'), 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('contact'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => route('terms'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('privacy'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('refund'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('shipping'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => route('sitemap'), 'changefreq' => 'weekly', 'priority' => '0.4'],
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

        $xml = response()
            ->view('pages.sitemap-xml', compact('staticUrls', 'shopUrls'))
            ->header('Content-Type', 'application/xml; charset=utf-8');

        return $xml;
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
            'Disallow: /shop/dashboard',
            'Disallow: /shop/orders',
            'Disallow: /shop/queue',
            'Disallow: /shop/payments',
            'Disallow: /shop/settlements',
            'Disallow: /shop/reports',
            'Disallow: /shop/settings',
            'Disallow: /orders/',
            '',
            "Sitemap: {$sitemapUrl}",
        ];

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
