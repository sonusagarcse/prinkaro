<!DOCTYPE html>
<html lang="en">
@php
    $resolvedBrand = $brandName ?? 'EazyPrynt';
    $defaultHomeTitle = 'EazyPrynt – QR Print Ordering & Online Printing Platform';
    $rawHomeTitle = trim((string) ($site['seo_home_title'] ?? $defaultHomeTitle));
    $homeTitle = ($rawHomeTitle === $defaultHomeTitle && $resolvedBrand !== 'EazyPrynt')
        ? str_replace('EazyPrynt', $resolvedBrand, $rawHomeTitle)
        : $rawHomeTitle;
    $homeDesc = trim((string) ($site['seo_home_description'] ?? 'EazyPrynt is an online print ordering platform for local print shops. Scan QR, upload PDFs or photos, pay online and collect prints from your nearby shop.'));
    $lowestPlanPrice = isset($plans) && $plans->isNotEmpty() ? (int) round((float) $plans->min('price_monthly')) : null;
    $verifiedSocials = array_values(array_filter([
        \App\Services\SiteSettingsService::safeExternalUrl($site['social_youtube_url'] ?? null),
        \App\Services\SiteSettingsService::safeExternalUrl($site['social_instagram_url'] ?? null),
        \App\Services\SiteSettingsService::safeExternalUrl($site['social_facebook_url'] ?? null),
        \App\Services\SiteSettingsService::safeExternalUrl($site['social_x_url'] ?? null),
    ]));
    $contactEmail = trim((string) ($site['contact_email'] ?? 'support@eazyprynt.in')) ?: 'support@eazyprynt.in';
    $rawContactPhone = trim((string) ($site['contact_phone'] ?? ''));
    $verifiedPhone = ($rawContactPhone !== '' && $rawContactPhone !== '+91 98765 43210') ? $rawContactPhone : null;
    $orgSchema = array_filter([
        '@type' => 'Organization',
        '@id' => route('home') . '#organization',
        'name' => $resolvedBrand,
        'url' => route('home'),
        'description' => $homeDesc,
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $brandLogoUrl ?: asset('images/hero-printkaro.jpg'),
        ],
        'sameAs' => $verifiedSocials ?: null,
        'contactPoint' => [
            array_filter([
                '@type' => 'ContactPoint',
                'email' => $contactEmail,
                'telephone' => $verifiedPhone,
                'contactType' => 'customer support',
                'areaServed' => 'IN',
                'availableLanguage' => ['English', 'Hindi'],
            ]),
        ],
    ]);
    $softwareSchema = array_filter([
        '@type' => 'SoftwareApplication',
        '@id' => route('home') . '#software',
        'name' => $resolvedBrand . ' Online Print Ordering & Shop Automation',
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web, Windows 10, Windows 11',
        'description' => $homeDesc,
        'url' => route('home'),
        'publisher' => ['@id' => route('home') . '#organization'],
        'offers' => $lowestPlanPrice !== null ? [
            '@type' => 'Offer',
            'priceCurrency' => 'INR',
            'price' => (string) $lowestPlanPrice,
            'availability' => 'https://schema.org/InStock',
        ] : null,
    ]);
