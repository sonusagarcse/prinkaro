<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $brandName ?? "EazyPrynt" }} – QR Se Print Software for Cyber Cafe, CSC &amp; Xerox Shops</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/printing-journey.css') }}" rel="stylesheet">
    <style>
        :root {
            --mint-50: #f3fbf6;
            --mint-100: #e8f6ee;
            --mint-200: #d1fae5;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-600: #475569;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;
            --slate-950: #020617;
            --emerald-500: #22c55e;
            --emerald-600: #16a34a;
            --emerald-700: #15803d;
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #ffffff;
            color: var(--slate-900);
            line-height: 1.6;
        }
        .pk-nav-shell {
            position: sticky;
            top: 0;
            z-index: 1030;
            padding: 10px 0;
            transition: transform 0.28s ease, opacity 0.24s ease, padding 0.35s cubic-bezier(0.22, 1, 0.36, 1);
            background: rgba(232, 246, 238, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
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
        .pk-nav-shell.is-scrolled {
            background: transparent;
            backdrop-filter: none;
            -webkit-backdrop-filter: none;
            padding: 12px 12px;
        }
        .pk-nav-shell.is-scrolled .pk-nav-inner {
            max-width: 1040px;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 999px;
            padding-left: 20px !important;
            padding-right: 20px !important;
            box-shadow: 0 14px 36px -12px rgba(15, 23, 42, 0.14);
        }
        @media (max-width: 991.98px) {
            .pk-nav-shell.is-mobile-hidden {
                transform: translateY(-115%);
                opacity: 0;
                pointer-events: none;
            }
            .pk-nav-shell.is-scrolled .pk-nav-inner {
                border-radius: 22px;
            }
        }
        .brand-mark {
            width: 36px; height: 36px; border-radius: 10px;
            background: var(--emerald-600); color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 6px 14px -4px rgba(22, 163, 74, 0.45);
        }
        .btn-emerald, .btn-rose {
            background: var(--emerald-600); color: #fff; border: 0;
            font-weight: 700; border-radius: 999px; padding: 10px 22px;
            transition: transform 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-emerald:hover, .btn-rose:hover {
            background: var(--emerald-700); color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 10px 22px -8px rgba(22, 163, 74, 0.55);
        }
        .btn-clean-outline, .btn-stone-outline {
            background: #fff; color: var(--slate-900);
            border: 1px solid var(--slate-200); font-weight: 600; border-radius: 999px; padding: 10px 22px;
            transition: background-color 0.2s ease, border-color 0.2s ease;
        }
        .btn-clean-outline:hover, .btn-stone-outline:hover {
            background: var(--slate-100); color: var(--slate-950); border-color: #cbd5e1;
        }
        .hero-mint {
            background:
                radial-gradient(60% 70% at 85% 20%, rgba(34, 197, 94, 0.14), transparent 70%),
                linear-gradient(180deg, var(--mint-100) 0%, #f5fbf7 75%, #ffffff 100%);
        }
        .hero-title {
            font-size: clamp(1.78rem, 6.4vw, 3.45rem);
            font-weight: 800; letter-spacing: -0.035em; line-height: 1.14; color: var(--slate-950);
        }
        section h2 {
            font-size: clamp(1.38rem, 4.4vw, 2.05rem);
            line-height: 1.22;
            letter-spacing: -0.02em;
        }
        @media (max-width: 767.98px) {
            .hero-mint { padding-top: 2rem !important; padding-bottom: 2.25rem !important; }
            .hero-mint .fs-5 { font-size: 0.98rem !important; line-height: 1.55; }
            .hero-mint .btn-lg { font-size: 0.92rem; padding: 0.65rem 1.25rem; }
            .hero-studio-card { padding: 8px; border-radius: 20px; }
            .hero-float-pill { left: 14px; right: 14px; bottom: 14px; padding: 10px 12px; }
            .check-pill { font-size: 0.76rem; padding: 5px 11px; }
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
            width: 36px; height: 36px; border-radius: 12px;
            background: var(--mint-100); color: var(--emerald-700);
            font-weight: 800; font-size: 0.9rem;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .check-pill {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 0.85rem; font-weight: 600; color: var(--slate-800);
            background: #fff; border: 1px solid rgba(15, 23, 42, 0.08);
            padding: 7px 14px; border-radius: 999px;
            box-shadow: 0 4px 12px -6px rgba(15, 23, 42, 0.08);
        }
        .pricing-featured {
            border: 2px solid var(--emerald-600);
            box-shadow: 0 20px 42px -14px rgba(22, 163, 74, 0.18);
        }
        .accordion-button:not(.collapsed) {
            background-color: var(--mint-50);
            color: var(--slate-950);
            box-shadow: none;
        }
    </style>
</head>
<body>
@if(!empty($site['announcement_banner']))
    <div class="text-center py-2 px-3 small fw-semibold text-white" style="background: var(--slate-900);">
        {{ $site['announcement_banner'] }}
    </div>
@endif

<header id="pkNavbar" class="pk-nav-shell">
    <nav class="navbar navbar-expand-lg py-1">
        <div class="container pk-nav-inner py-1">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="{{ route('home') }}">
                <span class="brand-mark"><i class="bi bi-qr-code-scan"></i></span>
                <span>{{ $site['site_brand_name'] }}</span>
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

<section class="hero-mint py-5">
    <div class="container py-lg-4">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-white border mb-3 small fw-semibold shadow-sm">
                    <span class="rounded-circle bg-success d-inline-block" style="width:8px;height:8px;"></span>
                    <span>{{ $site['hero_badge'] }}</span>
                </div>
                <h1 class="hero-title mb-3">
                    {{ $site['hero_title_line1'] }}<br>
                    <span style="color: var(--emerald-600);">{{ $site['hero_title_highlight'] }}</span> {{ $site['hero_title_line2'] }}
                </h1>
                <p class="fs-5 mb-4" style="color: var(--slate-600); max-width: 580px;">
                    {{ $site['hero_subtitle'] }}
                </p>
                <div class="d-flex flex-wrap gap-3 mb-4">
                    <a href="{{ route('register') }}" class="btn btn-emerald btn-lg px-4">
                        {{ $site['hero_cta_primary'] }} <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="#how-it-works" class="btn btn-clean-outline btn-lg px-4">
                        {{ $site['hero_cta_secondary'] }}
                    </a>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_1'] }}</span>
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_2'] }}</span>
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_3'] }}</span>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="hero-studio-card">
                    <img src="{{ asset('images/hero-printkaro.jpg') }}" alt="{{ $brandName ?? "EazyPrynt" }} QR Automated Print Counter" class="hero-studio-img">
                    <div class="hero-float-pill">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                            <div>
                                <div class="text-uppercase fw-bold" style="font-size: 0.68rem; color: var(--emerald-700); letter-spacing: .06em;">Counter Standee Preview &bull; {{ $site['demo_shop_name'] }}</div>
                                <div class="fw-bold text-dark small">{{ $site['demo_file_name'] }} <span class="text-muted fw-normal">&bull; A4 &bull; B&amp;W &bull; 2 Pages</span></div>
                            </div>
                            <div class="text-end">
                                <span class="badge rounded-pill" style="background: var(--mint-100); color: var(--emerald-700);">PAID ₹{{ $site['demo_amount'] }}</span>
                                <div class="text-success fw-bold" style="font-size: 0.72rem;">Auto-routed in 0.4s &rarr; Printing</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<x-printing-journey-3d />

<section id="how-it-works" class="py-5 border-top border-bottom bg-white">
    <div class="container py-2">
        <div class="mb-4">
            <h2 class="fw-extrabold mb-1" style="font-weight: 800;">How {{ $brandName ?? "EazyPrynt" }} Automates Your Counter</h2>
            <p class="text-muted mb-0">4 steps from customer's phone to physical paper — without touching your PC.</p>
        </div>
        <div class="row g-3">
            <div class="col-md-6 col-lg-3">
                <div class="stone-card p-4 h-100">
                    <div class="step-num mb-3">1</div>
                    <h6 class="fw-bold">Scan Shop QR</h6>
                    <p class="small text-muted mb-0">Customer scans your laminated QR standee using phone camera or Google Lens. Opens in mobile browser.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stone-card p-4 h-100">
                    <div class="step-num mb-3">2</div>
                    <h6 class="fw-bold">Upload &amp; Configure</h6>
                    <p class="small text-muted mb-0">Uploads PDF or photo privately. Picks A4/A3, B&amp;W/Color, Single/Double side, and page range.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stone-card p-4 h-100">
                    <div class="step-num mb-3">3</div>
                    <h6 class="fw-bold">Instant UPI Payment</h6>
                    <p class="small text-muted mb-0">Server calculates exact price and verifies Razorpay UPI/Card payment before queuing the job.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stone-card p-4 h-100">
                    <div class="step-num mb-3">4</div>
                    <h6 class="fw-bold">Auto-Print &amp; Load Balance</h6>
                    <p class="small text-muted mb-0">Smart Router picks the fastest compatible printer and Windows Print Agent submits it automatically.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="dark-showcase p-4 p-lg-5 position-relative overflow-hidden" style="background: radial-gradient(75% 90% at 100% 0%, rgba(22, 163, 74, 0.18), transparent 60%), linear-gradient(135deg, #0f172a 0%, #0b1320 100%); border: 1px solid rgba(255,255,255,0.08);">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-7">
                    <span class="badge rounded-pill px-3 py-2 mb-3 fw-semibold" style="background: rgba(34, 197, 94, 0.14); color: #86efac; border: 1px solid rgba(34, 197, 94, 0.28); letter-spacing: 0.06em;">
                        <i class="bi bi-windows me-1"></i> WINDOWS PRINT AGENT
                    </span>
                    <h2 class="fw-bold mb-2" style="letter-spacing: -0.025em;">Auto-Print Across Multiple Printers</h2>
                    <p class="text-white-50 mb-4" style="max-width: 480px;">
                        Automatically picks the fastest idle printer, balances queues, and prints paid jobs in seconds.
                    </p>

                    <div class="d-flex flex-wrap gap-3 small text-white-50 mb-4">
                        <span><i class="bi bi-check-circle-fill text-success me-1"></i> Smart Load Balancing</span>
                        <span><i class="bi bi-check-circle-fill text-success me-1"></i> Auto Paper Failover</span>
                        <span><i class="bi bi-check-circle-fill text-success me-1"></i> Encrypted Outbound Sync</span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <a href="{{ route('agent.download') }}" class="btn btn-lg d-inline-flex align-items-center gap-2 px-4 py-3 fw-bold rounded-pill text-white" style="background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%); border: 1px solid rgba(255, 255, 255, 0.28); box-shadow: 0 14px 34px -6px rgba(34, 197, 94, 0.6);">
                            <i class="bi bi-windows fs-5"></i>
                            <span>Download Windows Print Agent (.exe)</span>
                            <i class="bi bi-download ms-1"></i>
                        </a>
                        <span class="small text-white-50">Windows 10 / 11 &bull; Plug &amp; Play</span>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="p-3 p-sm-4 rounded-4" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="small fw-semibold text-white-50">Smart Queue Router</span>
                            <span class="badge rounded-pill" style="background: rgba(34, 197, 94, 0.18); color: #4ade80;">
                                <i class="bi bi-circle-fill me-1" style="font-size: 0.45rem;"></i> Live
                            </span>
                        </div>

                        <div class="d-grid gap-2 small">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06);">
                                <span class="text-white-50"><i class="bi bi-printer me-2"></i>Canon Color <span class="opacity-75">(10 queued)</span></span>
                                <span class="text-warning fw-semibold">Busy</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(34, 197, 94, 0.14); border: 1px solid rgba(34, 197, 94, 0.4);">
                                <span class="text-white fw-semibold"><i class="bi bi-printer-fill text-success me-2"></i>Epson Color <span class="text-white-50 fw-normal">(2 queued)</span></span>
                                <span class="badge rounded-pill bg-success">Selected &check;</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06);">
                                <span class="text-white-50"><i class="bi bi-printer me-2"></i>HP LaserJet <span class="opacity-75">(B&amp;W)</span></span>
                                <span class="text-secondary">Standby</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="compare" class="py-5 bg-white border-top border-bottom">
    <div class="container">
        <h2 class="fw-bold mb-4">Traditional Counter vs {{ $brandName ?? "EazyPrynt" }} Automated Kiosk</h2>
        <div class="table-responsive stone-card">
            <table class="table mb-0 align-middle">
                <thead style="background: var(--mint-50);">
                    <tr>
                        <th class="p-3">Daily Counter Problem</th>
                        <th class="p-3 text-muted">Traditional (WhatsApp / Pendrive)</th>
                        <th class="p-3" style="color: var(--emerald-700);">{{ $brandName ?? "EazyPrynt" }} Automated</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <tr>
                        <td class="p-3 fw-semibold">Receiving Customer Files</td>
                        <td class="p-3 text-muted">Save number, WhatsApp chat, or risky USB pendrive</td>
                        <td class="p-3 fw-semibold text-success">1-second QR scan &amp; direct browser upload</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Privacy (Aadhaar / PAN)</td>
                        <td class="p-3 text-muted">Files stay forever in Downloads &amp; WhatsApp history</td>
                        <td class="p-3 fw-semibold text-success">Private storage + automatic retention deletion</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Payment &amp; Billing</td>
                        <td class="p-3 text-muted">Manual page counting &amp; change arguments</td>
                        <td class="p-3 fw-semibold text-success">Exact page-based UPI payment before printing</td>
                    </tr>
                    <tr>
                        <td class="p-3 fw-semibold">Multiple Printers</td>
                        <td class="p-3 text-muted">Manually pick printer every time</td>
                        <td class="p-3 fw-semibold text-success">Smart Load Balancing, Priority &amp; Auto-Fallback</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section id="solutions" class="py-5">
    <div class="container">
        <h2 class="fw-bold mb-4">Built for Every Indian Print Counter</h2>
        <div class="row g-3">
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-pc-display fs-3 mb-2 d-block" style="color: var(--emerald-600);"></i>
                    <h6 class="fw-bold">Cyber Cafes</h6>
                    <p class="small text-muted mb-0">Stop crowding at your main PC during exam form &amp; admit card rush.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-building-check fs-3 mb-2 d-block" style="color: var(--emerald-600);"></i>
                    <h6 class="fw-bold">CSC &amp; Digital Seva</h6>
                    <p class="small text-muted mb-0">Keep working on e-Mitra / Jan Seva portals while walk-in prints run automatically.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-files fs-3 mb-2 d-block" style="color: var(--emerald-600);"></i>
                    <h6 class="fw-bold">College Xerox Shops</h6>
                    <p class="small text-muted mb-0">Handle 50-page notes, double-sided discounts, and multi-printer queues effortlessly.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-shop fs-3 mb-2 d-block" style="color: var(--emerald-600);"></i>
                    <h6 class="fw-bold">Multi-Branch Stores</h6>
                    <p class="small text-muted mb-0">Manage staff roles, printers, pricing, and revenue reports from one cloud dashboard.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="pricing" class="py-5 bg-white border-top border-bottom">
    <div class="container">
        <div class="mb-4">
            <h2 class="fw-bold mb-1">Simple, Flat Pricing — 0% Commission</h2>
            <p class="text-muted mb-0">You keep 100% of your printing earnings. Upgrade or cancel anytime.</p>
        </div>
        <div class="row g-4">
            @foreach($plans as $plan)
                <div class="col-md-4">
                    <div class="stone-card p-4 h-100 d-flex flex-column {{ $plan->slug === 'professional' ? 'pricing-featured' : '' }}">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="fw-bold mb-0">{{ $plan->name }}</h5>
                            @if($plan->slug === 'professional')
                                <span class="badge rounded-pill" style="background: var(--emerald-600);">MOST POPULAR</span>
                            @endif
                        </div>
                        <p class="small text-muted">{{ $plan->description }}</p>
                        <div class="fs-2 fw-extrabold mb-3" style="font-weight: 800;">
                            ₹{{ number_format((float) $plan->price_monthly, 0) }}<span class="fs-6 fw-normal text-muted">/month</span>
                        </div>
                        <ul class="list-unstyled small d-grid gap-2 mb-4">
                            <li><i class="bi bi-check2 text-success me-1"></i> {{ $plan->max_devices }} Windows Print Agent(s)</li>
                            <li><i class="bi bi-check2 text-success me-1"></i> Up to {{ $plan->max_printers }} Printer(s)</li>
                            @foreach($plan->features ?? [] as $feat)
                                <li><i class="bi bi-check2 text-success me-1"></i> {{ $feat }}</li>
                            @endforeach
                        </ul>
                        <a href="{{ route('register') }}" class="btn {{ $plan->slug === 'professional' ? 'btn-rose' : 'btn-stone-outline' }} mt-auto w-100">
                            Get Started
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section id="reviews" class="py-5 border-top bg-white">
    <div class="container mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2">
            <div>
                <span class="pj3d-eyebrow mb-2">Verified Shop Owners</span>
                <h2 class="fw-bold mb-1">Trusted by Cyber Cafes &amp; Print Shops</h2>
                <p class="text-muted mb-0 small">Real feedback submitted directly from {{ $brandName ?? "EazyPrynt" }} shop dashboards.</p>
            </div>
            @if(($reviews ?? collect())->isNotEmpty())
                <div class="small fw-semibold text-dark">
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

<section id="faq" class="py-5">
    <div class="container" style="max-width: 820px;">
        <h2 class="fw-bold mb-4">Frequently Asked Questions</h2>
        <div class="accordion stone-card overflow-hidden" id="faqAcc">
            <div class="accordion-item border-0 border-bottom">
                <h2 class="accordion-header">
                    <button class="accordion-button fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#f1">
                        Do customers need to install any mobile app?
                    </button>
                </h2>
                <div id="f1" class="accordion-collapse collapse show" data-bs-parent="#faqAcc">
                    <div class="accordion-body small text-muted">
                        No. Customers scan your shop QR code and everything opens directly in Chrome or Safari on their phone.
                    </div>
                </div>
            </div>
            <div class="accordion-item border-0 border-bottom">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#f2">
                        Does it work with my existing USB laser or inkjet printer?
                    </button>
                </h2>
                <div id="f2" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                    <div class="accordion-body small text-muted">
                        Yes. {{ $brandName ?? "EazyPrynt" }} Agent uses the native Windows Print Spooler (`pywin32`), so any printer installed on your Windows 10/11 PC works automatically.
                    </div>
                </div>
            </div>
            <div class="accordion-item border-0">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#f3">
                        What happens to sensitive customer documents like PAN or Aadhaar?
                    </button>
                </h2>
                <div id="f3" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
                    <div class="accordion-body small text-muted">
                        Documents are stored in private non-public storage, downloaded only by your authorized Print Agent via short-lived signed URLs, and automatically deleted after your retention period.
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<footer class="py-4 border-top bg-white">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center small text-muted">
        <div>&copy; {{ date('Y') }} <strong>{{ $site['site_brand_name'] }}</strong> &middot; {{ $site['footer_tagline'] }} &middot; {{ $site['contact_phone'] }}</div>
        <div class="d-flex gap-3 mt-2 mt-md-0">
            <a href="{{ route('about') }}" class="text-decoration-none text-muted">About</a>
            <a href="{{ route('contact') }}" class="text-decoration-none text-muted">Contact</a>
            <a href="{{ route('login') }}" class="text-decoration-none text-muted">Shop Login</a>
            <a href="{{ route('register') }}" class="text-decoration-none text-muted">Register Shop</a>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        const nav = document.getElementById('pkNavbar');
        const menu = document.getElementById('mainNav');
        if (!nav) return;

        let lastY = window.scrollY || 0;
        const syncNav = () => {
            const y = Math.max(0, window.scrollY || 0);
            nav.classList.toggle('is-scrolled', y > 24);

            const isMobile = window.innerWidth < 992;
            const menuOpen = menu && menu.classList.contains('show');
            const delta = y - lastY;

            if (!isMobile || menuOpen || y <= 72) {
                nav.classList.remove('is-mobile-hidden');
                lastY = y;
            } else if (delta >= 4) {
                nav.classList.add('is-mobile-hidden');
                lastY = y;
            } else if (delta <= -4) {
                nav.classList.remove('is-mobile-hidden');
                lastY = y;
            }
        };

        syncNav();
        window.addEventListener('scroll', syncNav, { passive: true });
        window.addEventListener('resize', syncNav, { passive: true });
        window.addEventListener('pageshow', syncNav);
        if (menu) {
            menu.addEventListener('show.bs.collapse', () => nav.classList.remove('is-mobile-hidden'));
        }
    })();
</script>
<script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>
<script defer src="{{ asset('js/printing-journey-animation.js') }}"></script>
</body>
</html>
