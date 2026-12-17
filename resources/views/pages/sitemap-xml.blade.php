{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($staticUrls as $item)
    <url>
        <loc>{{ $item['loc'] }}</loc>
        @if(!empty($item['lastmod']))
            <lastmod>{{ $item['lastmod'] }}</lastmod>
        @endif
        <changefreq>{{ $item['changefreq'] }}</changefreq>
        <priority>{{ $item['priority'] }}</priority>
    </url>
@endforeach
@foreach($shopUrls as $shopUrl)
    <url>
        <loc>{{ $shopUrl['loc'] }}</loc>
        @if(!empty($shopUrl['lastmod']))
            <lastmod>{{ $shopUrl['lastmod'] }}</lastmod>
        @endif
        <changefreq>{{ $shopUrl['changefreq'] }}</changefreq>
        <priority>{{ $shopUrl['priority'] }}</priority>
    </url>
@endforeach
</urlset>
