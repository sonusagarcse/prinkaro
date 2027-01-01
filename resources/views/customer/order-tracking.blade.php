@extends('layouts.app')

@section('title', 'Order Tracking – ' . $order->order_number)
@section('robots', 'noindex, nofollow')

@section('content')
@php
    $isCash = ($order->payment_mode ?? 'online') === 'cash';
    $isRejected = $order->approval_status === 'rejected' || $order->status === 'rejected';
    $jobs = $order->printJobs;
    $job = $jobs->first();
    $allJobsPrinted = !$isRejected && $jobs->isNotEmpty() && $jobs->every(fn ($j) => in_array($j->status, ['SUBMITTED_TO_SPOOLER', 'COMPLETED'], true));
    $isTerminalOrderState = $allJobsPrinted || $isRejected || $order->status === 'cancelled';
    $anyWaitingPrinter = $jobs->contains(fn ($j) => $j->status === 'QUEUED' && ($j->waiting_for_printer || $j->awaiting_confirmation));
    $anyAwaitingPaper = $jobs->contains(fn ($j) => $j->status === 'QUEUED' && $j->awaiting_confirmation && (($j->configuration['print_category'] ?? 'pdf') === 'passport_photo') && empty($j->configuration['passport_paper_confirmed']));

    $statusText = 'Order Submitted';
    if ($isCash) {
        if ($order->approval_status === 'rejected' || $order->status === 'rejected') {
            $statusText = 'Rejected';
        } elseif ($order->status === 'cancelled') {
            $statusText = 'Cancelled';
        } elseif ($order->approval_status === 'pending') {
            $statusText = 'Awaiting Shopkeeper Approval (Cash Payment Pending)';
        } elseif ($allJobsPrinted) {
            $statusText = 'Printed Successfully!';
        } elseif ($anyWaitingPrinter) {
            $statusText = 'Queued — Waiting for Compatible Shop Printer';
        } elseif ($job) {
            $statusText = match ($job->status) {
                'QUEUED' => 'Payment Confirmed & Approved for Printing',
                'ASSIGNED', 'DOWNLOADING', 'PRINTING' => 'Printing',
                'SUBMITTED_TO_SPOOLER', 'COMPLETED' => 'Completed',
                'FAILED' => 'Print Failed',
                default => 'Approved for Printing',
            };
        } else {
            $statusText = 'Payment Confirmed';
        }
    } else {
        if ($order->payment_status === 'pending') {
            $statusText = 'Payment Processing';
        } elseif ($order->payment_status === 'failed') {
            $statusText = 'Payment Failed';
        } elseif ($allJobsPrinted) {
            $statusText = 'Printed Successfully!';
        } elseif ($anyAwaitingPaper) {
            $statusText = 'Payment Confirmed — Waiting for shopkeeper to load photo paper & print';
        } elseif ($anyWaitingPrinter) {
            $statusText = 'Payment Confirmed — Waiting for Compatible Shop Printer';
        } elseif ($job) {
            $statusText = match ($job->status) {
                'QUEUED' => 'Payment Confirmed & Approved for Printing',
                'ASSIGNED', 'DOWNLOADING', 'PRINTING' => 'Printing',
                'SUBMITTED_TO_SPOOLER', 'COMPLETED' => 'Completed',
                'FAILED' => 'Print Failed',
                default => 'Approved for Printing',
            };
        } else {
            $statusText = 'Payment Confirmed';
        }
    }
@endphp

