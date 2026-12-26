<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Shop Admin – ' . ($brandName ?? 'EazyPrynt'))</title>
    @if(!empty($brandFaviconUrl))
        <link rel="icon" href="{{ $brandFaviconUrl }}">
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --md-primary: #3f51b5;
            --md-primary-dark: #303f9f;
            --md-accent: #00bfa5;
            --md-surface: #ffffff;
            --md-bg: #f4f6fb;
            --md-sidebar: #111827;
            --md-sidebar-hover: #1f2937;
            --md-text: #1e293b;
        }
        * { box-sizing: border-box; }
        body {
            background-color: var(--md-bg);
            color: var(--md-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
        }
        .shop-shell {
            display: flex;
            min-height: 100vh;
        }
        .shop-sidebar {
            width: 260px;
            background: var(--md-sidebar);
            color: #e5e7eb;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1040;
            transition: transform 0.25s ease;
            box-shadow: 4px 0 24px rgba(15, 23, 42, 0.14);
        }
        .sidebar-brand {
            height: 64px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0 20px;
            font-size: 1.2rem;
            font-weight: 700;
            color: #fff;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            text-decoration: none;
        }
        .sidebar-brand .brand-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--md-primary), #6366f1);
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .sidebar-scroll {
            flex: 1;
            overflow-y: auto;
            padding: 14px 12px 24px;
        }
        .sidebar-section {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #9ca3af;
            padding: 12px 12px 6px;
            font-weight: 600;
        }
        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            border-radius: 10px;
            color: #d1d5db;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 3px;
            transition: all 0.18s ease;
        }
        .sidebar-link i { font-size: 1.05rem; width: 20px; text-align: center; }
        .sidebar-link:hover {
            background: var(--md-sidebar-hover);
            color: #fff;
        }
        .sidebar-link.active {
            background: linear-gradient(135deg, var(--md-primary), #5c6bc0);
            color: #fff;
            box-shadow: 0 4px 12px rgba(63, 81, 181, 0.35);
        }
        .shop-main {
            flex: 1;
            margin-left: 260px;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .shop-topbar {
            height: 64px;
            background: var(--md-surface);
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            position: sticky;
            top: 0;
            z-index: 1020;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        }
        .shop-content {
            padding: 24px;
            flex: 1;
        }
        .md-card {
            background: var(--md-surface);
            border: 0;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .md-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.10);
        }
        .md-icon-circle {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
        }
        .btn-pk-primary {
            background-color: var(--md-primary);
            border-color: var(--md-primary);
            color: #fff;
        }
        .btn-pk-primary:hover {
            background-color: var(--md-primary-dark);
            border-color: var(--md-primary-dark);
            color: #fff;
        }
        .btn-pk-accent {
            background-color: var(--md-accent);
            border-color: var(--md-accent);
            color: #fff;
        }
        .card-pk {
            background: var(--md-surface);
            border: 0;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
        }
        @media (max-width: 991.98px) {
            .shop-sidebar { transform: translateX(-100%); }
            .shop-sidebar.open { transform: translateX(0); }
            .shop-main { margin-left: 0; }
        }
    </style>
    @stack('styles')
</head>
<body>
<div class="shop-shell">
    <aside class="shop-sidebar" id="shopSidebar">
        @php $shopLogoUrl = $dashboardBrandLogoUrl ?: $brandLogoUrl; @endphp
        <a href="{{ route('shop.dashboard') }}" class="sidebar-brand {{ !empty($shopLogoUrl) ? 'justify-content-center' : '' }}">
            @if(!empty($shopLogoUrl))
                <img src="{{ $shopLogoUrl }}" alt="{{ $brandName ?? 'EazyPrynt' }}" style="height: 36px; width: auto; max-width: 185px; object-fit: contain; border-radius: 6px;">
            @else
                <span class="brand-icon"><i class="bi bi-printer-fill"></i></span>
                <span>{{ $brandName ?? "EazyPrynt" }}</span>
            @endif
        </a>
        <div class="sidebar-scroll">
            <div class="sidebar-section">Daily Work</div>
            <a href="{{ route('shop.dashboard') }}" class="sidebar-link {{ request()->routeIs('shop.dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>

            @php
                $navPendingCashCount = isset($shop)
                    ? \App\Models\Order::where('shop_id', $shop->id)
                        ->where('payment_mode', \App\Models\Order::MODE_CASH)
                        ->where('approval_status', \App\Models\Order::APPROVAL_PENDING)
                        ->whereNotIn('status', ['cancelled', 'rejected'])
                        ->count()
                    : 0;
                $navQueueAttentionCount = isset($shop)
                    ? \App\Models\PrintJob::where('shop_id', $shop->id)
                        ->where(function ($outer): void {
                            $outer->where('status', \App\Models\PrintJob::STATUS_FAILED)
                                ->orWhere(function ($sq): void {
                                    $sq->where('status', \App\Models\PrintJob::STATUS_QUEUED)
                                        ->where(fn ($wq) => $wq->where('waiting_for_printer', true)
                                            ->orWhere('awaiting_confirmation', true)
                                            ->orWhereHas('printer', fn ($pq) => $pq->whereIn('status', [\App\Models\Printer::STATUS_OFFLINE, \App\Models\Printer::STATUS_ERROR])->orWhere('is_enabled', false)));
                                });
                        })
                        ->count()
                    : 0;
            @endphp
            <a href="{{ route('shop.cash-orders.pending') }}" class="sidebar-link {{ request()->routeIs('shop.cash-orders.*', 'shop.orders.*') ? 'active' : '' }}">
                <i class="bi bi-receipt"></i>
                <span>Cash Orders</span>
                <span id="sidebarPendingCashBadge" class="badge rounded-pill bg-danger ms-auto {{ $navPendingCashCount > 0 ? '' : 'd-none' }}">{{ $navPendingCashCount }}</span>
            </a>

            <a href="{{ route('shop.queue.index') }}" class="sidebar-link {{ request()->routeIs('shop.queue.*') ? 'active' : '' }}">
                <i class="bi bi-list-check"></i>
                <span>Print Queue</span>
                @if($navQueueAttentionCount > 0)
                    <span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $navQueueAttentionCount }}</span>
                @endif
            </a>

            <a href="{{ route('shop.qr.index') }}" class="sidebar-link {{ request()->routeIs('shop.qr.*') ? 'active' : '' }}">
                <i class="bi bi-qr-code"></i><span>Shop QR Code</span>
            </a>

            <div class="sidebar-section">Setup &amp; Money</div>
            @if(isset($shop) && auth()->user()->can('manageStaff', $shop))
                <a href="{{ route('shop.printers.index') }}" class="sidebar-link {{ request()->routeIs('shop.printers.*', 'shop.print-settings.*', 'shop.routing.*', 'shop.duplex.*') ? 'active' : '' }}">
                    <i class="bi bi-printer"></i><span>Printers &amp; Agent</span>
                </a>
                <a href="{{ route('shop.pricing.index') }}" class="sidebar-link {{ request()->routeIs('shop.pricing.*') ? 'active' : '' }}">
                    <i class="bi bi-currency-rupee"></i><span>Pricing &amp; Coupons</span>
                </a>
            @endif
            <a href="{{ route('shop.payments.index') }}" class="sidebar-link {{ request()->routeIs('shop.payments.*', 'shop.settlements.*', 'shop.merchant.*') ? 'active' : '' }}">
                <i class="bi bi-credit-card"></i><span>Payments &amp; Payouts</span>
            </a>

            <div class="sidebar-section">Account &amp; Reports</div>
            <a href="{{ route('shop.customers.index') }}" class="sidebar-link {{ request()->routeIs('shop.customers.*') ? 'active' : '' }}">
                <i class="bi bi-people"></i><span>Customers</span>
            </a>
            <a href="{{ route('shop.reports.index') }}" class="sidebar-link {{ request()->routeIs('shop.reports.*', 'shop.reviews.*') ? 'active' : '' }}">
                <i class="bi bi-bar-chart-line"></i><span>Reports &amp; Reviews</span>
            </a>
            <a href="{{ route('shop.license.index') }}" class="sidebar-link {{ request()->routeIs('shop.license.*', 'shop.plans.*', 'shop.staff.*') ? 'active' : '' }}">
                <i class="bi bi-key"></i><span>Plan, License &amp; Staff</span>
            </a>
            <a href="{{ route('shop-app.page') }}" target="_blank" class="sidebar-link">
                <i class="bi bi-phone"></i><span>Download Shop App</span>
            </a>
            @if(isset($shop) && auth()->user()->can('update', $shop))
                <a href="{{ route('shop.profile.edit') }}" class="sidebar-link {{ request()->routeIs('shop.profile.*') ? 'active' : '' }}">
                    <i class="bi bi-gear"></i><span>Shop Settings</span>
                </a>
            @endif
            <a href="{{ route('shop.help-support') }}" class="sidebar-link {{ request()->routeIs('shop.help-support') ? 'active' : '' }}">
                <i class="bi bi-life-preserver"></i><span>Help &amp; Support</span>
            </a>

            <div class="mt-3 px-2">
                <a href="{{ route('agent.download') }}" class="btn btn-pk-accent btn-sm w-100 fw-semibold d-flex align-items-center justify-content-center gap-2 py-2">
                    <i class="bi bi-windows"></i><span>Download Agent (.exe)</span>
                </a>
            </div>
        </div>
    </aside>

    <div class="shop-main">
        <header class="shop-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-light btn-sm d-lg-none" type="button" onclick="document.getElementById('shopSidebar').classList.toggle('open')">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <div class="fw-bold">{{ $shop->name ?? 'Shop Admin' }}</div>
                    <div class="small text-muted d-none d-sm-block">{{ auth()->user()->role?->name }}</div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                @if(isset($shop))
                    <a href="{{ $shop->portalUrl() }}" target="_blank" class="btn btn-outline-success btn-sm d-none d-md-inline-flex align-items-center gap-1">
                        <i class="bi bi-box-arrow-up-right"></i><span>QR Portal</span>
                    </a>
                @endif
                <span class="badge bg-light text-dark border py-2 px-3 d-none sm-inline">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-box-arrow-right"></i>
                    </button>
                </form>
            </div>
        </header>

        <main class="shop-content">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-0" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0" role="alert">
                    {{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @include('shop.partials.section-tabs')

            @yield('content')
        </main>
    </div>
</div>
<div id="pkPaymentToastContainer" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@if(isset($shop))
<script>
(function () {
    const liveUrl = @json(route('shop.revenue.live'));
    const shopId = @json((int) $shop->id);
    const defaultShopName = @json($shop->name);
    const brandDisplayName = @json($brandName ?? 'EazyPrynt');
    const storageKey = 'pk_last_online_rev_id_' + shopId;
    const cashStorageKey = 'pk_last_cash_order_id_' + shopId;
    let audioCtx = null;

    const formatSpokenAmount = (amount) => {
        const num = Number(amount || 0);
        return Number.isInteger(num) ? String(num) : num.toFixed(2);
    };

    const formatDisplayAmount = (amount) => {
        const num = Number(amount || 0);
        return Number.isInteger(num) ? String(num) : num.toFixed(2);
    };

    const playChime = () => {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const now = audioCtx.currentTime;
            [523.25, 659.25, 783.99].forEach((freq, idx) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.08);
                gain.gain.setValueAtTime(0.08, now + idx * 0.08);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.08 + 0.22);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + idx * 0.08);
                osc.stop(now + idx * 0.08 + 0.24);
            });
        } catch (e) {}
    };

    const formatHindiAmount = (amount) => {
        const num = Math.max(0, Number(amount || 0));
        const whole = Math.floor(num);
        const paise = Math.round((num - whole) * 100);
        return paise > 0 ? `${whole} रुपये ${paise} पैसे` : `${whole} रुपये`;
    };

    const formatHinglishAmount = (amount) => {
        const num = Math.max(0, Number(amount || 0));
        const whole = Math.floor(num);
        const paise = Math.round((num - whole) * 100);
        return paise > 0 ? `${whole} rupaye ${paise} paise` : `${whole} rupaye`;
    };

    const pickBestVoice = (langPrefix) => {
        try {
            const voices = window.speechSynthesis.getVoices() || [];
            const exact = voices.filter(v => (v.lang || '').toLowerCase() === `${langPrefix}-in`);
            const pool = exact.length ? exact : voices.filter(v => (v.lang || '').toLowerCase().startsWith(langPrefix));
            if (!pool.length) return null;
            return pool.find(v => /google|swara|madhur|neerja|natural|online/i.test(v.name || '')) || pool[0];
        } catch (e) {
            return null;
        }
    };

    if ('speechSynthesis' in window && window.speechSynthesis.onvoiceschanged !== undefined) {
        window.speechSynthesis.onvoiceschanged = () => {
            pickBestVoice('hi');
            pickBestVoice('en');
        };
    }

    let speakTimer = null;
    window.printkaroSpeakPayment = function (amount, shopName, playTone = true, mode = 'online') {
        if (playTone) playChime();
        try {
            if (!('speechSynthesis' in window)) return;
            if (speakTimer) clearTimeout(speakTimer);
            window.speechSynthesis.cancel();

            // Delay slightly after cancel() so Chrome/Edge does not clip the first syllables
            speakTimer = setTimeout(() => {
                try {
                    const spokenBrand = /^eazyprynt$/i.test(String(brandDisplayName || '').trim())
                        ? 'Easy Print'
                        : String(brandDisplayName || 'Easy Print').trim();
                    const hiVoice = pickBestVoice('hi');
                    const enVoice = pickBestVoice('en');

                    if (hiVoice) {
                        const amtHi = formatHindiAmount(amount);
                        if (mode === 'cash') {
                            const uCash = new SpeechSynthesisUtterance(`नया कैश ऑर्डर आया है, ${amtHi}। कृपया अप्रूव करें।`);
                            uCash.voice = hiVoice;
                            uCash.lang = hiVoice.lang || 'hi-IN';
                            uCash.rate = 0.98;
                            uCash.pitch = 1.0;
                            window.speechSynthesis.speak(uCash);
                        } else {
                            if (spokenBrand) {
                                const uBrand = new SpeechSynthesisUtterance(spokenBrand);
                                if (enVoice) uBrand.voice = enVoice;
                                uBrand.lang = enVoice?.lang || 'en-IN';
                                uBrand.rate = 0.96;
                                uBrand.pitch = 1.02;
                                window.speechSynthesis.speak(uBrand);
                            }
                            const uOnline = new SpeechSynthesisUtterance(`पर ${amtHi}, ऑनलाइन पेमेंट प्राप्त हुए।`);
                            uOnline.voice = hiVoice;
                            uOnline.lang = hiVoice.lang || 'hi-IN';
                            uOnline.rate = 0.98;
                            uOnline.pitch = 1.0;
                            window.speechSynthesis.speak(uOnline);
                        }
                    } else {
                        const amtEn = formatHinglishAmount(amount);
                        const text = mode === 'cash'
                            ? `Naya cash order aaya hai, ${amtEn}. Kripya approve karein.`
                            : `${spokenBrand} par ${amtEn}, online payment prapt hue.`;
                        const uFallback = new SpeechSynthesisUtterance(text);
                        if (enVoice) uFallback.voice = enVoice;
                        uFallback.lang = enVoice?.lang || 'en-IN';
                        uFallback.rate = 0.95;
                        uFallback.pitch = 1.0;
                        window.speechSynthesis.speak(uFallback);
                    }
                } catch (e) {}
            }, playTone ? 260 : 70);
        } catch (e) {}
    };

    const showPaymentPopup = (entry, shopName, mode = 'online') => {
        const container = document.getElementById('pkPaymentToastContainer');
        if (!container) return;

        const isCash = mode === 'cash';
        const toastEl = document.createElement('div');
        toastEl.className = 'toast show border-0 shadow-lg mb-2';
        toastEl.setAttribute('role', 'alert');
        toastEl.style.minWidth = '310px';
        toastEl.style.borderLeft = isCash ? '5px solid #f59e0b' : '5px solid #16a34a';
        toastEl.style.borderRadius = '14px';
        toastEl.style.background = '#ffffff';

        const header = document.createElement('div');
        header.className = 'toast-header border-0 pb-1';
        header.style.borderTopLeftRadius = '14px';
        header.style.borderTopRightRadius = '14px';

        const icon = document.createElement('i');
        icon.className = isCash ? 'bi bi-cash-coin text-warning me-2' : 'bi bi-check-circle-fill text-success me-2';
        const title = document.createElement('strong');
        title.className = isCash ? 'me-auto text-warning-emphasis' : 'me-auto text-success';
        title.textContent = isCash ? 'New Cash Order Received' : 'Online Payment Received';
        const timeEl = document.createElement('small');
        timeEl.className = 'text-muted';
        timeEl.textContent = (isCash ? entry.created_at : entry.recognized_at) || 'Just now';
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn-close ms-2';
        closeBtn.addEventListener('click', () => toastEl.remove());

        header.append(icon, title, timeEl, closeBtn);

        const body = document.createElement('div');
        body.className = 'toast-body pt-1';

        const mainLine = document.createElement('div');
        mainLine.className = 'fw-bold fs-6 text-dark';
        mainLine.textContent = isCash
            ? `₹${formatDisplayAmount(entry.amount)} Cash Order at ${shopName || defaultShopName}`
            : `₹${formatDisplayAmount(entry.amount)} Received at ${shopName || defaultShopName}`;

        const metaLine = document.createElement('div');
        metaLine.className = 'small text-muted mt-1';
        metaLine.textContent = isCash
            ? `Print Code: ${entry.print_code || entry.order_number || ''} • ${entry.customer_name || 'Walk-in / Guest'}`
            : `${entry.order_number || ''} • ${entry.customer_name || 'Walk-in / Guest'}`;

        body.append(mainLine, metaLine);

        if (isCash && entry.review_url) {
            const actionLink = document.createElement('a');
            actionLink.href = entry.review_url;
            actionLink.className = 'btn btn-warning btn-sm mt-2 fw-semibold';
            actionLink.textContent = 'Review & Approve Cash';
            body.appendChild(actionLink);
        }

        toastEl.append(header, body);
        container.appendChild(toastEl);

        setTimeout(() => {
            toastEl.remove();
        }, 8000);
    };

    const pollLiveRevenue = async () => {
        if (document.hidden) return;
        try {
            const isTabActive = document.visibilityState === 'visible';
            const pollUrl = `${liveUrl}${liveUrl.includes('?') ? '&' : '?'}active=${isTabActive ? '1' : '0'}`;
            const res = await fetch(pollUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success) return;

            window.dispatchEvent(new CustomEvent('printkaro:revenue-updated', { detail: json }));

            const cashBadge = document.getElementById('sidebarPendingCashBadge');
            if (cashBadge && json.counts) {
                const pendingCount = Number(json.counts.pending_cash_count || 0);
                cashBadge.textContent = String(pendingCount);
                cashBadge.classList.toggle('d-none', pendingCount <= 0);
            }

            const latestOnlineId = Number(json.latest_online_id || 0);
            const stored = sessionStorage.getItem(storageKey);
            if (stored === null) {
                sessionStorage.setItem(storageKey, String(latestOnlineId));
            } else {
                const lastSeenId = Number(stored || 0);
                if (latestOnlineId > lastSeenId && Array.isArray(json.recent)) {
                    const newOnlineEntries = json.recent
                        .filter((e) => Number(e.id || 0) > lastSeenId && e.payment_mode === 'online' && e.revenue_event === 'online_print_authorized' && Number(e.amount || 0) > 0)
                        .sort((a, b) => Number(a.id) - Number(b.id));

                    newOnlineEntries.forEach((entry) => {
                        showPaymentPopup(entry, json.shop_name, 'online');
                        if (json.voice_alert_enabled) {
                            window.printkaroSpeakPayment(entry.amount, json.shop_name, true, 'online');
                        }
                    });

                    sessionStorage.setItem(storageKey, String(latestOnlineId));
                }
            }

            const latestCashId = Number(json.latest_pending_cash_id || 0);
            const storedCash = sessionStorage.getItem(cashStorageKey);
            if (storedCash === null) {
                sessionStorage.setItem(cashStorageKey, String(latestCashId));
            } else {
                const lastSeenCashId = Number(storedCash || 0);
                if (latestCashId > lastSeenCashId && Array.isArray(json.recent_pending_cash)) {
                    const newCashOrders = json.recent_pending_cash
                        .filter((o) => Number(o.id || 0) > lastSeenCashId)
                        .sort((a, b) => Number(a.id) - Number(b.id));

                    newCashOrders.forEach((cashOrder) => {
                        showPaymentPopup(cashOrder, json.shop_name, 'cash');
                        if (json.voice_alert_enabled) {
                            window.printkaroSpeakPayment(cashOrder.amount, json.shop_name, true, 'cash');
                        }
                    });

                    sessionStorage.setItem(cashStorageKey, String(latestCashId));
                }
            }
        } catch (e) {}
    };

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) pollLiveRevenue();
    });

    pollLiveRevenue();
    setInterval(pollLiveRevenue, 4000);
})();
</script>
@endif
@stack('scripts')
@include('partials.form-submit-guard')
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