@endphp
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $homeTitle }}</title>
    @include('partials.seo-head', [
        'seoTitle' => $homeTitle,
        'seoDescription' => $homeDesc,
        'seoKeywords' => $site['seo_keywords'] ?? '',
        'seoCanonical' => route('home'),
    ])
    <link rel="icon" href="{{ !empty($brandFaviconUrl) ? $brandFaviconUrl : asset('favicon.ico') }}">
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            $orgSchema,
            [
                '@type' => 'WebSite',
                '@id' => route('home') . '#website',
                'name' => $resolvedBrand,
                'url' => route('home'),
                'description' => $homeDesc,
                'inLanguage' => 'en-IN',
                'publisher' => ['@id' => route('home') . '#organization'],
            ],
            [
                '@type' => 'WebPage',
                '@id' => route('home') . '#webpage',
                'url' => route('home'),
                'name' => $homeTitle,
                'description' => $homeDesc,
                'inLanguage' => 'en-IN',
                'isPartOf' => ['@id' => route('home') . '#website'],
                'about' => ['@id' => route('home') . '#organization'],
            ],
            $softwareSchema,
            [
                '@type' => 'FAQPage',
                '@id' => route('home') . '#faq',
                'mainEntity' => [
                    [
                        '@type' => 'Question',
                        'name' => 'Do customers need to install any mobile app?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'No app required. Customers scan your shop QR code and everything opens directly in Chrome or Safari on their phone.',
                        ],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'Does it work with my existing USB laser or inkjet printer?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'Yes, 100% compatible. ' . $resolvedBrand . ' Agent uses the native Windows Print Spooler, so any printer installed on your Windows 10 or Windows 11 PC works automatically.',
                        ],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'What happens to sensitive customer documents like PAN or Aadhaar?',
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => 'Private and auto-deleted. Documents are stored in private non-public storage, downloaded only by your authorized Print Agent via short-lived signed URLs, and automatically deleted after your retention period.',
                        ],
                    ],
                ],
            ],
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/printing-journey.css') }}?v={{ @filemtime(public_path('css/printing-journey.css')) ?: '1' }}" rel="stylesheet">
    <style>
        :root {
            --brand-primary-blue: #0B3B8C;
            --brand-blue: #1976FF;
            --brand-primary-orange: #FF6A00;
            --brand-orange: #FF8A3D;
            --brand-light-blue: #E8F1FF;
            --brand-bg: #F8FAFF;
            --brand-text: #1F2937;
            --mint-50: #F8FAFF;
            --mint-100: #E8F1FF;
            --mint-200: #cfe0ff;
            --slate-50: #F8FAFF;
            --slate-100: #E8F1FF;
            --slate-200: #dbe6f7;
            --slate-600: #4b5563;
            --slate-700: #374151;
            --slate-800: #1F2937;
            --slate-900: #1F2937;
            --slate-950: #0B3B8C;
            --emerald-500: #1976FF;
            --emerald-600: #FF6A00;
            --emerald-700: #0B3B8C;
        }
        html {
            scroll-behavior: smooth;
            scroll-padding-top: 84px;
        }
        html, body {
            overflow-x: clip;
            max-width: 100%;
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--brand-bg);
            color: var(--brand-text);
            line-height: 1.6;
        }
        h1, h2, h3, h4, h5, h6, .hero-title, .navbar-brand {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .pk-nav-shell {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1030;
            padding: 10px 0;
            transition: transform 0.28s ease, opacity 0.24s ease, padding 0.35s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease;
            background: rgba(232, 241, 255, 0.88);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        .pk-nav-shell .nav-link {
            position: relative;
            padding-bottom: 4px;
            transition: color 0.2s ease;
        }
        .pk-nav-shell .nav-link::after {
            content: '';
            position: absolute;
            left: 0.5rem;
            right: 0.5rem;
            bottom: 0;
            height: 2px;
            background: var(--brand-primary-orange);
            border-radius: 999px;
            transform: scaleX(0);
            transform-origin: center;
            transition: transform 0.22s ease;
        }
        .pk-nav-shell .nav-link:hover {
            color: var(--brand-primary-orange) !important;
        }
        .pk-nav-shell .nav-link:hover::after {
            transform: scaleX(1);
        }
        .pk-nav-inner {
            transition: max-width 0.35s cubic-bezier(0.22, 1, 0.36, 1),
                        border-radius 0.35s cubic-bezier(0.22, 1, 0.36, 1),
                        background-color 0.35s ease,
                        box-shadow 0.35s ease,
                        border-color 0.35s ease,
                        padding 0.35s ease;
            border: 1px solid transparent;
        }
        .pk-nav-shell.has-announcement {
            top: 38px;
        }
        .pk-nav-shell.is-scrolled {
            background: transparent;
            backdrop-filter: none;
            -webkit-backdrop-filter: none;
            padding: 12px 12px;
        }
        .pk-nav-shell.is-scrolled .pk-nav-inner {
            max-width: 1040px;
            background: #ffffff;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 999px;
            padding-left: 20px !important;
            padding-right: 20px !important;
            box-shadow: 0 14px 36px -12px rgba(15, 23, 42, 0.14);
        }
        @media (max-width: 991.98px) {
            .pk-nav-shell.is-scrolled .pk-nav-inner {
                border-radius: 22px;
            }
            .pk-nav-shell:not(.is-scrolled) .navbar-collapse.show {
                background: #ffffff;
                border-radius: 16px;
                padding: 12px 16px;
                margin-top: 8px;
                box-shadow: 0 12px 28px -8px rgba(11, 59, 140, 0.14);
            }
        }
        .brand-mark {
            width: 36px; height: 36px; border-radius: 10px;
            background: linear-gradient(135deg, var(--brand-primary-blue), var(--brand-blue)); color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 6px 14px -4px rgba(11, 59, 140, 0.4);
        }
        .btn-emerald, .btn-rose {
            background: var(--brand-primary-orange); color: #fff; border: 0;
            font-weight: 700; border-radius: 999px; padding: 10px 22px;
            transition: transform 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-emerald:hover, .btn-rose:hover {
            background: #e55f00; color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 10px 22px -8px rgba(255, 106, 0, 0.55);
        }
        .btn-brand-blue {
            background: var(--brand-primary-blue); color: #fff; border: 0;
            font-weight: 700; border-radius: 999px; padding: 10px 22px;
        }
        .btn-brand-blue:hover { background: #082d6b; color: #fff; }
        .btn-clean-outline, .btn-stone-outline {
            background: #fff; color: var(--brand-primary-blue);
            border: 1.5px solid var(--brand-primary-blue); font-weight: 600; border-radius: 999px; padding: 10px 22px;
            transition: background-color 0.2s ease, border-color 0.2s ease;
        }
        .btn-clean-outline:hover, .btn-stone-outline:hover {
            background: var(--brand-light-blue); color: var(--brand-primary-blue); border-color: var(--brand-primary-blue);
        }
        .hero-mint {
            overflow-x: clip;
            padding-top: calc(96px + var(--ep-ann-h, 0px)) !important;
            background:
                radial-gradient(55% 65% at 88% 18%, rgba(25, 118, 255, 0.14), transparent 70%),
                radial-gradient(45% 55% at 12% 85%, rgba(255, 106, 0, 0.08), transparent 70%),
                linear-gradient(180deg, var(--brand-light-blue) 0%, var(--brand-bg) 70%, #ffffff 100%);
        }
        .hero-pills-marquee {
            width: 100%;
            overflow: hidden;
            -webkit-mask-image: linear-gradient(to right, transparent 0%, #000 10%, #000 90%, transparent 100%);
            mask-image: linear-gradient(to right, transparent 0%, #000 10%, #000 90%, transparent 100%);
        }
        .hero-pills-track {
            display: flex;
            flex-wrap: nowrap;
            width: max-content;
            gap: 10px;
            animation: heroPillsScroll 16s linear infinite;
        }
        .hero-pills-marquee:hover .hero-pills-track {
            animation-play-state: paused;
        }
        .hero-pills-marquee .check-pill {
            font-size: 0.78rem;
            padding: 5px 12px;
            gap: 5px;
            white-space: nowrap;
            flex-shrink: 0;
        }
        @keyframes heroPillsScroll {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        .hero-title {
            font-size: clamp(2.05rem, 7.6vw, 3.55rem);
            font-weight: 800; letter-spacing: -0.035em; line-height: 1.12; color: var(--slate-950);
        }
        .hero-eyebrow-pill {
            font-size: 0.78rem;
            padding: 5px 14px;
        }
        @media (max-width: 767.98px) {
            .hero-eyebrow-pill { font-size: 0.68rem !important; padding: 4px 10px !important; }
        }
        section h2 {
            font-size: clamp(1.38rem, 4.4vw, 2.05rem);
            line-height: 1.22;
            letter-spacing: -0.02em;
        }
        @keyframes btnLightSweep {
            0% { transform: translateX(-140%) skewX(-22deg); }
            55%, 100% { transform: translateX(260%) skewX(-22deg); }
        }
        .btn-cta-shine {
            position: relative;
        }
        .btn-cta-shine-track {
            position: relative;
            overflow: hidden;
            display: inline-flex;
            align-items: center;
        }
        .btn-cta-shine-track::before {
            content: '';
            position: absolute;
            top: -20%;
            bottom: -20%;
            left: 0;
            width: 42%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.45), transparent);
            animation: btnLightSweep 2.8s ease-in-out infinite;
            pointer-events: none;
        }
        @media (max-width: 767.98px) {
            .hero-mint { padding-top: 84px !important; padding-bottom: 2.25rem !important; }
            .hero-mint .fs-5 { font-size: 0.98rem !important; line-height: 1.55; }
            .hero-mint .btn-lg { font-size: 0.92rem; padding: 0.65rem 1.25rem; }
            .hero-studio-card { padding: 8px; border-radius: 20px; }
            .hero-float-pill { left: 14px; right: 14px; bottom: 14px; padding: 10px 12px; }
            .dark-showcase .btn-lg { font-size: 0.88rem !important; padding: 0.72rem 1.1rem !important; width: 100%; justify-content: center; }
            #compare th, #compare td { padding: 0.65rem 0.75rem !important; font-size: 0.8rem; }
        }
        .hero-studio-card {
            position: relative;
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 26px;
            padding: 12px;
            box-shadow: 0 28px 60px -18px rgba(15, 23, 42, 0.16);
        }
        .hero-studio-img {
            width: 100%;
            height: 360px;
            object-fit: cover;
            border-radius: 18px;
            display: block;
        }
        @media (max-width: 991.98px) {
            .hero-studio-img { height: 270px; }
        }
        .hero-float-pill {
            position: absolute;
            left: 24px;
            right: 24px;
            bottom: 24px;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 16px;
            padding: 12px 14px;
            box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.18);
        }
        .clean-card, .stone-card {
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: 20px;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }
        .clean-card:hover, .stone-card:hover {
            box-shadow: 0 18px 38px -18px rgba(15, 23, 42, 0.12);
        }
        .dark-showcase {
            background: linear-gradient(135deg, #0f172a 0%, #111827 100%);
            color: #fff;
            border: 1px solid var(--slate-800);
            border-radius: 26px;
        }
        .step-num {
            width: 44px; height: 44px; border-radius: 14px;
            background: linear-gradient(135deg, var(--brand-primary-blue), var(--brand-blue)); color: #fff;
            font-weight: 800; font-size: 1rem;
            display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 10px 22px -8px rgba(11, 59, 140, 0.45);
            transition: transform 0.3s ease, background 0.3s ease;
        }
        .ep-step-card {
            position: relative;
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: 22px;
            padding: 1.65rem 1.4rem;
            transition: transform 0.3s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.3s ease, border-color 0.3s ease;
            overflow: hidden;
        }
        .ep-step-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; height: 3px;
            background: linear-gradient(90deg, var(--brand-primary-blue), var(--brand-primary-orange));
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.35s ease;
        }
        .ep-step-card:hover {
            transform: translateY(-6px);
            border-color: rgba(25, 118, 255, 0.35);
            box-shadow: 0 22px 44px -18px rgba(11, 59, 140, 0.18);
        }
        .ep-step-card:hover::before {
            transform: scaleX(1);
        }
        .ep-step-card:hover .step-num {
            transform: scale(1.08) rotate(-4deg);
            background: linear-gradient(135deg, var(--brand-primary-orange), var(--brand-orange));
        }
        .ep-step-badge {
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            color: var(--brand-primary-blue);
            background: var(--brand-light-blue);
            padding: 4px 10px;
            border-radius: 999px;
        }
        .ep-sol-icon {
            width: 48px; height: 48px; border-radius: 14px;
            background: var(--brand-light-blue); color: var(--brand-primary-blue);
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.35rem;
            transition: transform 0.25s ease, background-color 0.25s ease, color 0.25s ease;
        }
        .stone-card:hover .ep-sol-icon {
            transform: translateY(-2px);
            background: var(--brand-primary-orange);
            color: #fff;
        }
        .ep-section-band {
            padding-top: 5.5rem !important;
            padding-bottom: 5.5rem !important;
        }
        @media (max-width: 767.98px) {
            .ep-section-band {
                padding-top: 3.75rem !important;
                padding-bottom: 3.75rem !important;
            }
        }
        .ep-reveal {
            opacity: 0;
            transform: translateY(24px);
            will-change: transform, opacity;
            transition: opacity 0.7s cubic-bezier(0.22, 1, 0.36, 1), transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .ep-reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }
        .ep-wave-word {
            position: relative;
            display: inline-block;
            color: var(--brand-primary-orange);
            padding-bottom: 6px;
        }
        .ep-wave-svg {
            position: absolute;
            left: 0;
            right: 0;
            bottom: -1px;
            width: 100%;
            height: 11px;
            overflow: visible;
            pointer-events: none;
        }
        .ep-wave-svg path {
            fill: none;
            stroke: var(--brand-primary-orange);
            stroke-width: 3.2;
            stroke-linecap: round;
            stroke-dasharray: 240;
            stroke-dashoffset: 240;
            transition: stroke-dashoffset 0.9s cubic-bezier(0.22, 1, 0.36, 1) 0.15s;
        }
        .ep-wave-word.is-visible .ep-wave-svg path,
        .ep-reveal.is-visible .ep-wave-svg path {
            stroke-dashoffset: 0;
        }
        @media (prefers-reduced-motion: reduce) {
            .ep-reveal { opacity: 1; transform: none; transition: none; }
            .ep-wave-svg path { stroke-dashoffset: 0; transition: none; }
        }
        .check-pill {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 0.85rem; font-weight: 600; color: var(--slate-800);
            background: #fff; border: 1px solid rgba(15, 23, 42, 0.08);
            padding: 7px 14px; border-radius: 999px;
            box-shadow: 0 4px 12px -6px rgba(15, 23, 42, 0.08);
        }
        .pricing-featured {
            border: 2px solid var(--brand-primary-blue);
            box-shadow: 0 20px 42px -14px rgba(11, 59, 140, 0.18);
        }
        .ep-faq-list {
            display: grid;
            gap: 14px;
        }
        .ep-faq-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 20px !important;
            overflow: hidden;
            box-shadow: 0 10px 28px -18px rgba(11, 59, 140, 0.14);
            transition: border-color 0.25s ease, box-shadow 0.25s ease, transform 0.25s ease;
        }
        .ep-faq-card:hover {
            border-color: rgba(25, 118, 255, 0.35);
            box-shadow: 0 18px 36px -18px rgba(11, 59, 140, 0.2);
        }
        .ep-faq-btn {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 1.12rem !important;
            font-weight: 700 !important;
            color: var(--brand-primary-blue) !important;
            padding: 1.35rem 1.65rem !important;
            background: #ffffff !important;
            gap: 14px;
        }
        .ep-faq-btn:not(.collapsed) {
            background: linear-gradient(90deg, var(--brand-light-blue) 0%, #ffffff 100%) !important;
            color: var(--brand-primary-blue) !important;
            box-shadow: none !important;
        }
        .ep-faq-btn:focus {
            box-shadow: none !important;
        }
        .ep-faq-num {
            width: 34px; height: 34px; border-radius: 10px;
            background: var(--brand-light-blue); color: var(--brand-primary-blue);
            font-size: 0.82rem; font-weight: 800;
            display: inline-flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            transition: background-color 0.25s ease, color 0.25s ease;
        }
        .ep-faq-btn:not(.collapsed) .ep-faq-num {
            background: var(--brand-primary-orange);
            color: #ffffff;
        }
        .ep-faq-body {
            font-size: 1.04rem !important;
            line-height: 1.72;
            color: var(--brand-text);
            background: #F8FAFF;
            border-top: 1px solid rgba(25, 118, 255, 0.14);
            padding: 1.25rem 1.65rem 1.45rem 4.65rem !important;
        }
        .ep-faq-answer-box {
            border-left: 3px solid var(--brand-primary-orange);
            padding-left: 14px;
        }
        @media (max-width: 767.98px) {
            .ep-faq-btn { font-size: 1rem !important; padding: 1.1rem 1.15rem !important; }
            .ep-faq-body { font-size: 0.96rem !important; padding: 1rem 1.15rem 1.2rem 1.15rem !important; }
        }
        .accordion-button:not(.collapsed) {
            background-color: var(--mint-50);
            color: var(--slate-950);
            box-shadow: none;
        }
    </style>
</head>
<body>
@php
    $announcementText = trim((string) ($site['announcement_banner'] ?? ''));
@endphp
@include('partials.announcement-banner')

<header id="pkNavbar" class="pk-nav-shell {{ $announcementText !== '' ? 'has-announcement' : '' }}">
    <nav class="navbar navbar-expand-lg py-1">
        <div class="container pk-nav-inner py-1">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="{{ route('home') }}">
                @if(!empty($brandLogoUrl))
                    <img src="{{ $brandLogoUrl }}" alt="{{ $resolvedBrand }} – Online Print • Local Pickup" style="height: 38px; width: auto; max-width: 190px; object-fit: contain;">
                @else
                    <span class="brand-mark"><i class="bi bi-qr-code-scan"></i></span>
                    <span style="color: var(--brand-primary-blue);">{{ $site['site_brand_name'] }}</span>
                @endif
            </a>
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav mx-auto gap-lg-3 fw-medium small">
                    <li class="nav-item"><a class="nav-link text-dark" href="#how-it-works">How It Works</a></li>
                    <li class="nav-item"><a class="nav-link text-dark" href="#compare">Compare</a></li>
                    <li class="nav-item"><a class="nav-link text-dark" href="#pricing">Pricing</a></li>
                    <li class="nav-item"><a class="nav-link text-dark" href="{{ route('about') }}">About</a></li>
                    <li class="nav-item"><a class="nav-link text-dark" href="{{ route('contact') }}">Contact</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                    @auth
                        <a href="{{ auth()->user()->dashboardRoute() }}" class="btn btn-emerald btn-sm px-3">Open Dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-clean-outline btn-sm px-3">Login</a>
                        <a href="{{ route('register') }}" class="btn btn-emerald btn-sm px-3">Start Free Trial</a>
                    @endauth
                </div>
            </div>
        </div>
    </nav>
</header>

<main>
<section class="hero-mint py-5">
    <div class="container py-lg-4">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6 text-center text-lg-start">
                <div class="d-inline-flex align-items-center gap-2 rounded-pill bg-white border mb-3 fw-semibold shadow-sm hero-eyebrow-pill" style="border-color: rgba(11, 59, 140, 0.15) !important;">
                    <span class="rounded-circle d-inline-block flex-shrink-0" style="width:7px;height:7px;background: var(--brand-primary-orange);"></span>
                    <span style="color: var(--brand-primary-blue);">{{ $site['hero_badge'] }}</span>
                </div>
                <h1 class="hero-title mb-3">
                    {{ $site['hero_title_line1'] }}<br>
                    <span style="color: var(--emerald-600);">{{ $site['hero_title_highlight'] }}</span> {{ $site['hero_title_line2'] }}
                </h1>
                <p class="fs-5 mb-4 mx-auto mx-lg-0" style="color: var(--slate-600); max-width: 580px;">
                    {{ $site['hero_subtitle'] }}
                </p>
                <div class="d-flex flex-wrap gap-3 mb-4 justify-content-center justify-content-lg-start align-items-center">
                    <a href="{{ route('register') }}" class="btn btn-emerald btn-lg p-0 position-relative d-inline-flex align-items-center btn-cta-shine">
                        <span class="btn-cta-shine-track px-4 py-2 rounded-pill">
                            <span>{{ $site['hero_cta_primary'] }}</span>
                            <i class="bi bi-arrow-right ms-2"></i>
                        </span>
                        <span class="position-absolute top-0 end-0 translate-middle-y badge rounded-pill shadow-sm" style="background: var(--brand-primary-blue); color: #fff; font-size: 0.64rem; padding: 4px 8px; right: -8px !important; top: -2px !important; letter-spacing: 0.03em; z-index: 2;">
                            It's Free
                        </span>
                    </a>
                    <a href="#how-it-works" class="btn btn-clean-outline btn-lg px-4">
                        {{ $site['hero_cta_secondary'] }}
                    </a>
                </div>
                <div class="hero-pills-marquee">
                    <div class="hero-pills-track justify-content-lg-start">
                        <span class="check-pill"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_1'] }}</span>
                        <span class="check-pill"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_2'] }}</span>
                        <span class="check-pill"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_3'] }}</span>
                        <span class="check-pill hero-pills-dup" aria-hidden="true"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_1'] }}</span>
                        <span class="check-pill hero-pills-dup" aria-hidden="true"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_2'] }}</span>
                        <span class="check-pill hero-pills-dup" aria-hidden="true"><i class="bi bi-check-circle-fill" style="color: var(--brand-blue);"></i> {{ $site['hero_pill_3'] }}</span>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <x-hero-shop-showcase :site="$site" :brand-name="$brandName ?? 'EazyPrynt'" />
            </div>
        </div>
    </div>
</section>

<x-printing-journey-3d />

<section id="how-it-works" class="ep-section-band border-top border-bottom" style="background: linear-gradient(180deg, #ffffff 0%, var(--brand-bg) 100%);">
    <div class="container py-2">
        <div class="mb-5 text-center ep-reveal">
            <span class="d-inline-block rounded-pill px-3 py-1 mb-2 small fw-bold" style="background: var(--brand-light-blue); color: var(--brand-primary-blue); letter-spacing: 0.06em; font-size: 0.72rem;">4-STEP AUTOMATION</span>
            <h2 class="fw-extrabold mb-2" style="font-weight: 800; color: var(--brand-primary-blue);">
                How {{ $brandName ?? "EazyPrynt" }} QR Print Ordering <span class="ep-wave-word">Automates<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span> Your Counter
            </h2>
            <p class="text-muted mb-0 mx-auto" style="max-width: 560px;">4 steps from customer's phone to physical paper — without touching your PC.</p>
        </div>
        <div class="row g-3 g-lg-4 text-center text-lg-start">
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 0ms;">
                <div class="ep-step-card h-100">
                    <div class="d-flex align-items-center justify-content-center justify-content-lg-between mb-3 gap-2">
                        <div class="step-num"><i class="bi bi-qr-code-scan"></i></div>
                        <span class="ep-step-badge">STEP 01</span>
                    </div>
                    <h6 class="fw-bold mb-2">Scan Shop QR</h6>
                    <p class="small text-muted mb-0">Customer scans your laminated QR standee using phone camera or Google Lens. Opens in mobile browser.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 80ms;">
                <div class="ep-step-card h-100">
                    <div class="d-flex align-items-center justify-content-center justify-content-lg-between mb-3 gap-2">
                        <div class="step-num"><i class="bi bi-cloud-arrow-up"></i></div>
                        <span class="ep-step-badge">STEP 02</span>
                    </div>
                    <h6 class="fw-bold mb-2">Upload &amp; Configure</h6>
                    <p class="small text-muted mb-0">Uploads PDF, Photo, or ID Card privately. Picks paper size, B&amp;W/Color, Single/Double side, and range.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 160ms;">
                <div class="ep-step-card h-100">
                    <div class="d-flex align-items-center justify-content-center justify-content-lg-between mb-3 gap-2">
                        <div class="step-num"><i class="bi bi-lightning-charge"></i></div>
                        <span class="ep-step-badge">STEP 03</span>
                    </div>
                    <h6 class="fw-bold mb-2">Instant UPI / Cash</h6>
                    <p class="small text-muted mb-0">Server calculates exact price and verifies Razorpay/Cashfree UPI payment (or counter Cash approval).</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 240ms;">
                <div class="ep-step-card h-100">
                    <div class="d-flex align-items-center justify-content-center justify-content-lg-between mb-3 gap-2">
                        <div class="step-num"><i class="bi bi-printer"></i></div>
                        <span class="ep-step-badge">STEP 04</span>
                    </div>
                    <h6 class="fw-bold mb-2">Auto-Print &amp; Route</h6>
                    <p class="small text-muted mb-0">Smart Router picks the fastest compatible printer and Windows Print Agent prints automatically.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Large-Screen YouTube Walkthrough: How to Register Your Shop -->
@php
    $onboardingEmbedUrl = \App\Services\SiteSettingsService::youtubeEmbedUrl($site['onboarding_youtube_url'] ?? null);
    $onboardingVideoTitle = $site['onboarding_video_title'] ?? 'How to Register Your Shop';
    $onboardingVideoSubtitle = $site['onboarding_video_subtitle'] ?? 'Watch this quick step-by-step video to register your cyber cafe, connect your printer, and start accepting QR print orders in minutes.';
@endphp
<section id="register-shop-video" class="py-5 ep-reveal" style="background: #f8fafc;">
    <div class="container py-2">
        <div class="text-center mb-4">
            <span class="d-inline-block rounded-pill px-3 py-1 mb-2 small fw-bold" style="background: rgba(255, 106, 0, 0.12); color: var(--brand-primary-orange); letter-spacing: 0.06em; font-size: 0.72rem;">
                <i class="bi bi-play-circle-fill me-1"></i> VIDEO GUIDE
            </span>
            <h2 class="fw-extrabold mb-2" style="font-weight: 800; color: var(--brand-primary-blue);">
                {{ $onboardingVideoTitle }}
            </h2>
            <p class="text-muted mb-0 mx-auto" style="max-width: 640px;">
                {{ $onboardingVideoSubtitle }}
            </p>
        </div>

        <div class="row justify-content-center">
            <div class="col-12 col-lg-10 col-xl-9">
                <div class="rounded-4 overflow-hidden shadow-lg border" style="background: #091d46; border-color: rgba(11, 59, 140, 0.18) !important;">
                    @if($onboardingEmbedUrl)
                        <div class="ratio ratio-16x9">
                            <iframe
                                src="{{ $onboardingEmbedUrl }}"
                                title="{{ $onboardingVideoTitle }}"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allowfullscreen
                                loading="lazy"
                                style="border: 0;"></iframe>
                        </div>
                    @else
                        <div class="ratio ratio-16x9 d-flex align-items-center justify-content-center text-center text-white p-4" style="background: linear-gradient(135deg, #0B3B8C 0%, #092b66 70%, #FF6A00 160%);">
                            <div class="d-flex flex-column align-items-center justify-content-center h-100">
                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 76px; height: 76px; background: rgba(255, 106, 0, 0.2); border: 2px solid rgba(255, 138, 61, 0.7);">
                                    <i class="bi bi-youtube fs-1" style="color: #ff8a3d;"></i>
                                </div>
                                <h4 class="fw-bold mb-2">{{ $onboardingVideoTitle }}</h4>
                                <p class="text-white-50 mb-3" style="max-width: 460px;">Tutorial video coming soon. Set your YouTube video link in <strong>Admin &rarr; Website CMS</strong> to display it here.</p>
                                <a href="{{ route('register') }}" class="btn btn-sm px-4 py-2 rounded-pill fw-semibold text-white" style="background: var(--brand-primary-orange);">
                                    Register Your Shop Now <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Platform Impact Stats Strip -->
<style>
    .ep-stats-strip {
        background: transparent;
        padding: 2.5rem 0;
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
    }
    .ep-stats-grid {
        display: grid;
        grid-template-columns: repeat(var(--ep-stat-cols, 4), minmax(0, 1fr));
        border-top: 1px solid var(--slate-200);
        border-bottom: 1px solid var(--slate-200);
    }
    .ep-stat-cell {
        position: relative;
        padding: 1.5rem 1.75rem 1.65rem;
        border-right: 1px solid var(--slate-200);
        text-align: left;
    }
    .ep-stat-cell:last-child {
        border-right: none;
    }
    .ep-stat-value {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        font-size: clamp(1.75rem, 2.6vw, 2.35rem);
        font-weight: 800;
        line-height: 1.1;
        letter-spacing: -0.02em;
        margin-bottom: 0.35rem;
        font-variant-numeric: tabular-nums;
        background: linear-gradient(90deg, var(--brand-primary-blue) 0%, var(--brand-primary-orange) 100%);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        display: inline-block;
    }
    .ep-stat-label {
        font-size: 0.85rem;
        color: var(--slate-600);
        font-weight: 500;
        margin: 0;
    }
    .ep-stat-accent {
        position: absolute;
        left: 1.75rem;
        bottom: 0;
        width: 28px;
        height: 2px;
        background: linear-gradient(90deg, var(--brand-primary-blue) 0%, var(--brand-primary-orange) 100%);
    }
    @media (max-width: 991.98px) {
        .ep-stats-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .ep-stat-cell:nth-child(2n) {
            border-right: none;
        }
        .ep-stat-cell:nth-child(1),
        .ep-stat-cell:nth-child(2) {
            border-bottom: 1px solid var(--slate-200);
        }
    }
    @media (max-width: 575.98px) {
        .ep-stat-cell {
            padding: 1.2rem 1.15rem 1.35rem;
        }
        .ep-stat-accent {
            left: 1.15rem;
        }
    }
</style>
@php
    $homeStats = collect([1, 2, 3, 4])->map(fn ($idx) => [
        'value' => trim((string) ($site["stat_{$idx}_value"] ?? '')),
        'label' => trim((string) ($site["stat_{$idx}_label"] ?? '')),
    ])->filter(fn ($item) => $item['value'] !== '' || $item['label'] !== '')->values();
@endphp
@if($homeStats->isNotEmpty())
<section id="platform-stats" class="ep-stats-strip ep-reveal">
    <div class="container">
        <div class="ep-stats-grid" style="--ep-stat-cols: {{ $homeStats->count() }};">
            @foreach($homeStats as $stat)
                <div class="ep-stat-cell">
                    <div class="ep-stat-value" data-stat-target="{{ $stat['value'] }}">{{ $stat['value'] }}</div>
                    <p class="ep-stat-label">{{ $stat['label'] }}</p>
                    <span class="ep-stat-accent"></span>
                </div>
            @endforeach
        </div>
    </div>
</section>
<script>
    (function () {
        const section = document.getElementById('platform-stats');
        if (!section) return;

        const nodes = Array.from(section.querySelectorAll('.ep-stat-value[data-stat-target]'));
        if (!nodes.length) return;

        const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reducedMotion) return;

        const parsed = nodes.map((el) => {
            const raw = (el.getAttribute('data-stat-target') || el.textContent || '').trim();
            const match = raw.match(/^([^\d-]*)([\d,]+(?:\.\d+)?)(.*)$/);
            if (!match) return { el, raw, animatable: false };
            const numPart = match[2];
            const target = parseFloat(numPart.replace(/,/g, ''));
            if (!Number.isFinite(target)) return { el, raw, animatable: false };
            const decimals = (numPart.split('.')[1] || '').length;
            return {
                el,
                raw,
                animatable: true,
                prefix: match[1] || '',
                suffix: match[3] || '',
                target,
                decimals,
                useCommas: numPart.includes(','),
            };
        });

        parsed.forEach((item) => {
            if (item.animatable) {
                item.el.textContent = item.prefix + (0).toFixed(item.decimals) + item.suffix;
            }
        });

        let started = false;
        const startAnimation = () => {
            if (started) return;
            started = true;
            const duration = 1400;
            const startTime = performance.now();

            const formatVal = (val, item) => {
                const fixed = item.decimals > 0 ? val.toFixed(item.decimals) : String(Math.round(val));
                if (!item.useCommas) return fixed;
                const parts = fixed.split('.');
                parts[0] = Number(parts[0]).toLocaleString('en-US');
                return parts.join('.');
            };

            const tick = (now) => {
                const progress = Math.min(1, (now - startTime) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                parsed.forEach((item) => {
                    if (!item.animatable) return;
                    if (progress >= 1) {
                        item.el.textContent = item.raw;
                    } else {
                        item.el.textContent = item.prefix + formatVal(item.target * eased, item) + item.suffix;
                    }
                });
                if (progress < 1) {
                    requestAnimationFrame(tick);
                }
            };

            requestAnimationFrame(tick);
        };

        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    observer.disconnect();
                    startAnimation();
                }
            }, { threshold: 0.2 });
            observer.observe(section);
        } else {
            startAnimation();
        }
    })();
</script>
@endif

<section class="ep-section-band">
    <div class="container">
        <div class="dark-showcase p-4 p-lg-5 position-relative overflow-hidden ep-reveal" style="background: linear-gradient(135deg, #0B3B8C 0%, #092b66 65%, #FF6A00 140%); border: 1px solid rgba(255,255,255,0.12);">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-7 text-center text-lg-start">
                    <span class="badge rounded-pill px-3 py-2 mb-3 fw-semibold" style="background: rgba(255, 106, 0, 0.18); color: #ffd4b3; border: 1px solid rgba(255, 138, 61, 0.4); letter-spacing: 0.06em;">
                        <i class="bi bi-windows me-1"></i> WINDOWS PRINT AGENT
                    </span>
                    <h2 class="fw-bold mb-2" style="letter-spacing: -0.025em;">Print Shop Automation Across Multiple Printers</h2>
                    <p class="text-white-50 mb-4 mx-auto mx-lg-0" style="max-width: 480px;">
                        Automatically picks the fastest idle printer, balances queues, and prints paid jobs in seconds.
                    </p>

                    <div class="d-flex flex-wrap gap-3 small text-white-50 mb-4 justify-content-center justify-content-lg-start">
                        <span><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-orange);"></i> Smart Load Balancing</span>
                        <span><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-orange);"></i> Auto Paper Failover</span>
                        <span><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-orange);"></i> Encrypted Outbound Sync</span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 justify-content-center justify-content-lg-start">
                        <a href="{{ route('agent.download') }}" class="btn btn-lg d-inline-flex align-items-center gap-2 px-4 py-3 fw-bold rounded-pill text-white btn-cta-shine-track" style="background: linear-gradient(135deg, #FF6A00 0%, #FF8A3D 100%); border: 1px solid rgba(255, 255, 255, 0.28); box-shadow: 0 14px 34px -6px rgba(255, 106, 0, 0.55);">
                            <i class="bi bi-windows fs-5"></i>
                            <span>Download Windows Print Agent (.exe)</span>
                            <i class="bi bi-download ms-1"></i>
                        </a>
                        <span class="small text-white-50">Windows 10 / 11 &bull; Plug &amp; Play</span>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="p-3 p-sm-4 rounded-4" style="background: rgba(255, 255, 255, 0.06); border: 1px solid rgba(255, 255, 255, 0.12); backdrop-filter: blur(10px);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="small fw-semibold text-white-50">Smart Queue Router</span>
                            <span class="badge rounded-pill" style="background: rgba(25, 118, 255, 0.25); color: #93c5fd;">
                                <i class="bi bi-circle-fill me-1" style="font-size: 0.45rem;"></i> Live
                            </span>
                        </div>

                        <div class="d-grid gap-2 small">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);">
                                <span class="text-white-50"><i class="bi bi-printer me-2"></i>Canon Color <span class="opacity-75">(10 queued)</span></span>
                                <span class="text-warning fw-semibold">Busy</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(255, 106, 0, 0.16); border: 1px solid rgba(255, 138, 61, 0.55);">
                                <span class="text-white fw-semibold"><i class="bi bi-printer-fill me-2" style="color: var(--brand-orange);"></i>Epson Color <span class="text-white-50 fw-normal">(2 queued)</span></span>
                                <span class="badge rounded-pill" style="background: var(--brand-primary-orange);">Selected &check;</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);">
                                <span class="text-white-50"><i class="bi bi-printer me-2"></i>HP LaserJet <span class="opacity-75">(B&amp;W)</span></span>
                                <span class="text-white-50">Standby</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="compare" class="ep-section-band bg-white border-top border-bottom">
    <div class="container ep-reveal">
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-1" style="color: var(--brand-primary-blue);">
                Traditional Counter vs {{ $brandName ?? "EazyPrynt" }} <span class="ep-wave-word">Online Printing<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span>
            </h2>
            <p class="text-muted small mb-0">See how {{ $brandName ?? "EazyPrynt" }} eliminates counter delays &amp; WhatsApp chaos.</p>
        </div>
        <div class="table-responsive stone-card">
            <table class="table mb-0 align-middle">
                <thead style="background: var(--brand-light-blue);">
                    <tr>
                        <th class="p-3">Daily Counter Problem</th>
                        <th class="p-3 text-muted">Traditional (WhatsApp / Pendrive)</th>
                        <th class="p-3" style="color: var(--brand-primary-blue);">{{ $brandName ?? "EazyPrynt" }} Automated</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <tr>
                        <td class="p-3 fw-semibold">Receiving Customer Files</td>
                        <td class="p-3 text-muted">Save number, WhatsApp chat, or risky USB pendrive</td>
                        <td class="p-3 fw-semibold" style="color: var(--brand-primary-blue);"><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-blue);"></i>1-second QR scan &amp; direct browser upload</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Privacy (Aadhaar / PAN)</td>
                        <td class="p-3 text-muted">Files stay forever in Downloads &amp; WhatsApp history</td>
                        <td class="p-3 fw-semibold" style="color: var(--brand-primary-blue);"><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-blue);"></i>Private storage + automatic retention deletion</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Payment &amp; Billing</td>
                        <td class="p-3 text-muted">Manual page counting &amp; change arguments</td>
                        <td class="p-3 fw-semibold" style="color: var(--brand-primary-blue);"><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-blue);"></i>Exact page-based UPI payment before printing</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Multiple Printers</td>
                        <td class="p-3 text-muted">Manually pick printer every time</td>
                        <td class="p-3 fw-semibold" style="color: var(--brand-primary-blue);"><i class="bi bi-check-circle-fill me-1" style="color: var(--brand-blue);"></i>Smart Load Balancing, Priority &amp; Auto-Fallback</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section id="solutions" class="ep-section-band">
    <div class="container">
        <div class="text-center mb-5 ep-reveal">
            <h2 class="fw-bold mb-1" style="color: var(--brand-primary-blue);">
                Built for Print Shop Automation &amp; <span class="ep-wave-word">Local Print Pickup<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span>
            </h2>
            <p class="text-muted small mb-0">Designed for cyber cafes, CSC operators, and busy xerox stores.</p>
        </div>
        <div class="row g-3 text-center text-lg-start">
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 0ms;">
                <div class="stone-card p-4 h-100">
                    <div class="ep-sol-icon mb-3"><i class="bi bi-pc-display"></i></div>
                    <h6 class="fw-bold">Cyber Cafes</h6>
                    <p class="small text-muted mb-0">Stop crowding at your main PC during exam form &amp; admit card rush.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 80ms;">
                <div class="stone-card p-4 h-100">
                    <div class="ep-sol-icon mb-3"><i class="bi bi-building-check"></i></div>
                    <h6 class="fw-bold">CSC &amp; Digital Seva</h6>
                    <p class="small text-muted mb-0">Keep working on e-Mitra / Jan Seva portals while walk-in prints run automatically.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 160ms;">
                <div class="stone-card p-4 h-100">
                    <div class="ep-sol-icon mb-3"><i class="bi bi-files"></i></div>
                    <h6 class="fw-bold">College Xerox Shops</h6>
                    <p class="small text-muted mb-0">Handle 50-page notes, double-sided discounts, and multi-printer queues effortlessly.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 ep-reveal" style="transition-delay: 240ms;">
                <div class="stone-card p-4 h-100">
                    <div class="ep-sol-icon mb-3"><i class="bi bi-shop"></i></div>
                    <h6 class="fw-bold">Multi-Branch Stores</h6>
                    <p class="small text-muted mb-0">Manage staff roles, printers, pricing, and revenue reports from one cloud dashboard.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    .ep-pricing-section {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
    }
    .ep-billing-toggle {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.3rem;
        border-radius: 999px;
        background: #ffffff;
        border: 1px solid var(--slate-200);
        box-shadow: 0 6px 18px rgba(11, 59, 140, 0.06);
    }
    .ep-billing-btn {
        border: none;
        background: transparent;
        color: var(--slate-600);
        font-size: 0.85rem;
        font-weight: 600;
        padding: 0.45rem 1.05rem;
        border-radius: 999px;
        cursor: pointer;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .ep-billing-btn.is-active {
        background: var(--brand-primary-blue);
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(11, 59, 140, 0.22);
    }
    .ep-save-pill {
        font-size: 0.68rem;
        font-weight: 700;
        padding: 0.14rem 0.45rem;
        border-radius: 999px;
        background: rgba(255, 106, 0, 0.14);
        color: var(--brand-primary-orange);
    }
    .ep-billing-btn.is-active .ep-save-pill {
        background: var(--brand-primary-orange);
        color: #ffffff;
    }
    .ep-plan-card {
        position: relative;
        background: #ffffff;
        border: 1px solid var(--slate-200);
        border-radius: 20px;
        padding: 2rem 1.65rem 1.65rem;
        height: 100%;
        display: flex;
        flex-direction: column;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.04);
        transition: transform 0.25s ease, box-shadow 0.25s ease;
    }
    .ep-plan-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 16px 36px rgba(11, 59, 140, 0.09);
    }
    .ep-plan-card.is-popular {
        background: linear-gradient(165deg, #07265c 0%, var(--brand-primary-blue) 100%);
        border: 1.5px solid rgba(255, 106, 0, 0.78);
        color: #ffffff;
        box-shadow: 0 22px 46px rgba(11, 59, 140, 0.24), 0 0 0 1px rgba(255, 106, 0, 0.15);
    }
    .ep-popular-badge {
        position: absolute;
        top: -13px;
        left: 24px;
        background: linear-gradient(90deg, var(--brand-primary-orange) 0%, var(--brand-orange) 100%);
        color: #ffffff;
        font-size: 0.68rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        padding: 0.3rem 0.85rem;
        border-radius: 999px;
        box-shadow: 0 6px 16px rgba(255, 106, 0, 0.35);
    }
    .ep-plan-name {
        font-size: 1.12rem;
        font-weight: 700;
        color: var(--brand-primary-blue);
        margin-bottom: 0.25rem;
    }
    .ep-plan-card.is-popular .ep-plan-name {
        color: #ffffff;
    }
    .ep-plan-desc {
        font-size: 0.82rem;
        color: var(--slate-600);
        min-height: 2.3em;
        margin-bottom: 1.15rem;
    }
    .ep-plan-card.is-popular .ep-plan-desc {
        color: rgba(232, 241, 255, 0.78);
    }
    .ep-plan-price {
        font-size: 2.35rem;
        font-weight: 800;
        line-height: 1.05;
        color: var(--brand-primary-blue);
        letter-spacing: -0.03em;
    }
    .ep-plan-card.is-popular .ep-plan-price {
        color: #ffffff;
    }
    .ep-plan-cycle {
        font-size: 0.86rem;
        font-weight: 500;
        color: var(--slate-600);
        margin-left: 0.15rem;
    }
    .ep-plan-card.is-popular .ep-plan-cycle {
        color: rgba(232, 241, 255, 0.75);
    }
    .ep-plan-alt {
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--brand-primary-orange);
        margin-top: 0.3rem;
        margin-bottom: 1.35rem;
    }
    .ep-plan-card.is-popular .ep-plan-alt {
        color: #ffb074;
    }
    .ep-plan-features {
        list-style: none;
        padding: 0;
        margin: 0 0 1.65rem 0;
        display: grid;
        gap: 0.58rem;
        font-size: 0.83rem;
        text-align: left;
    }
    .ep-plan-features li {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        color: var(--brand-text);
        line-height: 1.38;
    }
    .ep-plan-card.is-popular .ep-plan-features li {
        color: rgba(255, 255, 255, 0.92);
    }
    .ep-plan-features li .ep-fi-check {
        color: var(--brand-primary-orange);
        font-size: 0.95rem;
        line-height: 1.25;
        flex-shrink: 0;
    }
    .ep-plan-card.is-popular .ep-plan-features li .ep-fi-check {
        color: var(--brand-orange);
    }
    .ep-plan-features li.is-disabled {
        color: #94a3b8;
        text-decoration: line-through;
    }
    .ep-plan-card.is-popular .ep-plan-features li.is-disabled {
        color: rgba(232, 241, 255, 0.38);
    }
    .ep-plan-features li.is-disabled .ep-fi-x {
        color: #94a3b8;
        font-size: 0.95rem;
        line-height: 1.25;
        flex-shrink: 0;
        text-decoration: none;
    }
    .ep-plan-card.is-popular .ep-plan-features li.is-disabled .ep-fi-x {
        color: rgba(232, 241, 255, 0.38);
    }
    .ep-plan-cta {
        margin-top: auto;
        width: 100%;
        border-radius: 999px;
        padding: 0.65rem 1.2rem;
        font-size: 0.88rem;
        font-weight: 700;
        text-align: center;
        text-decoration: none;
        transition: all 0.2s ease;
        border: 1.5px solid var(--slate-200);
        background: #ffffff;
        color: var(--brand-primary-blue);
    }
    .ep-plan-cta:hover {
        background: var(--brand-primary-blue);
        border-color: var(--brand-primary-blue);
        color: #ffffff;
    }
    .ep-plan-card.is-popular .ep-plan-cta {
        background: #ffffff;
        border-color: #ffffff;
        color: var(--brand-primary-blue);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.16);
    }
    .ep-plan-card.is-popular .ep-plan-cta:hover {
        background: var(--brand-primary-orange);
        border-color: var(--brand-primary-orange);
        color: #ffffff;
    }
