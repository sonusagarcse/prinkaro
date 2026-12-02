<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PrintKaro – QR Se Print Software for Cyber Cafe, CSC &amp; Xerox Shops</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --stone-50: #fafaf9;
            --stone-100: #f5f5f4;
            --stone-200: #e7e5e4;
            --stone-600: #57534e;
            --stone-800: #292524;
            --stone-900: #1c1917;
            --stone-950: #0c0a09;
            --rose-600: #e11d48;
            --rose-700: #be123c;
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--stone-50);
            color: var(--stone-900);
            line-height: 1.6;
        }
        .nav-stone {
            background: rgba(250, 250, 249, 0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--stone-200);
        }
        .brand-mark {
            width: 36px; height: 36px; border-radius: 10px;
            background: var(--stone-900); color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .btn-rose {
            background: var(--rose-600); color: #fff; border: 0;
            font-weight: 700; border-radius: 10px; padding: 10px 20px;
        }
        .btn-rose:hover { background: var(--rose-700); color: #fff; }
        .btn-stone-outline {
            background: #fff; color: var(--stone-900);
            border: 1px solid var(--stone-200); font-weight: 600; border-radius: 10px; padding: 10px 20px;
        }
        .btn-stone-outline:hover { background: var(--stone-100); color: var(--stone-950); }
        .hero-title {
            font-size: clamp(2.1rem, 4vw, 3.25rem);
            font-weight: 800; letter-spacing: -0.03em; line-height: 1.14; color: var(--stone-950);
        }
        .stone-card {
            background: #fff;
            border: 1px solid var(--stone-200);
            border-radius: 18px;
        }
        .dark-showcase {
            background: #141211;
            color: #fff;
            border: 1px solid var(--stone-800);
            border-radius: 24px;
        }
        .standee-frame {
            background: #fff;
            border: 2px solid var(--stone-900);
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 20px 40px -15px rgba(12, 10, 9, 0.14);
        }
        .step-num {
            width: 32px; height: 32px; border-radius: 8px;
            background: var(--stone-900); color: #fff;
            font-weight: 800; font-size: 0.85rem;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .check-pill {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 0.85rem; font-weight: 600; color: var(--stone-800);
            background: #fff; border: 1px solid var(--stone-200);
            padding: 6px 12px; border-radius: 999px;
        }
        .pricing-featured {
            border: 2px solid var(--rose-600);
            box-shadow: 0 18px 36px -12px rgba(225, 29, 72, 0.16);
        }
        .accordion-button:not(.collapsed) {
            background-color: var(--stone-100);
            color: var(--stone-950);
            box-shadow: none;
        }
    </style>
</head>
<body>
@if(!empty($site['announcement_banner']))
    <div class="text-center py-2 px-3 small fw-semibold text-white" style="background: var(--rose-600);">
        {{ $site['announcement_banner'] }}
    </div>
@endif

<nav class="navbar navbar-expand-lg nav-stone sticky-top py-2">
    <div class="container">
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
                    <a href="{{ auth()->user()->dashboardRoute() }}" class="btn btn-rose btn-sm px-3">Open Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-stone-outline btn-sm px-3">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-rose btn-sm px-3">Start Free Trial</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

<section class="py-5">
    <div class="container py-lg-3">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-white border mb-3 small fw-semibold">
                    <span class="rounded-circle bg-success d-inline-block" style="width:8px;height:8px;"></span>
                    <span>{{ $site['hero_badge'] }}</span>
                </div>
                <h1 class="hero-title mb-3">
                    {{ $site['hero_title_line1'] }}<br>
                    <span style="color: var(--rose-600);">{{ $site['hero_title_highlight'] }}</span> {{ $site['hero_title_line2'] }}
                </h1>
                <p class="fs-5 mb-4" style="color: var(--stone-600); max-width: 600px;">
                    {{ $site['hero_subtitle'] }}
                </p>
                <div class="d-flex flex-wrap gap-3 mb-4">
                    <a href="{{ route('register') }}" class="btn btn-rose btn-lg px-4">
                        {{ $site['hero_cta_primary'] }} <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="#how-it-works" class="btn btn-stone-outline btn-lg px-4">
                        {{ $site['hero_cta_secondary'] }}
                    </a>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_1'] }}</span>
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_2'] }}</span>
                    <span class="check-pill"><i class="bi bi-check-circle-fill text-success"></i> {{ $site['hero_pill_3'] }}</span>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="standee-frame">
                    <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom">
                        <div>
                            <div class="small text-uppercase fw-bold" style="color: var(--rose-600); letter-spacing: .06em;">Counter Standee Preview</div>
                            <div class="fw-bold">{{ $site['demo_shop_name'] }}</div>
                        </div>
                        <span class="badge bg-dark">LIVE AGENT</span>
                    </div>
                    <div class="row g-3 align-items-center">
                        <div class="col-5 text-center p-3 rounded-3" style="background: var(--stone-100);">
                            <i class="bi bi-qr-code" style="font-size: 4.5rem; color: var(--stone-950);"></i>
                            <div class="fw-bold small mt-1">SCAN TO PRINT</div>
                            <div class="text-muted" style="font-size: 0.7rem;">UPI &bull; PDF &bull; Photo</div>
                        </div>
                        <div class="col-7">
                            <div class="p-2 px-3 rounded-3 mb-2 border" style="background: var(--stone-50);">
                                <div class="d-flex justify-content-between small fw-bold">
                                    <span>{{ $site['demo_file_name'] }}</span>
                                    <span class="text-success">PAID ₹{{ $site['demo_amount'] }}</span>
                                </div>
                                <div class="text-muted" style="font-size: 0.75rem;">A4 &bull; B&amp;W &bull; 2 Pages &bull; UPI</div>
                            </div>
                            <div class="p-2 px-3 rounded-3 border bg-white">
                                <div class="small fw-semibold"><i class="bi bi-printer-fill text-primary me-1"></i> Canon / HP Spooler</div>
                                <div class="text-success fw-bold" style="font-size: 0.75rem;">Auto-routed in 0.4s &rarr; Printing</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="how-it-works" class="py-5 border-top border-bottom bg-white">
    <div class="container py-2">
        <div class="mb-4">
            <h2 class="fw-extrabold mb-1" style="font-weight: 800;">How PrintKaro Automates Your Counter</h2>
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
        <div class="dark-showcase p-4 p-lg-5">
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <span class="badge mb-2" style="background: rgba(225, 29, 72, 0.2); color: #fda4af;">SMART ROUTING + WINDOWS AGENT</span>
                    <h2 class="fw-bold mb-3">Dukaan Ka Print Ab Apne Aap — Even With Multiple Printers</h2>
                    <p class="text-white-50 mb-4">
                        Have 2 or 3 printers? PrintKaro's Smart Printer Routing automatically sends Color jobs to Color printers, balances load across busy queues, and fails over if one printer runs out of paper.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <span class="badge bg-dark border border-secondary px-3 py-2">Outbound HTTPS (No Port Forwarding)</span>
                        <span class="badge bg-dark border border-secondary px-3 py-2">48h Offline License Grace</span>
                        <span class="badge bg-dark border border-secondary px-3 py-2">Auto-Delete Sensitive Docs</span>
                    </div>
                    <a href="{{ route('agent.download') }}" class="btn btn-rose btn-sm px-4 py-2">
                        <i class="bi bi-windows me-1"></i> Download Windows Print Agent (.exe)
                    </a>
                </div>
                <div class="col-lg-5">
                    <div class="p-4 rounded-4" style="background: #1c1917; border: 1px solid #292524;">
                        <div class="small text-white-50 mb-2">Live Load Balancing Decision</div>
                        <div class="d-flex justify-content-between py-2 border-bottom border-secondary small">
                            <span>Canon Color (10 queued)</span><span class="text-warning">Busy</span>
                        </div>
                        <div class="d-flex justify-content-between py-2 border-bottom border-secondary small">
                            <span>Epson Color (2 queued)</span><span class="text-success fw-bold">Selected &check;</span>
                        </div>
                        <div class="d-flex justify-content-between pt-2 small">
                            <span>HP LaserJet (B&amp;W Only)</span><span class="text-secondary">Skipped</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="compare" class="py-5 bg-white border-top border-bottom">
    <div class="container">
        <h2 class="fw-bold mb-4">Traditional Counter vs PrintKaro Automated Kiosk</h2>
        <div class="table-responsive stone-card">
            <table class="table mb-0 align-middle">
                <thead style="background: var(--stone-100);">
                    <tr>
                        <th class="p-3">Daily Counter Problem</th>
                        <th class="p-3 text-muted">Traditional (WhatsApp / Pendrive)</th>
                        <th class="p-3" style="color: var(--rose-600);">PrintKaro Automated</th>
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
                    <i class="bi bi-pc-display fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h6 class="fw-bold">Cyber Cafes</h6>
                    <p class="small text-muted mb-0">Stop crowding at your main PC during exam form &amp; admit card rush.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-building-check fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h6 class="fw-bold">CSC &amp; Digital Seva</h6>
                    <p class="small text-muted mb-0">Keep working on e-Mitra / Jan Seva portals while walk-in prints run automatically.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-files fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h6 class="fw-bold">College Xerox Shops</h6>
                    <p class="small text-muted mb-0">Handle 50-page notes, double-sided discounts, and multi-printer queues effortlessly.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-shop fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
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
                                <span class="badge" style="background: var(--rose-600);">MOST POPULAR</span>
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
                        Yes. PrintKaro Agent uses the native Windows Print Spooler (`pywin32`), so any printer installed on your Windows 10/11 PC works automatically.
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
</body>
</html>