<div class="container py-4" style="max-width: 680px;">
    @php
        $hasCustomer = $order->customer && (!empty($order->customer->name) || !empty($order->customer->mobile));
    @endphp

    <style>
        .pk-success-hero {
            position: relative;
            overflow: hidden;
            border-radius: 24px;
            background: linear-gradient(145deg, #072863 0%, #0B3B8C 48%, #0f766e 100%);
            color: #fff;
            padding: 32px 22px 26px;
            text-align: center;
            box-shadow: 0 20px 46px rgba(11, 59, 140, 0.24);
            animation: pkHeroSlideUp 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .pk-success-hero::before {
            content: '';
            position: absolute;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            top: -70px;
            right: -50px;
            background: radial-gradient(circle, rgba(255, 138, 61, 0.35), transparent 70%);
            pointer-events: none;
        }
        .pk-success-hero::after {
            content: '';
            position: absolute;
            width: 190px;
            height: 190px;
            border-radius: 50%;
            bottom: -60px;
            left: -40px;
            background: radial-gradient(circle, rgba(52, 211, 153, 0.32), transparent 70%);
            pointer-events: none;
        }
        .pk-confetti-layer {
            position: absolute;
            inset: 0;
            pointer-events: none;
            overflow: hidden;
        }
        .pk-confetti-dot {
            position: absolute;
            width: 8px;
            height: 8px;
            border-radius: 3px;
            opacity: 0;
            animation: pkConfettiFall 2.8s ease-in-out infinite;
        }
        .pk-check-ring {
            position: relative;
            width: 84px;
            height: 84px;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .pk-check-ring::before {
            content: '';
            position: absolute;
            inset: -6px;
            border-radius: 50%;
            background: rgba(52, 211, 153, 0.22);
            animation: pkPulseRing 2s ease-out infinite;
        }
        .pk-check-svg {
            width: 84px;
            height: 84px;
            position: relative;
            z-index: 1;
        }
        .pk-check-circle {
            stroke: #34d399;
            stroke-width: 3.5;
            fill: rgba(16, 185, 129, 0.16);
            stroke-dasharray: 166;
            stroke-dashoffset: 166;
            animation: pkDrawStroke 0.65s ease-out 0.1s forwards;
        }
        .pk-check-mark {
            stroke: #ecfdf5;
            stroke-width: 4;
            stroke-linecap: round;
            stroke-linejoin: round;
            fill: none;
            stroke-dasharray: 48;
            stroke-dashoffset: 48;
            animation: pkDrawStroke 0.4s ease-out 0.6s forwards;
        }
        .pk-customer-card {
            border-radius: 20px;
            border: 1px solid #dbe6f7;
            background: rgba(255, 255, 255, 0.96);
            box-shadow: 0 12px 30px rgba(11, 59, 140, 0.08);
            animation: pkHeroSlideUp 0.65s cubic-bezier(0.22, 1, 0.36, 1) 0.12s both;
        }
        .pk-save-btn {
            background: linear-gradient(135deg, #0B3B8C 0%, #1976FF 60%, #FF6A00 130%);
            border: none;
            color: #fff;
            font-weight: 700;
            border-radius: 12px;
            padding: 11px 18px;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .pk-save-btn:hover:not(:disabled) {
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(25, 118, 255, 0.28);
        }
        @keyframes pkDrawStroke {
            to { stroke-dashoffset: 0; }
        }
        @keyframes pkPulseRing {
            0% { transform: scale(0.92); opacity: 0.9; }
            70% { transform: scale(1.25); opacity: 0; }
            100% { transform: scale(1.25); opacity: 0; }
        }
        @keyframes pkHeroSlideUp {
            from { opacity: 0; transform: translateY(18px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes pkConfettiFall {
            0% { transform: translateY(-16px) rotate(0deg); opacity: 0; }
            20% { opacity: 0.95; }
            100% { transform: translateY(230px) rotate(320deg); opacity: 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .pk-success-hero, .pk-customer-card, .pk-check-ring::before, .pk-confetti-dot {
                animation: none !important;
            }
            .pk-check-circle, .pk-check-mark {
                stroke-dashoffset: 0 !important;
                animation: none !important;
            }
            .pk-reject-hero, .pk-reject-ring::before {
                animation: none !important;
            }
            .pk-reject-circle, .pk-reject-cross {
                stroke-dashoffset: 0 !important;
                animation: none !important;
            }
        }
        .pk-reject-hero {
            position: relative;
            overflow: hidden;
            border-radius: 24px;
            background: linear-gradient(145deg, #450a0a 0%, #991b1b 52%, #b91c1c 100%);
            color: #fff;
            padding: 32px 22px 26px;
            text-align: center;
            box-shadow: 0 20px 46px rgba(153, 27, 27, 0.28);
            animation: pkHeroSlideUp 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .pk-reject-hero::before {
            content: '';
            position: absolute;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            top: -70px;
            right: -50px;
            background: radial-gradient(circle, rgba(251, 146, 60, 0.28), transparent 70%);
            pointer-events: none;
        }
        .pk-reject-hero::after {
            content: '';
            position: absolute;
            width: 190px;
            height: 190px;
            border-radius: 50%;
            bottom: -60px;
            left: -40px;
            background: radial-gradient(circle, rgba(248, 113, 113, 0.28), transparent 70%);
            pointer-events: none;
        }
        .pk-reject-ring {
            position: relative;
            width: 84px;
            height: 84px;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .pk-reject-ring::before {
            content: '';
            position: absolute;
            inset: -6px;
            border-radius: 50%;
            background: rgba(248, 113, 113, 0.26);
            animation: pkPulseRing 2.1s ease-out infinite;
        }
        .pk-reject-circle {
            stroke: #fca5a5;
            stroke-width: 3.5;
            fill: rgba(239, 68, 68, 0.2);
            stroke-dasharray: 166;
            stroke-dashoffset: 166;
            animation: pkDrawStroke 0.6s ease-out 0.1s forwards;
        }
        .pk-reject-cross {
            stroke: #fef2f2;
            stroke-width: 4;
            stroke-linecap: round;
            fill: none;
            stroke-dasharray: 32;
            stroke-dashoffset: 32;
            animation: pkDrawStroke 0.35s ease-out 0.55s forwards;
        }
        .pk-reject-reason-box {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border-radius: 14px;
            padding: 10px 14px;
            margin: 14px auto 0;
            max-width: 480px;
            font-size: 0.88rem;
        }
    </style>

    <!-- Stylish Animated Success Celebration Screen -->
    <div id="printedSuccessHero" class="pk-success-hero mb-4 {{ $allJobsPrinted ? '' : 'd-none' }}">
        <div class="pk-confetti-layer" aria-hidden="true">
            <span class="pk-confetti-dot" style="left:10%;top:0;background:#fbbf24;animation-delay:0s;"></span>
            <span class="pk-confetti-dot" style="left:24%;top:0;background:#34d399;animation-delay:0.5s;"></span>
            <span class="pk-confetti-dot" style="left:42%;top:0;background:#ff8a3d;animation-delay:0.9s;"></span>
            <span class="pk-confetti-dot" style="left:58%;top:0;background:#60a5fa;animation-delay:0.3s;"></span>
            <span class="pk-confetti-dot" style="left:75%;top:0;background:#f472b6;animation-delay:1.1s;"></span>
            <span class="pk-confetti-dot" style="left:88%;top:0;background:#34d399;animation-delay:0.7s;"></span>
        </div>

        <div class="pk-check-ring">
            <svg class="pk-check-svg" viewBox="0 0 64 64" aria-hidden="true">
                <circle class="pk-check-circle" cx="32" cy="32" r="26"></circle>
                <path class="pk-check-mark" d="M20 33 L29 42 L45 24"></path>
            </svg>
        </div>

        <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2" style="background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.28); font-size: 0.78rem; font-weight: 700;">
            <i class="bi bi-stars text-warning"></i>
            <span>Order Complete</span>
            @if($order->print_code)
                <span class="badge bg-white text-dark rounded-pill px-2">#{{ $order->print_code }}</span>
            @endif
        </div>

        <h3 class="fw-bold mb-1">Printed Successfully!</h3>
        <p class="mb-0 opacity-90 small">
            Please collect your print from the <strong>{{ $order->shop?->name ?? ($brandName ?? 'EazyPrynt') }}</strong> counter.
        </p>
    </div>

    <!-- Stylish Animated Rejected Screen -->
    <div id="rejectedHero" class="pk-reject-hero mb-4 {{ $isRejected ? '' : 'd-none' }}">
        <div class="pk-reject-ring">
            <svg class="pk-check-svg" viewBox="0 0 64 64" aria-hidden="true">
                <circle class="pk-reject-circle" cx="32" cy="32" r="26"></circle>
                <path class="pk-reject-cross" d="M22 22 L42 42"></path>
                <path class="pk-reject-cross" d="M42 22 L22 42"></path>
            </svg>
        </div>

        <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2" style="background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.28); font-size: 0.78rem; font-weight: 700;">
            <i class="bi bi-x-circle-fill text-warning"></i>
            <span>Order Declined</span>
            @if($order->print_code)
                <span class="badge bg-white text-danger rounded-pill px-2">#{{ $order->print_code }}</span>
            @endif
        </div>

        <h3 class="fw-bold mb-1">Order Rejected</h3>
        <p class="mb-0 opacity-90 small">
            <strong>{{ $order->shop?->name ?? ($brandName ?? 'EazyPrynt') }}</strong> could not proceed with this print request. No printing was performed.
        </p>

        <div id="rejectedReasonBox" class="pk-reject-reason-box {{ $order->rejection_reason ? '' : 'd-none' }}">
            <div class="text-uppercase fw-bold opacity-75" style="font-size: 0.68rem; letter-spacing: 0.05em;">Reason</div>
            <div id="rejectedReasonText" class="fw-semibold mt-1">{{ $order->rejection_reason }}</div>
        </div>

        @if($order->shop?->slug)
            <div class="mt-3 position-relative" style="z-index: 2;">
                <a href="{{ route('customer.portal', $order->shop->slug) }}" class="btn btn-light btn-sm rounded-pill px-4 fw-bold text-danger">
                    <i class="bi bi-arrow-repeat me-1"></i> Place a New Order
                </a>
            </div>
        @endif
    </div>

    <!-- Optional Customer Details Form (Saves into shop's Customer DB) -->
    <div id="customerDetailsCard" class="card pk-customer-card p-4 mb-4 {{ ($allJobsPrinted || $isRejected) ? '' : 'd-none' }}">
        <div class="d-flex align-items-start gap-3 mb-3">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 44px; height: 44px; background: linear-gradient(135deg, #e8f1ff, #fff7ed); color: #0B3B8C; font-size: 1.25rem;">
                <i class="bi bi-person-check-fill"></i>
            </span>
            <div>
                <h5 class="fw-bold mb-0">Save Your Details <span class="badge bg-primary-subtle text-primary fw-semibold ms-1" style="font-size: 0.68rem;">Optional</span></h5>
                <p id="customerDetailsSubtitle" class="text-muted small mb-0">
                    @if($isRejected)
                        Share your contact info so <strong>{{ $order->shop?->name }}</strong> can reach you regarding this rejected order.
                    @else
                        Share your info with <strong>{{ $order->shop?->name }}</strong> for faster future prints &amp; receipts.
                    @endif
                </p>
            </div>
        </div>

        <div id="customerSavedAlert" class="alert alert-success d-flex align-items-center gap-2 small mb-3 {{ $hasCustomer ? '' : 'd-none' }}">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div>
                <strong>Details Saved!</strong> Thank you<span id="savedCustomerNameSuffix">{{ $order->customer?->name ? ', ' . $order->customer->name : '' }}</span>. We appreciate your visit!
            </div>
        </div>

        <div id="customerFormError" class="alert alert-danger small py-2 d-none"></div>

        <form id="customerDetailsForm" novalidate>
            @csrf
            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label for="custName" class="form-label small fw-semibold mb-1">Full Name <span class="text-danger">*</span></label>
                    <input type="text" id="custName" name="name" class="form-control form-control-sm" maxlength="120" value="{{ old('name', $order->customer?->name) }}" placeholder="Enter your name" required>
                </div>
                <div class="col-12 col-sm-6">
                    <label for="custMobile" class="form-label small fw-semibold mb-1">Mobile Number <span class="text-danger">*</span></label>
                    <input type="tel" id="custMobile" name="mobile" class="form-control form-control-sm" inputmode="numeric" maxlength="20" value="{{ old('mobile', $order->customer?->mobile) }}" placeholder="10-digit mobile number" required>
                </div>
                <div class="col-12">
                    <label for="custEmail" class="form-label small fw-semibold mb-1">Email Address <span class="text-muted fw-normal">(Optional)</span></label>
                    <input type="email" id="custEmail" name="email" class="form-control form-control-sm" maxlength="180" value="{{ old('email', $order->customer?->email) }}" placeholder="you@example.com">
                </div>
            </div>
            <button type="submit" id="saveCustomerBtn" class="btn pk-save-btn w-100">
                <i class="bi bi-floppy2-fill me-1"></i> {{ $hasCustomer ? 'Update My Details' : 'Save My Details' }}
            </button>
        </form>
    </div>

    @if($isCash && $order->print_code)
        <div class="card card-pk p-4 mb-4 text-center border border-2 border-dark">
            <div class="small text-uppercase text-muted fw-bold">Your Cash Print Code</div>
            <div class="display-5 fw-bold text-dark my-1 user-select-all" id="trackPrintCode">{{ $order->print_code }}</div>
            <div>
                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill" onclick="copyTrackPrintCode(this)">
                    <i class="bi bi-clipboard me-1"></i> Copy Print Code
                </button>
            </div>
        </div>
    @elseif($order->print_code)
        <div class="card card-pk p-3 mb-4 text-center border">
            <div class="small text-uppercase text-muted fw-bold">Your Print Number</div>
            <div class="fs-2 fw-bold text-primary user-select-all">#{{ $order->print_code }}</div>
        </div>
    @endif

    <div class="card card-pk p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <span class="text-muted small">Order Number</span>
                <h4 class="fw-bold mb-0">{{ $order->order_number }}</h4>
            </div>
            <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }} text-uppercase" id="paymentStatusBadge">
                {{ $order->payment_status }}
            </span>
        </div>
        <p class="text-muted small mb-1">{{ $order->shop?->name }} &middot; Mode: <strong class="text-uppercase">{{ $order->payment_mode ?: 'online' }}</strong> &middot; Total: <strong>₹{{ number_format((float) $order->total_amount, 2) }}</strong></p>
        <p class="fw-semibold text-primary mb-0" id="humanStatusText">{{ $statusText }}</p>

        <div class="alert alert-success d-flex align-items-center gap-2 mt-3 mb-0 {{ $allJobsPrinted ? 'd-none' : 'd-none' }}" id="printedBanner">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div>
                <strong>Printed Successfully!</strong> Please collect your print from the counter.<br>
                <span class="small">Thank you for shopping at <strong>{{ $order->shop?->name ?? ($brandName ?? 'EazyPrynt') }}</strong> — Visit Again!</span>
            </div>
        </div>

        @if($isRejected && $order->rejection_reason)
            <div class="alert alert-danger small mt-3 mb-0 d-none" id="rejectedAlertBox">
                <strong>Rejection Reason:</strong> {{ $order->rejection_reason }}
            </div>
        @endif

        @if($order->invoice)
            <p class="text-muted small mb-0 mt-2">Receipt / Invoice: <code>{{ $order->invoice->invoice_number }}</code></p>
        @endif
    </div>

    <div class="card card-pk p-4">
        <h5 class="fw-bold mb-3">Print Job Status</h5>
        @forelse($order->printJobs as $j)
            @php
                $isPrinted = in_array($j->status, ['SUBMITTED_TO_SPOOLER', 'COMPLETED'], true);
                $badgeClass = $isPrinted ? 'bg-success' : ($j->status === 'FAILED' ? 'bg-danger' : (($j->waiting_for_printer || $j->awaiting_confirmation) ? 'bg-warning text-dark' : 'bg-primary'));
                $badgeText = $j->awaiting_confirmation ? 'CONFIRM REQUIRED' : ($j->waiting_for_printer ? 'WAITING PRINTER' : $j->status);
            @endphp
            <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center" data-job-uid="{{ $j->job_uid }}">
                <div>
                    <div class="fw-semibold">{{ $j->job_uid }}</div>
                    <div class="small text-muted">{{ $j->pages_count }} page(s) &times; {{ $j->copies }} cop(y/ies)</div>
                    <div class="small text-warning-emphasis job-substatus">
                        @if($j->awaiting_confirmation)
                            @if((($j->configuration['print_category'] ?? 'pdf') === 'passport_photo') && empty($j->configuration['passport_paper_confirmed']))
                                Waiting for shopkeeper to load glossy photo paper &amp; click Print Now
                            @else
                                Printer is back online — awaiting shopkeeper Print Now confirmation
                            @endif
                        @elseif($j->waiting_for_printer)
                            Compatible printer offline at shop — queued safely until printer turns ON
                        @elseif($j->printer)
                            Printer: {{ $j->printer->name }}
                        @endif
                    </div>
                </div>
                <span class="badge {{ $badgeClass }} job-status-badge">{{ $badgeText }}</span>
            </div>
        @empty
            <p class="text-muted small mb-0" id="noJobNotice">
                @if($isCash && $order->approval_status === 'pending')
                    Your document has been submitted. Show Print Code <strong>{{ $order->print_code }}</strong> to the shopkeeper and pay ₹{{ number_format((float) $order->total_amount, 2) }} at the counter. Printing will start after shopkeeper approval.
                @elseif($order->approval_status === 'rejected')
                    This order was rejected and will not be printed.
                @else
                    Print job will be queued once payment is verified.
                @endif
            </p>
        @endforelse
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4 justify-content-center">
        @if($order->shop?->slug)
            <a href="{{ route('customer.portal', $order->shop->slug) }}" class="btn btn-primary rounded-pill px-4 fw-semibold">
                <i class="bi bi-plus-circle me-1"></i> Print Another File
            </a>
        @endif
        <button type="button" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold" id="shareReceiptBtn" onclick="shareOrderReceipt()">
            <i class="bi bi-share me-1"></i> Share Order Details
        </button>
    </div>
</div>
@endsection

@push('scripts')
<script>
const orderNum = @json($order->order_number);
const ORDER_SHOP_NAME = @json($order->shop?->name ?? ($brandName ?? 'EazyPrynt'));
const ORDER_PRINT_CODE = @json((string) ($order->print_code ?? ''));
const ORDER_TOTAL_DISPLAY = @json('₹' . number_format((float) $order->total_amount, 2));
const API_BASE = @json(url('/api/v1'));
const IS_TERMINAL_INITIAL = @json($isTerminalOrderState);

async function copyTrackPrintCode(btnEl) {
    const code = (document.getElementById('trackPrintCode')?.textContent || '').trim();
    if (!code) return;
    let copied = false;
    try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(code);
            copied = true;
        }
    } catch (_) {}
    if (!copied) {
        try {
            const ta = document.createElement('textarea');
            ta.value = code;
            ta.setAttribute('readonly', 'readonly');
            ta.style.cssText = 'position:fixed;top:-9999px;opacity:0;';
            document.body.appendChild(ta);
            ta.select();
            copied = document.execCommand('copy');
            document.body.removeChild(ta);
        } catch (_) {}
    }
    if (copied && btnEl) {
        if (!btnEl.dataset.origHtml) btnEl.dataset.origHtml = btnEl.innerHTML;
        if (btnEl._copyTimer) clearTimeout(btnEl._copyTimer);
        btnEl.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied!';
        btnEl.classList.add('btn-success', 'text-white');
        btnEl.classList.remove('btn-outline-dark');
        btnEl._copyTimer = setTimeout(() => {
            btnEl.innerHTML = btnEl.dataset.origHtml;
            btnEl.classList.remove('btn-success', 'text-white');
            btnEl.classList.add('btn-outline-dark');
            btnEl._copyTimer = null;
        }, 2000);
    }
}

async function shareOrderReceipt() {
    const codePart = ORDER_PRINT_CODE ? `\nPrint Code: ${ORDER_PRINT_CODE}` : '';
    const text = `${ORDER_SHOP_NAME} Print Order\nOrder: ${orderNum}${codePart}\nTotal: ${ORDER_TOTAL_DISPLAY}\nTrack: ${window.location.href}`;
    try {
        if (navigator.share) {
            await navigator.share({ title: `${ORDER_SHOP_NAME} — Order ${orderNum}`, text });
            return;
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
    }
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer');
}

function mapRealtimeStatus(d) {
    const jobs = Array.isArray(d.print_jobs) ? d.print_jobs : [];
    const job = jobs.length > 0 ? jobs[0] : null;
    if (d.approval_status === 'rejected' || d.status === 'rejected') {
        return { text: 'Order Rejected by Shopkeeper', printed: false, done: true };
    }
    if (d.status === 'cancelled') {
        return { text: 'Order Cancelled', printed: false, done: true };
    }
    if (d.payment_mode === 'cash' && d.approval_status === 'pending') {
        return { text: 'Awaiting Shopkeeper Approval (Cash Payment Pending)', printed: false, done: false };
    }
    if (jobs.length > 0) {
        const printedCount = jobs.filter(j => j.status === 'SUBMITTED_TO_SPOOLER' || j.status === 'COMPLETED').length;
        const failedCount = jobs.filter(j => j.status === 'FAILED').length;
        const cancelledCount = jobs.filter(j => j.status === 'CANCELLED').length;
        const confirmCount = jobs.filter(j => j.status === 'QUEUED' && j.awaiting_confirmation).length;
        const waitingCount = jobs.filter(j => j.status === 'QUEUED' && j.waiting_for_printer).length;

        if (printedCount === jobs.length) {
            return { text: 'Printed Successfully!', printed: true, done: true };
        }
        if (printedCount + failedCount + cancelledCount === jobs.length) {
            return { text: failedCount > 0 ? 'Some Print Jobs Failed — Please check with shopkeeper' : 'Order Updated', printed: printedCount > 0, done: true };
        }
        if (confirmCount > 0) {
            const awaitingPaper = jobs.some(j => j.status === 'QUEUED' && j.awaiting_confirmation && j.print_category === 'passport_photo' && !j.passport_paper_confirmed);
            return {
                text: (printedCount > 0 ? `${printedCount} printed • ` : '') + (awaitingPaper ? 'Waiting for shopkeeper to load photo paper & print' : 'Printer back online — waiting for shopkeeper confirmation'),
                printed: false,
                done: false
            };
        }
        if (waitingCount > 0) {
            return { text: (printedCount > 0 ? `${printedCount} printed • ` : '') + 'Waiting for compatible shop printer to come online...', printed: false, done: false };
        }
        if (job) {
            switch (job.status) {
                case 'QUEUED': return { text: 'Approved & Queued for Printing...', printed: false, done: false };
                case 'ASSIGNED': return { text: 'Assigned to Printer...', printed: false, done: false };
                case 'DOWNLOADING': return { text: 'Downloading Document to Printer PC...', printed: false, done: false };
                case 'PRINTING': return { text: 'Printing Now...', printed: false, done: false };
                case 'SUBMITTED_TO_SPOOLER':
                case 'COMPLETED': return { text: 'Printed Successfully!', printed: true, done: true };
                case 'FAILED': return { text: 'Print Failed — Please check with shopkeeper', printed: false, done: true };
            }
        }
    }
    if (d.payment_status === 'paid') {
        return { text: 'Payment Confirmed & Preparing Print Job...', printed: false, done: false };
    }
    return { text: 'Payment Processing...', printed: false, done: false };
}

let pollTimer = null;
if (!IS_TERMINAL_INITIAL) {
    pollTimer = setInterval(async () => {
        if (document.visibilityState === 'hidden') return;
        try {
            const res = await fetch(`${API_BASE}/orders/${orderNum}/status`);
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success) return;
            const d = json.data;

        const pBadge = document.getElementById('paymentStatusBadge');
        if (pBadge && d.payment_status) {
            pBadge.textContent = d.payment_status;
            pBadge.className = 'badge text-uppercase ' + (d.payment_status === 'paid' ? 'bg-success' : (d.approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark'));
        }

        const st = mapRealtimeStatus(d);
        const humanEl = document.getElementById('humanStatusText');
        if (humanEl) {
            humanEl.textContent = st.text;
            humanEl.className = 'fw-semibold mb-0 ' + (st.printed ? 'text-success' : (d.approval_status === 'rejected' ? 'text-danger' : 'text-primary'));
        }

        const printedBanner = document.getElementById('printedBanner');
        if (printedBanner) {
            printedBanner.classList.add('d-none');
        }
        const isRejectedNow = (d.approval_status === 'rejected' || d.status === 'rejected');
        const successHero = document.getElementById('printedSuccessHero');
        const rejectedHero = document.getElementById('rejectedHero');
        const detailsCard = document.getElementById('customerDetailsCard');
        const detailsSubtitle = document.getElementById('customerDetailsSubtitle');
        if (isRejectedNow) {
            const wasHidden = rejectedHero && rejectedHero.classList.contains('d-none');
            successHero?.classList.add('d-none');
            rejectedHero?.classList.remove('d-none');
            detailsCard?.classList.remove('d-none');
            if (d.rejection_reason) {
                const rBox = document.getElementById('rejectedReasonBox');
                const rText = document.getElementById('rejectedReasonText');
                if (rText) rText.textContent = d.rejection_reason;
                rBox?.classList.remove('d-none');
            }
            if (detailsSubtitle) {
                const strongEl = document.createElement('strong');
                strongEl.textContent = @json($order->shop?->name ?? 'the shop');
                detailsSubtitle.replaceChildren('Share your contact info so ', strongEl, ' can reach you regarding this rejected order.');
            }
            if (wasHidden) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        } else if (st.printed) {
            const wasHidden = successHero && successHero.classList.contains('d-none');
            rejectedHero?.classList.add('d-none');
            successHero?.classList.remove('d-none');
            detailsCard?.classList.remove('d-none');
            if (wasHidden) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        if (d.print_jobs && d.print_jobs.length > 0) {
            const firstRow = document.querySelector('[data-job-uid]');
            if (!firstRow) {
                window.location.reload();
                return;
            }
            d.print_jobs.forEach(j => {
                const row = document.querySelector(`[data-job-uid="${j.job_uid}"]`);
                if (!row) return;
                const badge = row.querySelector('.job-status-badge');
                const sub = row.querySelector('.job-substatus');
                const jPrinted = (j.status === 'SUBMITTED_TO_SPOOLER' || j.status === 'COMPLETED');
                if (badge) {
                    badge.textContent = j.awaiting_confirmation ? 'CONFIRM REQUIRED' : (j.waiting_for_printer ? 'WAITING PRINTER' : j.status);
                    badge.className = 'badge job-status-badge ' + (jPrinted ? 'bg-success' : (j.status === 'FAILED' ? 'bg-danger' : ((j.waiting_for_printer || j.awaiting_confirmation) ? 'bg-warning text-dark' : 'bg-primary')));
                }
                if (sub) {
                    if (j.awaiting_confirmation) {
                        sub.textContent = 'Printer is back online — awaiting shopkeeper Print Now confirmation';
                    } else if (j.waiting_for_printer) {
                        sub.textContent = 'Compatible printer offline at shop — queued safely until printer turns ON';
                    } else if (j.printer_name) {
                        sub.textContent = 'Printer: ' + j.printer_name;
                    } else {
                        sub.textContent = '';
                    }
                }
            });
        } else if (isRejectedNow) {
            clearInterval(pollTimer);
            return;
        }

        if (st.done) {
            clearInterval(pollTimer);
        }
        } catch (e) {}
    }, 2500);
}

(function () {
    const form = document.getElementById('customerDetailsForm');
    if (!form) return;
    const btn = document.getElementById('saveCustomerBtn');
    const errEl = document.getElementById('customerFormError');
    const okEl = document.getElementById('customerSavedAlert');
    const nameSuffix = document.getElementById('savedCustomerNameSuffix');
    const saveUrl = @json(route('customer.orders.save-details', $order->order_number));
    const csrfToken = form.querySelector('input[name="_token"]')?.value || '';

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (btn.disabled) return;
        errEl.classList.add('d-none');
        errEl.textContent = '';

        const payload = {
            name: (document.getElementById('custName')?.value || '').trim(),
            mobile: (document.getElementById('custMobile')?.value || '').trim(),
            email: (document.getElementById('custEmail')?.value || '').trim(),
        };

        if (!payload.name || !payload.mobile) {
            errEl.textContent = 'Please enter both your name and mobile number.';
            errEl.classList.remove('d-none');
            return;
        }

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

        try {
            const res = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || !json.success) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                errEl.textContent = firstErr || json.message || 'Could not save details. Please try again.';
                errEl.classList.remove('d-none');
                btn.innerHTML = originalHtml;
                btn.disabled = false;
                return;
            }
            if (nameSuffix) {
                nameSuffix.textContent = json.customer?.name ? `, ${json.customer.name}` : '';
            }
            okEl.classList.remove('d-none');
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Update My Details';
            btn.disabled = false;
        } catch (err) {
            errEl.textContent = 'Network error while saving your details. Please try again.';
            errEl.classList.remove('d-none');
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        }
    });
})();
</script>
@endpush