</style>
@php
    $planDisplay = \App\Services\SiteSettingsService::getPlanDisplaySettings();
    $showMonthly = ($planDisplay['plan_show_monthly'] ?? '1') === '1';
    $showYearly = ($planDisplay['plan_show_yearly'] ?? '1') === '1';
    $showLifetime = ($planDisplay['plan_show_lifetime'] ?? '1') === '1';
    $yearlySavePercent = max(0, min(90, (int) ($planDisplay['plan_yearly_save_percent'] ?? 0)));
    $defaultCycle = $showMonthly ? 'monthly' : ($showYearly ? 'yearly' : 'lifetime');
    $hasAnyPopularFlag = $plans->contains(fn ($p) => !empty($p->is_popular));
    $planColClass = match (true) {
        $plans->count() >= 4 => 'col-md-6 col-lg-3',
        $plans->count() === 3 => 'col-md-6 col-lg-4',
        $plans->count() === 2 => 'col-md-6',
        default => 'col-md-6 col-lg-4',
    };
@endphp
<section id="pricing" class="ep-section-band ep-pricing-section bg-white border-top border-bottom">
    <div class="container">
        <div class="mb-5 text-center ep-reveal">
            <span class="d-inline-block rounded-pill px-3 py-1 mb-2 small fw-bold" style="background: var(--brand-light-blue); color: var(--brand-primary-blue); letter-spacing: 0.06em; font-size: 0.72rem;">FOR MERCHANTS</span>
            <h2 class="fw-bold mb-2" style="color: var(--brand-primary-blue);">
                Simple, Flat Pricing — <span class="ep-wave-word">0% Commission<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span>
            </h2>
            <p class="text-muted mb-4 pb-1">You keep 100% of your printing earnings. Upgrade or cancel anytime.</p>

            @if(($showMonthly ? 1 : 0) + ($showYearly ? 1 : 0) + ($showLifetime ? 1 : 0) > 1)
                <div class="ep-billing-toggle mt-1" role="tablist" aria-label="Billing cycle">
                    @if($showMonthly)
                        <button type="button" class="ep-billing-btn {{ $defaultCycle === 'monthly' ? 'is-active' : '' }}" data-billing-cycle="monthly">Monthly</button>
                    @endif
                    @if($showYearly)
                        <button type="button" class="ep-billing-btn {{ $defaultCycle === 'yearly' ? 'is-active' : '' }}" data-billing-cycle="yearly">
                            Yearly
                            @if($yearlySavePercent > 0)
                                <span class="ep-save-pill">Save {{ $yearlySavePercent }}%</span>
                            @endif
                        </button>
                    @endif
                    @if($showLifetime)
                        <button type="button" class="ep-billing-btn {{ $defaultCycle === 'lifetime' ? 'is-active' : '' }}" data-billing-cycle="lifetime">Lifetime</button>
                    @endif
                </div>
            @endif
        </div>

        <div class="row g-4 justify-content-center align-items-stretch mt-4 pt-2">
            @foreach($plans as $plan)
                @php
                    $isPopular = $hasAnyPopularFlag
                        ? (bool) $plan->is_popular
                        : in_array(strtolower((string) $plan->slug), ['professional', 'growth'], true);
                    $monthlyPrice = (float) ($plan->price_monthly ?? 0);
                    $annualPrice = (float) ($plan->price_annual ?? 0);
                    $lifetimePrice = (float) ($plan->price_lifetime ?? 0);
                    $resolvedAnnual = $annualPrice > 0 ? $annualPrice : $monthlyPrice;
                    $resolvedLifetime = $lifetimePrice > 0 ? $lifetimePrice : ($annualPrice > 0 ? $annualPrice * 3 : $monthlyPrice * 24);
                    $initialPrice = match ($defaultCycle) {
                        'yearly' => $resolvedAnnual,
                        'lifetime' => $resolvedLifetime,
                        default => $monthlyPrice,
                    };
                    $initialCycleText = match ($defaultCycle) {
                        'yearly' => '/year',
                        'lifetime' => '/lifetime',
                        default => '/month',
                    };
                    $monthlyAlt = $showYearly && $annualPrice > 0
                        ? 'or ₹' . number_format($annualPrice, 0) . '/year'
                        : ($showLifetime && $lifetimePrice > 0 ? 'or ₹' . number_format($lifetimePrice, 0) . ' lifetime' : 'Flat monthly plan');
                    $yearlyAlt = $showMonthly
                        ? 'or ₹' . number_format($monthlyPrice, 0) . '/month'
                        : 'Billed annually';
                    $lifetimeAlt = 'One-time payment';
                    $initialAlt = match ($defaultCycle) {
                        'yearly' => $yearlyAlt,
                        'lifetime' => $lifetimeAlt,
                        default => $monthlyAlt,
                    };
                    $entitlements = $plan->effectiveEntitlements();
                    $maxStaff = (int) ($entitlements['max_staff'] ?? 0);
                    $maxBranches = (int) ($entitlements['max_branches'] ?? 1);
                    $advReports = (bool) ($entitlements['allow_advanced_reports'] ?? false);
                    $custHistory = (bool) ($entitlements['allow_customer_history'] ?? false);
                    $prioSupport = (bool) ($entitlements['priority_support'] ?? false);
                    $orderQuotaLabel = (int) ($plan->max_monthly_orders ?? 0) > 0
                        ? number_format((int) $plan->max_monthly_orders) . ' orders / month'
                        : 'Unlimited orders';
                @endphp
                <div class="{{ $planColClass }} ep-reveal">
                    <div class="ep-plan-card {{ $isPopular ? 'is-popular' : '' }}">
                        @if($isPopular)
                            <span class="ep-popular-badge">MOST POPULAR</span>
                        @endif

                        <div class="ep-plan-name">{{ $plan->name }}</div>
                        <p class="ep-plan-desc">{{ $plan->description }}</p>

                        <div class="d-flex align-items-baseline flex-wrap">
                            <span class="ep-plan-price"
                                  data-monthly="₹{{ number_format($monthlyPrice, 0) }}"
                                  data-yearly="₹{{ number_format($resolvedAnnual, 0) }}"
                                  data-lifetime="₹{{ number_format($resolvedLifetime, 0) }}">₹{{ number_format($initialPrice, 0) }}</span>
                            <span class="ep-plan-cycle"
                                  data-monthly="/month"
                                  data-yearly="/year"
                                  data-lifetime="/lifetime">{{ $initialCycleText }}</span>
                        </div>
                        <div class="ep-plan-alt"
                             data-monthly="{{ $monthlyAlt }}"
                             data-yearly="{{ $yearlyAlt }}"
                             data-lifetime="{{ $lifetimeAlt }}">
                            {{ $initialAlt }}
                        </div>

                        @php
                            $rawEnt = is_array($plan->entitlements) ? $plan->entitlements : [];
                            $hasCustomExcluded = array_key_exists('excluded_features', $rawEnt);
                            $customExcludedList = $hasCustomExcluded && is_array($rawEnt['excluded_features'])
                                ? $rawEnt['excluded_features']
                                : [];
                        @endphp
                        <ul class="ep-plan-features">
                            <li><i class="bi bi-check2 ep-fi-check"></i><span>{{ $plan->max_printers }} Printer(s) &amp; {{ $plan->max_devices }} Print Agent(s)</span></li>
                            <li><i class="bi bi-check2 ep-fi-check"></i><span>{{ $orderQuotaLabel }}</span></li>
                            @foreach($plan->features ?? [] as $feat)
                                <li><i class="bi bi-check2 ep-fi-check"></i><span>{{ $feat }}</span></li>
                            @endforeach
                            @if($hasCustomExcluded)
                                @foreach($customExcludedList as $exFeat)
                                    <li class="is-disabled">
                                        <i class="bi bi-x ep-fi-x"></i>
                                        <span>{{ $exFeat }}</span>
                                    </li>
                                @endforeach
                            @else
                                <li class="{{ $maxStaff > 0 ? '' : 'is-disabled' }}">
                                    <i class="bi {{ $maxStaff > 0 ? 'bi-check2 ep-fi-check' : 'bi-x ep-fi-x' }}"></i>
                                    <span>{{ $maxStaff > 0 ? "Up to {$maxStaff} Staff Accounts" : 'Staff Accounts' }}</span>
                                </li>
                                <li class="{{ $maxBranches > 1 ? '' : 'is-disabled' }}">
                                    <i class="bi {{ $maxBranches > 1 ? 'bi-check2 ep-fi-check' : 'bi-x ep-fi-x' }}"></i>
                                    <span>{{ $maxBranches > 1 ? "Up to {$maxBranches} Branches" : 'Multi-Branch Support' }}</span>
                                </li>
                                <li class="{{ $advReports ? '' : 'is-disabled' }}">
                                    <i class="bi {{ $advReports ? 'bi-check2 ep-fi-check' : 'bi-x ep-fi-x' }}"></i>
                                    <span>Advanced CSV &amp; Revenue Reports</span>
                                </li>
                                <li class="{{ $custHistory ? '' : 'is-disabled' }}">
                                    <i class="bi {{ $custHistory ? 'bi-check2 ep-fi-check' : 'bi-x ep-fi-x' }}"></i>
                                    <span>Customer Order History</span>
                                </li>
                                <li class="{{ $prioSupport ? '' : 'is-disabled' }}">
                                    <i class="bi {{ $prioSupport ? 'bi-check2 ep-fi-check' : 'bi-x ep-fi-x' }}"></i>
                                    <span>Priority WhatsApp &amp; Remote Support</span>
                                </li>
                            @endif
                        </ul>

                        <a href="{{ route('plans.select', ['slug' => $plan->slug, 'cycle' => $defaultCycle]) }}"
                           class="ep-plan-cta"
                           data-base-url="{{ route('plans.select', ['slug' => $plan->slug]) }}">
                            Choose {{ $plan->name }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-center text-muted small mt-4 mb-0">
            Upgrade or switch anytime. Pricing is for shop owners only — customers pay only for their prints.
        </p>
    </div>
</section>
@if(($showMonthly ? 1 : 0) + ($showYearly ? 1 : 0) + ($showLifetime ? 1 : 0) > 1)
<script>
    (function () {
        const pricing = document.getElementById('pricing');
        if (!pricing) return;
        const buttons = pricing.querySelectorAll('.ep-billing-btn[data-billing-cycle]');
        const priceNodes = pricing.querySelectorAll('[data-monthly][data-yearly]');
        const ctaNodes = pricing.querySelectorAll('.ep-plan-cta[data-base-url]');
        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const cycle = btn.getAttribute('data-billing-cycle');
                buttons.forEach((b) => b.classList.toggle('is-active', b === btn));
                priceNodes.forEach((node) => {
                    const next = node.getAttribute('data-' + cycle);
                    if (next !== null) node.textContent = next;
                });
                ctaNodes.forEach((cta) => {
                    const base = cta.getAttribute('data-base-url');
                    if (base) cta.setAttribute('href', base + '?cycle=' + encodeURIComponent(cycle));
                });
            });
        });
    })();
