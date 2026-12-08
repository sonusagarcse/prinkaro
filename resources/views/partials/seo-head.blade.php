@php
    $resolvedBrand = $brandName ?? ($site['site_brand_name'] ?? 'EazyPrynt');
    $metaTitle = trim((string) ($seoTitle ?? ($resolvedBrand . ' – QR Se Print Software')));
    $metaDesc = trim((string) ($seoDescription ?? ($site['seo_home_description'] ?? 'QR-to-Print automation software for Indian Cyber Cafes, CSCs, and Xerox shops. Scan, upload, pay via UPI, and print automatically.')));
    $metaKeywords = trim((string) ($seoKeywords ?? ($site['seo_keywords'] ?? '')));
    $metaRobots = trim((string) ($seoRobots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'));
    $canonicalUrl = trim((string) ($seoCanonical ?? url()->current()));
    $ogType = trim((string) ($seoOgType ?? 'website'));
    $ogImage = trim((string) ($seoImage ?? ($brandLogoUrl ?: asset('images/hero-printkaro.jpg'))));
@endphp
<meta name="description" content="{{ $metaDesc }}">
@if($metaKeywords !== '')
<meta name="keywords" content="{{ $metaKeywords }}">
@endif
<meta name="robots" content="{{ $metaRobots }}">
<meta name="author" content="{{ $resolvedBrand }}">
<meta name="theme-color" content="#0B3B8C">
<link rel="canonical" href="{{ $canonicalUrl }}">
@if(!empty(trim((string) ($site['google_site_verification'] ?? ''))))
<meta name="google-site-verification" content="{{ trim((string) $site['google_site_verification']) }}">
@endif
@if(!empty(trim((string) ($site['bing_site_verification'] ?? ''))))
<meta name="msvalidate.01" content="{{ trim((string) $site['bing_site_verification']) }}">
@endif

{{-- Open Graph / WhatsApp / Facebook --}}
<meta property="og:type" content="{{ $ogType }}">
<meta property="og:locale" content="en_IN">
<meta property="og:site_name" content="{{ $resolvedBrand }}">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDesc }}">
<meta property="og:url" content="{{ $canonicalUrl }}">
<meta property="og:image" content="{{ $ogImage }}">

{{-- Twitter / X Card --}}
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $metaTitle }}">
<meta name="twitter:description" content="{{ $metaDesc }}">
<meta name="twitter:image" content="{{ $ogImage }}">

{{-- Performance & Font Preconnects --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
