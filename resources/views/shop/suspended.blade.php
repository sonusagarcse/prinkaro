<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $shop->name }} – Account Suspended | {{ $brandName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --ep-navy: #0B3B8C;
            --ep-blue: #1976FF;
            --ep-orange: #FF6A00;
            --ep-danger: #DC2626;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            margin: 0;
            min-height: 100vh;
            background:
                radial-gradient(circle at 12% 14%, rgba(25, 118, 255, 0.16), transparent 36%),
                radial-gradient(circle at 88% 82%, rgba(255, 106, 0, 0.14), transparent 38%),
                linear-gradient(160deg, #F8FAFF 0%, #EEF4FF 55%, #FFF7ED 100%);
            color: #0f172a;
            display: flex;
            flex-direction: column;
        }
        .ep-topbar {
            background: linear-gradient(125deg, #072863 0%, var(--ep-navy) 55%, #1659c7 100%);
            color: #fff;
            padding: 14px 20px;
            box-shadow: 0 8px 24px rgba(11, 59, 140, 0.18);
        }
        .ep-topbar-inner {
            max-width: 960px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .ep-shop-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 999px;
            padding: 6px 14px;
            font-weight: 700;
            font-size: 0.9rem;
            color: #fff;
            max-width: 100%;
        }
        .ep-stage {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px 16px;
        }
        .ep-popup-card {
            width: 100%;
            max-width: 540px;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 26px;
            box-shadow:
                0 28px 65px -20px rgba(11, 59, 140, 0.24),
                0 0 0 1px rgba(220, 38, 38, 0.08);
            overflow: hidden;
            animation: epPopIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        @keyframes epPopIn {
            0% { opacity: 0; transform: translateY(18px) scale(0.96); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        .ep-card-accent {
            height: 6px;
            background: linear-gradient(90deg, var(--ep-danger) 0%, var(--ep-orange) 52%, var(--ep-navy) 100%);
        }
        .ep-card-body {
            padding: 28px 26px 26px;
            text-align: center;
        }
        .ep-icon-ring {
            width: 74px;
            height: 74px;
            margin: 0 auto 14px;
            border-radius: 22px;
            background: linear-gradient(145deg, #FEF2F2, #FEE2E2);
            border: 1px solid #FECACA;
            color: var(--ep-danger);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            box-shadow: 0 10px 24px rgba(220, 38, 38, 0.16);
            position: relative;
        }
        .ep-icon-ring::after {
            content: '';
            position: absolute;
            inset: -6px;
            border-radius: 26px;
            border: 2px solid rgba(220, 38, 38, 0.22);
            animation: epPulse 2.2s ease-out infinite;
        }
        @keyframes epPulse {
            0% { opacity: 0.7; transform: scale(0.96); }
            100% { opacity: 0; transform: scale(1.16); }
        }
        .ep-code-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #FEF2F2;
            color: #B91C1C;
            border: 1px solid #FECACA;
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .ep-contact-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-top: 18px;
            text-align: left;
        }
        @media (max-width: 520px) {
            .ep-contact-grid { grid-template-columns: 1fr; }
            .ep-card-body { padding: 22px 18px 20px; }
        }
        .ep-contact-tile {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 11px 12px;
            border-radius: 14px;
            background: #F8FAFF;
            border: 1px solid #DBEAFE;
            text-decoration: none;
            color: #0f172a;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
            min-width: 0;
        }
        a.ep-contact-tile:hover {
            transform: translateY(-2px);
            border-color: var(--ep-blue);
            box-shadow: 0 8px 18px rgba(25, 118, 255, 0.12);
        }
        .ep-contact-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 1rem;
        }
        .ep-contact-val {
            font-size: 0.82rem;
            font-weight: 700;
            color: #0f172a;
            word-break: break-word;
            line-height: 1.25;
        }
        .ep-contact-lbl {
            font-size: 0.68rem;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .ep-whatsapp-btn {
            background: linear-gradient(135deg, #16A34A, #15803D);
            border: none;
            color: #fff;
            font-weight: 700;
            border-radius: 999px;
            padding: 11px 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            box-shadow: 0 10px 22px rgba(22, 163, 74, 0.25);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .ep-whatsapp-btn:hover {
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 14px 26px rgba(22, 163, 74, 0.32);
        }
    </style>
</head>
<body>
    <!-- Top Header displaying Shop Name & Brand -->
    <header class="ep-topbar">
        <div class="ep-topbar-inner">
            <div class="ep-shop-pill">
                <i class="bi bi-shop text-warning"></i>
                <span class="text-truncate">{{ $shop->name }}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                @if(!empty($brandLogoUrl))
                    <img src="{{ $brandLogoUrl }}" alt="{{ $brandName }}" style="height: 28px; width: auto; object-fit: contain; filter: brightness(0) invert(1);">
                @else
                    <span class="fw-bold" style="font-size: 0.95rem; letter-spacing: 0.01em;">{{ $brandName }}</span>
                @endif
            </div>
        </div>
    </header>

    <!-- Popup Suspension Card -->
    <main class="ep-stage">
        <div class="ep-popup-card" role="alertdialog" aria-labelledby="suspendedTitle" aria-describedby="suspendedDesc">
            <div class="ep-card-accent"></div>
            <div class="ep-card-body">
                <div class="ep-icon-ring">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <div>
                    <span class="ep-code-badge"><i class="bi bi-exclamation-octagon-fill"></i> Error 403 &bull; Access Paused</span>
                </div>
                <h1 id="suspendedTitle" class="h4 fw-bold mb-2" style="color: var(--ep-navy);">
                    {{ $shop->name }} is Suspended
                </h1>
                <p id="suspendedDesc" class="text-muted small mb-0" style="max-width: 420px; margin: 0 auto;">
                    This shop is currently suspended. Please contact <strong>{{ $brandName }}</strong> support to review and reactivate your account.
                </p>

                <!-- Dynamic Support Contact Details -->
                <div class="ep-contact-grid">
                    @if(!empty($contactPhone))
                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $contactPhone) }}" class="ep-contact-tile">
                            <span class="ep-contact-icon" style="background:#EFF6FF;color:#1976FF;"><i class="bi bi-telephone-fill"></i></span>
                            <div style="min-width:0;">
                                <div class="ep-contact-lbl">Call Support</div>
                                <div class="ep-contact-val">{{ $contactPhone }}</div>
                            </div>
                        </a>
                    @endif

                    @if(!empty($contactEmail))
                        <a href="mailto:{{ $contactEmail }}?subject={{ rawurlencode("Support: {$shop->name} Suspended") }}" class="ep-contact-tile">
                            <span class="ep-contact-icon" style="background:#FFF7ED;color:#FF6A00;"><i class="bi bi-envelope-fill"></i></span>
                            <div style="min-width:0;">
                                <div class="ep-contact-lbl">Email Support</div>
                                <div class="ep-contact-val">{{ $contactEmail }}</div>
                            </div>
                        </a>
                    @endif

                    @if(!empty($contactHours))
                        <div class="ep-contact-tile" style="grid-column: 1 / -1;">
                            <span class="ep-contact-icon" style="background:#F0FDF4;color:#16A34A;"><i class="bi bi-clock-fill"></i></span>
                            <div style="min-width:0;">
                                <div class="ep-contact-lbl">Support Hours</div>
                                <div class="ep-contact-val">{{ $contactHours }}</div>
                            </div>
                        </div>
                    @endif
                </div>

                @if(!empty($whatsappUrl))
                    <div class="mt-3">
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="ep-whatsapp-btn w-100">
                            <i class="bi bi-whatsapp fs-5"></i> Contact {{ $brandName }} Support on WhatsApp
                        </a>
                    </div>
                @endif

                <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 mt-4 pt-3 border-top">
                    @if(!empty($otherActiveShops) && $otherActiveShops->isNotEmpty())
                        @foreach($otherActiveShops as $otherShop)
                            <form method="POST" action="{{ route('shop.switch', $otherShop) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold">
                                    <i class="bi bi-arrow-left-right me-1"></i> Switch to {{ $otherShop->name }}
                                </button>
                            </form>
                        @endforeach
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-light border btn-sm rounded-pill px-3 text-muted fw-semibold">
                            <i class="bi bi-box-arrow-right me-1"></i> Logout
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
