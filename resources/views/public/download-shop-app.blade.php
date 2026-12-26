@extends('layouts.public')

@section('title', 'Download ' . ($brandName ?? 'EazyPrynt') . ' Shop Android App (APK)')

@section('content')
@php
    $apkPath = public_path('downloads/EazyPrynt_Shop_v1.0.0.apk');
    $apkExists = file_exists($apkPath);
    $apkSizeMb = $apkExists ? round(filesize($apkPath) / (1024 * 1024), 1) : 11.3;
    $apkSha256 = $apkExists ? strtoupper(hash_file('sha256', $apkPath)) : '';
@endphp

<style>
    .ep-apk-page {
        position: relative;
        overflow: hidden;
        background:
            radial-gradient(circle at 88% 12%, rgba(255, 106, 0, 0.14), transparent 36%),
            radial-gradient(circle at 12% 78%, rgba(25, 118, 255, 0.16), transparent 42%),
            linear-gradient(165deg, #F8FAFF 0%, #E8F1FF 52%, #fff7ed 100%);
        min-height: calc(100vh - 120px);
    }
    .ep-apk-hero {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #062152 0%, #0B3B8C 48%, #1976FF 100%);
    }
    .ep-apk-orb {
        position: absolute;
        border-radius: 50%;
        pointer-events: none;
        animation: epApkOrbFloat 7s ease-in-out infinite alternate;
    }
    .ep-apk-orb-1 {
        width: 260px;
        height: 260px;
        top: -90px;
        right: -60px;
        background: radial-gradient(circle, rgba(255, 138, 61, 0.36), transparent 70%);
    }
    .ep-apk-orb-2 {
        width: 240px;
        height: 240px;
        bottom: -90px;
        left: -60px;
        background: radial-gradient(circle, rgba(52, 211, 153, 0.25), transparent 70%);
        animation-delay: -3s;
    }
    .ep-apk-cta {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #FF6A00 0%, #FF8A3D 100%);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, 0.28);
        box-shadow: 0 14px 32px -6px rgba(255, 106, 0, 0.55);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .ep-apk-cta:hover {
        color: #fff;
        transform: translateY(-2px);
        box-shadow: 0 18px 38px -6px rgba(255, 106, 0, 0.65);
    }
    .ep-apk-cta::after {
        content: '';
        position: absolute;
        top: -20%;
        bottom: -20%;
        left: -65%;
        width: 45%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.42), transparent);
        transform: skewX(-22deg);
        animation: epApkShine 2.9s ease-in-out infinite;
        pointer-events: none;
    }
    .ep-phone-stage {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 24px 44px;
        max-width: 100%;
    }
    .ep-phone-ring {
        position: absolute;
        inset: 4px;
        border-radius: 50%;
        border: 1.5px dashed rgba(255, 255, 255, 0.25);
        animation: epApkSpin 18s linear infinite;
        z-index: 1;
    }
    .ep-phone-frame {
        position: relative;
        z-index: 2;
        width: 214px;
        max-width: 100%;
        border-radius: 28px;
        padding: 10px;
        background: linear-gradient(160deg, #0f172a, #1e293b);
        border: 2px solid rgba(255, 255, 255, 0.26);
        box-shadow: 0 26px 50px rgba(3, 18, 46, 0.5);
        animation: epPhoneFloat 3.6s ease-in-out infinite;
    }
    .ep-phone-notch {
        width: 64px;
        height: 8px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.16);
        margin: 0 auto 8px;
    }
    .ep-phone-screen {
        border-radius: 20px;
        background: #f8fafc;
        color: #0f172a;
        padding: 12px;
        text-align: left;
    }
    .ep-mini-order {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-left: 3.5px solid #f59e0b;
        border-radius: 12px;
        padding: 9px;
        margin-top: 8px;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        animation: epOrderPulse 3s ease-in-out infinite;
    }
    .ep-live-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #22c55e;
        box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7);
        animation: epDotPing 1.7s infinite;
    }
    .ep-float-chip {
        position: absolute;
        z-index: 4;
        background: #fff;
        color: #0f172a;
        border-radius: 999px;
        padding: 6px 12px;
        font-size: 0.72rem;
        font-weight: 700;
        box-shadow: 0 12px 26px rgba(3, 18, 46, 0.28);
        border: 1px solid rgba(226, 232, 240, 0.9);
        white-space: nowrap;
    }
    .ep-float-chip-1 {
        top: 32px;
        left: 0;
        animation: epChipBob 3.2s ease-in-out infinite;
    }
    .ep-float-chip-2 {
        bottom: 30px;
        right: 0;
        animation: epChipBob 3.6s ease-in-out infinite reverse;
    }
    @media (max-width: 575.98px) {
        .ep-phone-stage {
            padding: 20px 18px 26px;
        }
        .ep-phone-frame {
            width: 196px;
        }
        .ep-float-chip {
            padding: 4px 10px;
            font-size: 0.66rem;
        }
        .ep-float-chip-1 {
            top: 8px;
            left: 2px;
        }
        .ep-float-chip-2 {
            bottom: 8px;
            right: 2px;
        }
    }
    .ep-feat-card {
        transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
        animation: epFadeUp 0.55s ease both;
    }
    .ep-feat-card:nth-child(2) { animation-delay: 0.08s; }
    .ep-feat-card:nth-child(3) { animation-delay: 0.16s; }
    .ep-feat-card:nth-child(4) { animation-delay: 0.24s; }
    .ep-feat-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 26px rgba(11, 59, 140, 0.11);
        border-color: rgba(25, 118, 255, 0.35) !important;
    }
    .ep-step-card {
        transition: transform 0.22s ease, box-shadow 0.22s ease;
        animation: epFadeUp 0.6s ease both;
    }
    .ep-step-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 24px rgba(11, 59, 140, 0.09);
    }
    @keyframes epApkOrbFloat {
        from { transform: translate(0, 0) scale(1); }
        to { transform: translate(-18px, 14px) scale(1.08); }
    }
    @keyframes epApkShine {
        0% { left: -65%; }
        55%, 100% { left: 135%; }
    }
    @keyframes epApkSpin {
        to { transform: rotate(360deg); }
    }
    @keyframes epPhoneFloat {
        0%, 100% { transform: translateY(0) rotate(-1deg); }
        50% { transform: translateY(-9px) rotate(1deg); }
    }
    @keyframes epChipBob {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-5px); }
    }
    @keyframes epOrderPulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.02); }
    }
    @keyframes epDotPing {
        0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7); }
        70% { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
        100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
    }
    @keyframes epFadeUp {
        from { opacity: 0; transform: translateY(16px); }
        to { opacity: 1; transform: translateY(0); }
    }
    @media (prefers-reduced-motion: reduce) {
        .ep-apk-orb, .ep-phone-ring, .ep-phone-frame, .ep-float-chip, .ep-mini-order, .ep-live-dot, .ep-feat-card, .ep-step-card, .ep-apk-cta::after {
            animation: none !important;
        }
    }