</script>
@endif

<section id="reviews" class="ep-section-band border-top bg-white">
    <div class="container mb-5">
        <div class="text-center ep-reveal">
            <span class="d-inline-block rounded-pill px-3 py-1 mb-2 small fw-bold" style="background: var(--brand-light-blue); color: var(--brand-primary-blue); letter-spacing: 0.06em; font-size: 0.72rem;">VERIFIED SHOP OWNERS</span>
            <h2 class="fw-bold mb-1" style="color: var(--brand-primary-blue);">
                Trusted by <span class="ep-wave-word">Cyber Cafes &amp; Print Shops<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span>
            </h2>
            <p class="text-muted mb-1 small">Real feedback submitted directly from {{ $brandName ?? "EazyPrynt" }} shop dashboards.</p>
            @if(($reviews ?? collect())->isNotEmpty())
                <div class="small fw-semibold text-dark mt-2">
                    <span class="text-warning">&#9733;</span>
                    {{ number_format((float) $reviews->avg('rating'), 1) }} / 5.0
                    <span class="text-muted">({{ $reviews->count() }} review{{ $reviews->count() > 1 ? 's' : '' }})</span>
                </div>
            @endif
        </div>
    </div>

    @if(($reviews ?? collect())->isEmpty())
        <div class="container">
            <div class="stone-card p-4 text-center">
                <p class="mb-2 fw-semibold">No shop reviews published yet.</p>
                <p class="small text-muted mb-0">Registered shop owners can submit a review anytime from <strong>Shop Dashboard &rarr; Share Review</strong>.</p>
            </div>
        </div>
    @elseif($reviews->count() === 1)
        @php $rev = $reviews->first(); @endphp
        <div class="container">
            <div class="pk-review-card mx-auto">
                <div class="text-warning mb-2">{{ str_repeat('★', $rev->rating) }}<span class="text-muted">{{ str_repeat('☆', 5 - $rev->rating) }}</span></div>
                @if($rev->title)<div class="fw-bold mb-1">{{ $rev->title }}</div>@endif
                <p class="small text-muted mb-3">"{{ $rev->comment }}"</p>
                <div class="small fw-bold">{{ $rev->reviewer_name }}</div>
                <div class="text-muted" style="font-size: 0.75rem;">{{ $rev->shop_name_snapshot }} @if($rev->city_snapshot)&bull; {{ $rev->city_snapshot }}@endif</div>
            </div>
        </div>
    @else
        <div class="pk-reviews-marquee">
            <div class="pk-reviews-track">
                @foreach([$reviews, $reviews] as $group)
                    @foreach($group as $rev)
                        <div class="pk-review-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-warning">{{ str_repeat('★', $rev->rating) }}<span class="text-muted">{{ str_repeat('☆', 5 - $rev->rating) }}</span></span>
                                <span class="badge bg-light text-dark border" style="font-size: 0.68rem;">Verified Shop</span>
                            </div>
                            @if($rev->title)<div class="fw-bold small mb-1">{{ $rev->title }}</div>@endif
                            <p class="small text-muted mb-3">"{{ $rev->comment }}"</p>
                            <div class="small fw-bold">{{ $rev->reviewer_name }}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">{{ $rev->shop_name_snapshot }} @if($rev->city_snapshot)&bull; {{ $rev->city_snapshot }}@endif</div>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    @endif
