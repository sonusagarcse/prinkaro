@php
    $isQrDisabled = ($closedMode ?? 'hours') === 'qr_disabled';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $shop->name }} – {{ $isQrDisabled ? 'Online Orders Paused' : 'Currently Closed' }} | {{ $brandName ?? 'EazyPrynt' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --brand-primary-blue: #0B3B8C;
            --brand-blue: #1976FF;
            --brand-primary-orange: #FF6A00;
            --brand-orange: #FF8A3D;
            --brand-light-blue: #E8F1FF;
            --brand-bg: #F8FAFF;
            --slate-200: #dbe6f7;
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            margin: 0;
            min-height: 100vh;
            background: linear-gradient(165deg, #F8FAFF 0%, #E8F1FF 52%, #fff7ed 100%);
            color: #0f172a;
        }
        .closed-shell {
            max-width: 460px;
            margin: 0 auto;
            padding: 0 14px 28px;
        }
        .closed-hero {
            position: relative;
            text-align: center;
            padding: 20px 16px 34px;
            margin: 0 -14px -22px;
            background: linear-gradient(135deg, rgba(11, 59, 140, 0.10) 0%, rgba(25, 118, 255, 0.12) 55%, rgba(255, 106, 0, 0.12) 100%);
            border-bottom-left-radius: 36px;
            border-bottom-right-radius: 36px;
        }
        .brand-logo-only {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 6px;
        }
        .brand-logo-only img {
            max-height: 52px;
            max-width: 190px;
            object-fit: contain;
        }
        .closed-card {
            position: relative;
            background: #ffffff;
            border-radius: 26px;
            padding: 24px 20px 22px;
            box-shadow: 0 16px 40px rgba(11, 59, 140, 0.08);
            border: 1px solid var(--slate-200);
            margin-bottom: 16px;
            text-align: center;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(90deg, var(--brand-primary-blue) 0%, var(--brand-blue) 60%, var(--brand-primary-orange) 100%);
            color: #ffffff;
            font-size: 0.84rem;
            font-weight: 700;
            padding: 7px 20px;
            border-radius: 999px;
            box-shadow: 0 8px 20px rgba(11, 59, 140, 0.22);
            margin-bottom: 10px;
        }
        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #ffedd5;
            box-shadow: 0 0 0 0 rgba(255, 106, 0, 0.7);
            animation: dotPing 1.6s infinite;
        }
        .closed-highlight-wrap {
            display: inline-block;
            padding: 4px 18px;
            border-radius: 16px;
            background: linear-gradient(90deg, rgba(255, 106, 0, 0.10), rgba(11, 59, 140, 0.08), rgba(255, 106, 0, 0.10));
            border: 1px solid rgba(255, 106, 0, 0.22);
            margin: 2px 0 16px;
            animation: badgeGlow 2.4s ease-in-out infinite;
        }
        .closed-big {
            font-size: 2.75rem;
            font-weight: 800;
            letter-spacing: 0.05em;
            line-height: 1.08;
            background: linear-gradient(90deg, var(--brand-primary-blue) 0%, var(--brand-primary-orange) 45%, var(--brand-blue) 75%, var(--brand-primary-blue) 100%);
            background-size: 220% auto;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: closedShimmer 3.2s linear infinite;
        }
        .closed-big.is-qr-paused {
            font-size: 1.45rem;
            letter-spacing: 0.01em;
            line-height: 1.25;
            padding: 4px 4px;
        }
        .shop-box {
            display: flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(90deg, var(--brand-light-blue) 0%, #fff7ed 100%);
            border: 1px solid var(--slate-200);
            border-radius: 16px;
            padding: 13px 15px;
            text-align: left;
            margin-bottom: 14px;
        }
        .shop-icon-box {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--brand-primary-blue) 0%, var(--brand-primary-orange) 100%);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
            box-shadow: 0 6px 14px rgba(11, 59, 140, 0.22);
        }
        .time-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 14px;
        }
        .time-card {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 15px;
            padding: 11px 12px;
            text-align: left;
        }
        .time-clock {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }
        .time-badge-open {
            display: inline-block;
            background: #dcfce7;
            color: #15803d;
            font-weight: 800;
            font-size: 0.78rem;
            padding: 2px 8px;
            border-radius: 6px;
            margin-top: 2px;
        }
        .time-badge-close {
            display: inline-block;
            background: #ffedd5;
            color: #c2410c;
            font-weight: 800;
            font-size: 0.78rem;
            padding: 2px 8px;
            border-radius: 6px;
            margin-top: 2px;
        }
        .back-soon-box {
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--brand-bg);
            border: 1px solid var(--slate-200);
            border-radius: 16px;
            padding: 13px 15px;
            text-align: left;
        }
        .services-card {
            background: #ffffff;
            border-radius: 24px;
            padding: 18px 14px 16px;
            box-shadow: 0 12px 30px rgba(11, 59, 140, 0.06);
            border: 1px solid var(--slate-200);
            text-align: center;
        }
        .services-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
            margin-top: 14px;
        }
        .svc-tile {
            background: var(--brand-bg);
            border: 1px solid var(--slate-200);
            border-radius: 14px;
            padding: 10px 4px 8px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
        }
        .svc-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
        }
        .svc-label {
            font-size: 0.67rem;
            font-weight: 700;
            color: #1F2937;
            line-height: 1.15;
        }

        /* Animations */
        .anim-swing-sign {
            transform-origin: 130px 42px;
            animation: swingClosedSign 3.2s ease-in-out infinite;
        }
        .anim-doc-left {
            animation: floatDoc 3.6s ease-in-out infinite;
        }
        .anim-doc-right {
            animation: floatDoc 4.1s ease-in-out infinite reverse;
        }
        .anim-shop-bob {
            animation: shopFloat 4s ease-in-out infinite;
        }
        @keyframes swingClosedSign {
            0%, 100% { transform: rotate(-4deg); }
            50% { transform: rotate(4deg); }
        }
        @keyframes floatDoc {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-7px); }
        }
        @keyframes shopFloat {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-3px); }
        }
        @keyframes closedShimmer {
            0% { background-position: 0% center; }
            100% { background-position: 220% center; }
        }
        @keyframes badgeGlow {
            0%, 100% { box-shadow: 0 4px 14px rgba(255, 106, 0, 0.14); transform: scale(1); }
            50% { box-shadow: 0 8px 24px rgba(255, 106, 0, 0.28); transform: scale(1.025); }
        }
        @keyframes dotPing {
            0% { box-shadow: 0 0 0 0 rgba(255, 237, 213, 0.85); }
            70% { box-shadow: 0 0 0 7px rgba(255, 237, 213, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 237, 213, 0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .anim-swing-sign, .anim-doc-left, .anim-doc-right, .anim-shop-bob, .closed-highlight-wrap, .closed-big, .live-dot {
                animation: none !important;
            }
        }
    </style>
</head>
<body>
<div class="closed-shell">
    <div class="closed-hero">
        <div class="brand-logo-only">
            @if(!empty($brandLogoUrl))
                <img src="{{ $brandLogoUrl }}" alt="{{ $brandName ?? 'Logo' }}">
            @else
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-white shadow-sm"
                      style="width:44px;height:44px;background:linear-gradient(135deg,#0B3B8C,#FF6A00);font-size:1.25rem;">
                    <i class="bi bi-printer-fill"></i>
                </span>
            @endif
        </div>

        <!-- Animated Storefront Closed Illustration -->
        <div style="max-width:255px;margin:0 auto;">
            <svg viewBox="0 0 260 155" width="100%" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <!-- Floating papers -->
                <g class="anim-doc-left">
                    <rect x="18" y="34" width="32" height="40" rx="6" fill="#ffffff" stroke="#dbe6f7" stroke-width="1.5" transform="rotate(-14 34 54)"/>
                    <line x1="25" y1="47" x2="43" y2="43" stroke="#93c5fd" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="26" y1="55" x2="42" y2="51" stroke="#fdba74" stroke-width="2.5" stroke-linecap="round"/>
                </g>
                <g class="anim-doc-right">
                    <rect x="208" y="42" width="32" height="40" rx="6" fill="#ffffff" stroke="#dbe6f7" stroke-width="1.5" transform="rotate(14 224 62)"/>
                    <line x1="215" y1="53" x2="233" y2="57" stroke="#93c5fd" stroke-width="2.5" stroke-linecap="round"/>
                    <line x1="214" y1="61" x2="230" y2="65" stroke="#fdba74" stroke-width="2.5" stroke-linecap="round"/>
                </g>

                <g class="anim-shop-bob">
                    <!-- Shop Building -->
                    <rect x="64" y="64" width="132" height="76" rx="10" fill="#ffffff" stroke="#dbe6f7" stroke-width="2"/>
                    <!-- Glass Doors -->
                    <rect x="78" y="76" width="48" height="64" rx="6" fill="#E8F1FF" stroke="#1976FF" stroke-width="2"/>
                    <rect x="134" y="76" width="48" height="64" rx="6" fill="#E8F1FF" stroke="#1976FF" stroke-width="2"/>

                    <!-- Brand Striped Awning (Blue & Orange) -->
                    <path d="M56 64 L70 30 H190 L204 64 Z" fill="#0B3B8C"/>
                    <path d="M84 30 H106 L100 64 H74 Z" fill="#FF6A00"/>
                    <path d="M128 30 H150 L154 64 H128 Z" fill="#FF6A00"/>
                    <path d="M170 30 H190 L204 64 H180 Z" fill="#FF6A00"/>

                    <!-- Swinging Hanging Sign -->
                    <circle cx="130" cy="42" r="5" fill="#FF6A00"/>
                    <g class="anim-swing-sign">
                        <line x1="130" y1="42" x2="96" y2="69" stroke="#FF8A3D" stroke-width="3" stroke-linecap="round"/>
                        <line x1="130" y1="42" x2="164" y2="69" stroke="#FF8A3D" stroke-width="3" stroke-linecap="round"/>
                        <rect x="82" y="66" width="96" height="34" rx="10" fill="#0B3B8C" stroke="#FF6A00" stroke-width="2.5"/>
                        <text x="130" y="89" text-anchor="middle" fill="#ffffff" font-family="Plus Jakarta Sans, sans-serif" font-weight="800" font-size="16" letter-spacing="1.5">{{ $isQrDisabled ? 'PAUSED' : 'CLOSED' }}</text>
                    </g>

                    <!-- Plants -->
                    <ellipse cx="62" cy="134" rx="11" ry="7" fill="#16a34a"/>
                    <rect x="55" y="132" width="14" height="10" rx="3" fill="#FF6A00"/>
                    <ellipse cx="198" cy="134" rx="11" ry="7" fill="#16a34a"/>
                    <rect x="191" y="132" width="14" height="10" rx="3" fill="#FF6A00"/>
                </g>
            </svg>
        </div>
    </div>

    <div class="closed-card">
        <div class="status-pill">
            <span class="live-dot"></span>
            <span>{{ $isQrDisabled ? 'Online QR Portal Paused' : 'This Shop is Currently' }}</span>
        </div>
        <div>
            <div class="closed-highlight-wrap">
                <div class="closed-big {{ $isQrDisabled ? 'is-qr-paused' : '' }}">
                    {{ $isQrDisabled ? 'Currently not accepting Online Orders' : 'CLOSED' }}
                </div>
            </div>
        </div>

        <div class="shop-box">
            <div class="shop-icon-box">
                <i class="bi bi-shop"></i>
            </div>
            <div style="min-width:0;">
                <div class="fw-bold" style="font-size:1.15rem;color:#0B3B8C;line-height:1.2;">{{ $shop->name }}</div>
                <div class="small text-muted text-truncate mt-1" style="font-size:0.78rem;">
                    <i class="bi bi-geo-alt-fill me-1" style="color:#FF6A00;"></i>
                    {{ collect([$shop->address, $shop->city, $shop->state])->filter()->implode(', ') ?: 'Local Print Counter' }}
                </div>
            </div>
        </div>

        @if(!$isQrDisabled || !empty($shopHours['schedule_enabled']))
            <div class="time-grid">
                <div class="time-card">
                    <div class="time-clock" style="background:#E8F1FF;color:#0B3B8C;border:2px solid #bfdbfe;">
                        <i class="bi bi-clock"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size:0.72rem;font-weight:600;">Opening Time</div>
                        <span class="time-badge-open">{{ $openTimeFormatted }}</span>
                    </div>
                </div>
                <div class="time-card">
                    <div class="time-clock" style="background:#fff7ed;color:#FF6A00;border:2px solid #fed7aa;">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size:0.72rem;font-weight:600;">Closing Time</div>
                        <span class="time-badge-close">{{ $closeTimeFormatted }}</span>
                    </div>
                </div>
            </div>
        @endif

        <div class="back-soon-box">
            <div style="width:40px;height:40px;border-radius:12px;background:#E8F1FF;color:#0B3B8C;display:inline-flex;align-items:center;justify-content:center;font-size:1.15rem;flex-shrink:0;">
                <i class="bi {{ $isQrDisabled ? 'bi-qr-code' : 'bi-calendar2-week' }}"></i>
            </div>
            <div>
                <div class="fw-bold d-flex align-items-center gap-2 flex-wrap" style="font-size:0.92rem;color:#0B3B8C;">
                    <span>{{ $isQrDisabled ? 'Online QR Orders Temporarily Disabled' : 'We will be back soon!' }}</span>
                    @if(!$isQrDisabled && empty($shopHours['sunday_open']) && now('Asia/Kolkata')->isSunday())
                        <span class="badge rounded-pill" style="background:#ffedd5;color:#c2410c;font-size:0.68rem;">Sunday Closed</span>
                    @endif
                </div>
                <div class="small text-muted" style="font-size:0.78rem;">
                    {{ $isQrDisabled ? 'Please visit the counter directly or contact the shopkeeper to place your print order.' : ($shopHours['closed_note'] ?? 'Please visit again during our working hours.') }}
                </div>
            </div>
        </div>
    </div>

    <div class="services-card">
        <div class="status-pill mb-0" style="font-size:0.8rem;padding:5px 18px;">Our Services</div>
        <div class="services-grid">
            <div class="svc-tile">
                <span class="svc-icon" style="background:#E8F1FF;color:#0B3B8C;"><i class="bi bi-printer-fill"></i></span>
                <span class="svc-label">Print Outs</span>
            </div>
            <div class="svc-tile">
                <span class="svc-icon" style="background:#fff7ed;color:#FF6A00;"><i class="bi bi-file-earmark-pdf-fill"></i></span>
                <span class="svc-label">PDF Services</span>
            </div>
            <div class="svc-tile">
                <span class="svc-icon" style="background:#ecfeff;color:#0284c7;"><i class="bi bi-person-badge-fill"></i></span>
                <span class="svc-label">ID Cards</span>
            </div>
            <div class="svc-tile">
                <span class="svc-icon" style="background:#f0fdf4;color:#16a34a;"><i class="bi bi-globe2"></i></span>
                <span class="svc-label">Online Services</span>
            </div>
            <div class="svc-tile">
                <span class="svc-icon" style="background:#eff6ff;color:#1976FF;"><i class="bi bi-upc-scan"></i></span>
                <span class="svc-label">Xerox &amp; Scan</span>
            </div>
        </div>
    </div>
</div>
</body>
</html>