</style>

<section class="ep-apk-page py-5">
    <div class="container" style="max-width: 960px;">
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden mb-4">
            <div class="ep-apk-hero p-4 p-md-5 text-white">
                <div class="ep-apk-orb ep-apk-orb-1"></div>
                <div class="ep-apk-orb ep-apk-orb-2"></div>

                <div class="row g-4 align-items-center position-relative" style="z-index: 2;">
                    <div class="col-lg-7 text-center text-lg-start">
                        <span class="badge rounded-pill px-3 py-2 mb-3 fw-semibold d-inline-flex align-items-center gap-2" style="background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.28);">
                            <span class="ep-live-dot"></span>
                            <span><i class="bi bi-android2 text-warning me-1"></i>Official Android App &bull; v1.0.0</span>
                        </span>
                        <h1 class="fw-bold mb-2" style="font-size: clamp(1.75rem, 4vw, 2.5rem); letter-spacing: -0.02em;">
                            {{ $brandName ?? 'EazyPrynt' }} Shop App
                        </h1>
                        <p class="mb-4 opacity-90 mx-auto mx-lg-0" style="max-width: 500px;">
                            Printer ke paas khade hokar hi apne Android phone se <strong>Cash Orders review, approve &amp; print</strong> karein — instant live alerts aur super-fast workflow ke saath.
                        </p>

                        @if($apkExists)
                            <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-lg-start gap-3">
                                <a href="{{ route('shop-app.download') }}" class="btn btn-lg fw-bold rounded-pill px-4 py-3 ep-apk-cta">
                                    <i class="bi bi-download me-2"></i>Download APK ({{ $apkSizeMb }} MB)
                                </a>
                                <div class="small text-start opacity-90">
                                    <div><i class="bi bi-check-circle-fill text-warning me-1"></i>Android 7.0+ Supported</div>
                                    <div><i class="bi bi-shield-check text-warning me-1"></i>Direct Official Build</div>
                                </div>
                            </div>
                        @else
                            <div class="alert alert-warning mb-0 small">
                                APK file is currently unavailable on the server. Please check back shortly.
                            </div>
                        @endif
                    </div>

                    <div class="col-lg-5 text-center">
                        <div class="ep-phone-stage">
                            <div class="ep-phone-ring"></div>
                            <span class="ep-float-chip ep-float-chip-1">
                                <i class="bi bi-bell-fill text-warning me-1"></i>Live Alert
                            </span>
                            <span class="ep-float-chip ep-float-chip-2">
                                <i class="bi bi-printer-fill text-success me-1"></i>Auto Print
                            </span>
                            <div class="ep-phone-frame">
                                <div class="ep-phone-notch"></div>
                                <div class="ep-phone-screen">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold" style="font-size: 0.72rem; color: #0B3B8C;">Cash Orders</span>
                                        <span class="badge bg-success-subtle text-success rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.6rem;">
                                            <span class="ep-live-dot" style="width:5px;height:5px;"></span>Live
                                        </span>
                                    </div>
                                    <div class="ep-mini-order">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="badge bg-dark" style="font-size: 0.68rem;">#12</span>
                                            <span class="fw-bold text-success" style="font-size: 0.78rem;">₹20.00</span>
                                        </div>
                                        <div class="text-muted text-truncate" style="font-size: 0.62rem;">
                                            <i class="bi bi-file-earmark-pdf text-danger me-1"></i>admit_card.pdf
                                        </div>
                                        <div class="d-flex gap-1 my-1">
                                            <span class="badge bg-light text-dark border" style="font-size: 0.56rem;">2p</span>
                                            <span class="badge bg-primary-subtle text-primary" style="font-size: 0.56rem;">COLOR</span>
                                        </div>
                                        <div class="btn btn-primary btn-sm w-100 py-1 fw-bold" style="font-size: 0.64rem; border-radius: 8px; pointer-events: none;">
                                            <i class="bi bi-check2-circle me-1"></i>Approve &amp; Print
                                        </div>
                                    </div>
                                    <div class="mt-2 p-2 rounded-3 d-flex justify-content-between align-items-center" style="background: #dcfce7; font-size: 0.62rem;">
                                        <span class="fw-bold text-success"><i class="bi bi-check-circle-fill me-1"></i>#11 Printed</span>
                                        <span class="text-success fw-semibold">₹10</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p-4 p-md-5 bg-white">
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3 ep-feat-card">
                        <div class="p-3 rounded-4 bg-light border h-100 text-center">
                            <i class="bi bi-lightning-charge-fill text-warning fs-3 mb-1 d-block"></i>
                            <div class="small fw-bold">1-Tap Approve</div>
                            <div class="text-muted" style="font-size: 0.72rem;">Direct Counter Print</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 ep-feat-card">
                        <div class="p-3 rounded-4 bg-light border h-100 text-center">
                            <i class="bi bi-eye-fill text-primary fs-3 mb-1 d-block"></i>
                            <div class="small fw-bold">Live Preview</div>
                            <div class="text-muted" style="font-size: 0.72rem;">PDF &amp; Photos</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 ep-feat-card">
                        <div class="p-3 rounded-4 bg-light border h-100 text-center">
                            <i class="bi bi-bell-fill text-success fs-3 mb-1 d-block"></i>
                            <div class="small fw-bold">Auto Refresh</div>
                            <div class="text-muted" style="font-size: 0.72rem;">Real-time Queue</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 ep-feat-card">
                        <div class="p-3 rounded-4 bg-light border h-100 text-center">
                            <i class="bi bi-shield-lock-fill text-info fs-3 mb-1 d-block"></i>
                            <div class="small fw-bold">Stay Signed In</div>
                            <div class="text-muted" style="font-size: 0.72rem;">No Repeat Login</div>
                        </div>
                    </div>
                </div>

                <h5 class="fw-bold mb-3"><i class="bi bi-list-check text-primary me-2"></i>How to Install (3 Simple Steps)</h5>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="border rounded-4 p-3 h-100 ep-step-card">
                            <span class="badge bg-primary rounded-circle mb-2" style="width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;">1</span>
                            <div class="fw-bold small mb-1">Download APK</div>
                            <p class="small text-muted mb-0">Upar <strong>Download APK</strong> button par tap karein aur file download hone dein.</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded-4 p-3 h-100 ep-step-card">
                            <span class="badge bg-primary rounded-circle mb-2" style="width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;">2</span>
                            <div class="fw-bold small mb-1">Allow Unknown Apps</div>
                            <p class="small text-muted mb-0">File open karein — agar Android poochhe to <strong>Settings → Allow from this source</strong> ON karein.</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded-4 p-3 h-100 ep-step-card">
                            <span class="badge bg-success rounded-circle mb-2" style="width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;">3</span>
                            <div class="fw-bold small mb-1">Install &amp; Login</div>
                            <p class="small text-muted mb-0"><strong>Install</strong> dabakar app open karein aur apne Shop Email &amp; Password se login karein.</p>
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border rounded-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-3">
                    <div class="small">
                        <strong><i class="bi bi-info-circle text-primary me-1"></i>No-APK Alternative:</strong>
                        Chrome me <code>/shop/cash-orders/pending</code> kholkar <strong>⋮ → Add to Home screen</strong> se bhi shortcut icon ban sakta hai.
                    </div>
                    <a href="{{ route('login') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 flex-shrink-0">Open Web Login</a>
                </div>

                @if($apkSha256)
                    <div class="small text-muted text-break">
                        <strong>File:</strong> <code>EazyPrynt_Shop_v1.0.0.apk</code> &bull;
                        <strong>SHA-256:</strong> <code style="font-size: 0.72rem;">{{ $apkSha256 }}</code>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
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
@endsection