</section>

<section id="faq" class="ep-section-band" style="background: linear-gradient(180deg, var(--brand-bg) 0%, #ffffff 100%);">
    <div class="container-xxl px-3 px-lg-5 ep-reveal" style="max-width: 1120px;">
        <div class="text-center mb-5">
            <span class="d-inline-block rounded-pill px-3 py-1 mb-2 small fw-bold" style="background: var(--brand-light-blue); color: var(--brand-primary-blue); letter-spacing: 0.06em; font-size: 0.72rem;">GOT QUESTIONS?</span>
            <h2 class="fw-bold mb-2" style="color: var(--brand-primary-blue);">
                Frequently Asked <span class="ep-wave-word">Questions<svg class="ep-wave-svg" viewBox="0 0 180 14" preserveAspectRatio="none" aria-hidden="true"><path d="M2 10 Q 30 2, 60 8 T 120 8 T 178 6"/></svg></span>
            </h2>
            <p class="text-muted mb-0 mx-auto" style="max-width: 560px;">Everything shop owners ask before switching from WhatsApp &amp; USB drives.</p>
        </div>
        <div class="accordion ep-faq-list" id="faqAcc">
            <div class="accordion-item ep-faq-card">
                <h3 class="accordion-header h2 mb-0">
                    <button class="accordion-button ep-faq-btn" type="button" data-bs-toggle="collapse" data-bs-target="#f1">
                        <span class="ep-faq-num">01</span>
                        <span>Do customers need to install any mobile app?</span>
                    </button>
                </h3>
                <div id="f1" class="accordion-collapse collapse show" data-bs-parent="#faqAcc">
                    <div class="accordion-body ep-faq-body">
                        <div class="ep-faq-answer-box">
                            <strong>No app required.</strong> Customers scan your shop QR code and everything opens directly in Chrome or Safari on their phone.
                        </div>
                    </div>
                </div>
            </div>
            <div class="accordion-item ep-faq-card">
                <h3 class="accordion-header h2 mb-0">
                    <button class="accordion-button collapsed ep-faq-btn" type="button" data-bs-toggle="collapse" data-bs-target="#f2">
                        <span class="ep-faq-num">02</span>
                        <span>Does it work with my existing USB laser or inkjet printer?</span>
                    </button>
                </h3>
                <div id="f2" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                    <div class="accordion-body ep-faq-body">
                        <div class="ep-faq-answer-box">
                            <strong>Yes, 100% compatible.</strong> {{ $brandName ?? "EazyPrynt" }} Agent uses the native Windows Print Spooler (<code>pywin32</code>), so any printer installed on your Windows 10/11 PC works automatically.
                        </div>
                    </div>
                </div>
            </div>
            <div class="accordion-item ep-faq-card">
                <h3 class="accordion-header h2 mb-0">
                    <button class="accordion-button collapsed ep-faq-btn" type="button" data-bs-toggle="collapse" data-bs-target="#f3">
                        <span class="ep-faq-num">03</span>
                        <span>What happens to sensitive customer documents like PAN or Aadhaar?</span>
                    </button>
                </h3>
                <div id="f3" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                    <div class="accordion-body ep-faq-body">
                        <div class="ep-faq-answer-box">
                            <strong>Private &amp; auto-deleted.</strong> Documents are stored in private non-public storage, downloaded only by your authorized Print Agent via short-lived signed URLs, and automatically deleted after your retention period.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
</main>

@include('partials.public-footer')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        const nav = document.getElementById('pkNavbar');
        const annBar = document.getElementById('epAnnouncementBar');
        const menu = document.getElementById('mainNav');
        if (!nav) return;

        const syncNav = () => {
            const y = Math.max(0, window.scrollY || 0);
            if (annBar) {
                const barHeight = annBar.offsetHeight || 0;
                document.documentElement.style.setProperty('--ep-ann-h', barHeight + 'px');
                nav.style.top = Math.max(0, barHeight - y) + 'px';
            } else {
                document.documentElement.style.removeProperty('--ep-ann-h');
                nav.style.top = '';
            }
            const scrollThreshold = annBar ? (annBar.offsetHeight || 24) : 24;
            nav.classList.toggle('is-scrolled', y > scrollThreshold);
        };

        syncNav();
        window.addEventListener('scroll', syncNav, { passive: true });
        window.addEventListener('resize', syncNav, { passive: true });
        window.addEventListener('pageshow', syncNav);
        if (menu) {
            menu.addEventListener('show.bs.collapse', () => nav.classList.remove('is-mobile-hidden'));
        }

        const reveals = document.querySelectorAll('.ep-reveal');
        if ('IntersectionObserver' in window && reveals.length) {
            const io = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12 });
            reveals.forEach((el) => io.observe(el));
        } else {
            reveals.forEach((el) => el.classList.add('is-visible'));
        }
    })();
</script>
<script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>
<script defer src="{{ asset('js/printing-journey-animation.js') }}?v={{ @filemtime(public_path('js/printing-journey-animation.js')) ?: '1' }}"></script>
@if(config('festive.christmas_enabled'))
    @includeIf('partials.festive-christmas')
@endif

<style>
    .ep-apk-fab {
        position: fixed;
        right: 20px;
        bottom: 20px;
        z-index: 1055;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 10px 16px 10px 11px;
        border-radius: 999px;
        text-decoration: none;
        color: #fff !important;
        background: linear-gradient(135deg, #072863 0%, #0B3B8C 52%, #1976FF 100%);
        border: 1.5px solid rgba(255, 255, 255, 0.28);
        box-shadow: 0 14px 32px rgba(11, 59, 140, 0.36);
        animation: epFabFloat 3.2s ease-in-out infinite;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .ep-apk-fab::before {
        content: '';
        position: absolute;
        inset: -4px;
        border-radius: 999px;
        border: 2px solid rgba(255, 106, 0, 0.55);
        animation: epFabPulse 2.2s ease-out infinite;
        pointer-events: none;
    }
    .ep-apk-fab:hover {
        transform: translateY(-3px) scale(1.03);
        box-shadow: 0 18px 38px rgba(25, 118, 255, 0.44);
    }
    .ep-apk-fab-icon {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: linear-gradient(135deg, #FF6A00, #FF8A3D);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        color: #fff;
        flex-shrink: 0;
        box-shadow: 0 6px 14px rgba(255, 106, 0, 0.42);
    }
    .ep-apk-fab-text {
        display: flex;
        flex-direction: column;
        line-height: 1.1;
    }
    .ep-apk-fab-title {
        font-size: 0.82rem;
        font-weight: 800;
        white-space: nowrap;
    }
    .ep-apk-fab-sub {
        font-size: 0.65rem;
        font-weight: 700;
        color: #ffd4b3;
        letter-spacing: 0.04em;
        white-space: nowrap;
    }
    @keyframes epFabFloat {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-5px); }
    }
    @keyframes epFabPulse {
        0% { transform: scale(0.96); opacity: 0.9; }
        75% { transform: scale(1.16); opacity: 0; }
        100% { transform: scale(1.16); opacity: 0; }
    }
    @media (max-width: 575.98px) {
        .ep-apk-fab {
            right: 14px;
            bottom: max(14px, env(safe-area-inset-bottom) + 10px);
            padding: 8px 13px 8px 9px;
            gap: 8px;
        }
        .ep-apk-fab-icon {
            width: 34px;
            height: 34px;
            font-size: 1.05rem;
        }
        .ep-apk-fab-title { font-size: 0.76rem; }
        .ep-apk-fab-sub { font-size: 0.6rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ep-apk-fab, .ep-apk-fab::before {
            animation: none !important;
        }
    }
</style>
<a href="{{ route('shop-app.page') }}" class="ep-apk-fab" aria-label="Download EazyPrynt Shop Android App APK">
    <span class="ep-apk-fab-icon"><i class="bi bi-android2"></i></span>
    <span class="ep-apk-fab-text">
        <span class="ep-apk-fab-title">Shop App</span>
        <span class="ep-apk-fab-sub">DOWNLOAD APK</span>
    </span>
</a>
<script>
(function () {
    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href*="/download/print-agent"], a[href*="/download/shop-app/apk"]');
        if (!link) return;
        if (link.dataset.pkDownloading === '1') {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        link.dataset.pkDownloading = '1';
        link.dataset.pkOrigHtml = link.innerHTML;
        link.setAttribute('aria-disabled', 'true');
        link.style.pointerEvents = 'none';
        link.style.opacity = '0.78';
        link.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span><span>Downloading...</span>';
        setTimeout(function () {
            delete link.dataset.pkDownloading;
            link.removeAttribute('aria-disabled');
            link.style.pointerEvents = '';
            link.style.opacity = '';
            if (link.dataset.pkOrigHtml) link.innerHTML = link.dataset.pkOrigHtml;
        }, 3500);
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('a[data-pk-downloading="1"]').forEach(function (link) {
            delete link.dataset.pkDownloading;
            link.removeAttribute('aria-disabled');
            link.style.pointerEvents = '';
            link.style.opacity = '';
            if (link.dataset.pkOrigHtml) link.innerHTML = link.dataset.pkOrigHtml;
        });
    });
})();
</script>
</body>
</html>
