@extends('layouts.shop')

@section('title', 'Payment & Checkout Settings – ' . $shop->name)

@section('content')
@php
    $onlineOn = (bool) ($shop->settings?->online_payment_enabled ?? true);
    $cashOn = (bool) ($shop->settings?->cash_payment_enabled ?? false);
    $voiceOn = (bool) ($shop->settings?->payment_voice_alert_enabled ?? true);
    $tz = $shop->settings?->timezone ?? 'Asia/Kolkata';
@endphp

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Payment &amp; Checkout Settings</h4>
        <p class="text-muted small mb-0">Choose which payment methods customers can select at checkout. Existing orders always retain their original payment snapshot.</p>
    </div>
    <div>
        @if($onlineOn && $cashOn)
            <span class="badge bg-success fs-6 px-3 py-2">Active Mode: Online + Cash</span>
        @elseif($onlineOn)
            <span class="badge bg-primary fs-6 px-3 py-2">Active Mode: Online Only</span>
        @elseif($cashOn)
            <span class="badge bg-warning text-dark fs-6 px-3 py-2">Active Mode: Cash Only</span>
        @else
            <span class="badge bg-danger fs-6 px-3 py-2">Checkout Disabled</span>
        @endif
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('shop.payment-settings.update') }}" class="md-card p-4">
            @csrf
            @method('PUT')

            <div class="border rounded-4 p-3 mb-3 d-flex justify-content-between align-items-start gap-3">
                <div>
                    <div class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-credit-card-2-front text-primary"></i>
                        <span>Online Payment</span>
                    </div>
                    <div class="small text-muted mt-1">
                        Customers pay via Razorpay UPI / Cards. Backend verifies signature and sends print jobs automatically without manual approval.
                    </div>
                </div>
                <div class="form-check form-switch fs-4 mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="onlineSwitch" name="online_payment_enabled" value="1" @checked($onlineOn)>
                </div>
            </div>

            <div class="border rounded-4 p-3 mb-4 d-flex justify-content-between align-items-start gap-3">
                <div>
                    <div class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-cash-stack text-success"></i>
                        <span>Cash Payment (With Print Code &amp; Manual Approval)</span>
                    </div>
                    <div class="small text-muted mt-1">
                        Customers receive a unique Print Code (e.g. <code>PK-729184</code>) and pay at your counter. Printing starts only after you collect cash and click <strong>Cash Received &amp; Approve Print</strong>.
                    </div>
                </div>
                <div class="form-check form-switch fs-4 mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="cashSwitch" name="cash_payment_enabled" value="1" @checked($cashOn)>
                </div>
            </div>

            <div class="border rounded-4 p-3 mb-4 d-flex justify-content-between align-items-start gap-3 bg-light">
                <div>
                    <div class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-volume-up-fill text-primary"></i>
                        <span>Online Payment Voice Alert (Speaker Soundbox)</span>
                    </div>
                    <div class="small text-muted mt-1">
                        Online payment aur naye cash order par clear Hindi voice soundbox announcement bajegi (e.g., <em>"{{ $brandName ?? 'EazyPrynt' }} पर 5 रुपये, ऑनलाइन पेमेंट प्राप्त हुए"</em>).
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.printkaroSpeakPayment && window.printkaroSpeakPayment(5, @js($shop->name), true, 'online')">
                            <i class="bi bi-play-circle me-1"></i> Test Online Alert (Hindi)
                        </button>
                        <button type="button" class="btn btn-outline-warning btn-sm" onclick="window.printkaroSpeakPayment && window.printkaroSpeakPayment(10, @js($shop->name), true, 'cash')">
                            <i class="bi bi-play-circle me-1"></i> Test Cash Order Alert (Hindi)
                        </button>
                    </div>
                </div>
                <div class="form-check form-switch fs-4 mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="voiceSwitch" name="payment_voice_alert_enabled" value="1" @checked($voiceOn)>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold small">Shop Timezone (Used for Today's Revenue Ledger)</label>
                <select name="timezone" class="form-select">
                    @foreach($timezones as $tzKey => $tzLabel)
                        <option value="{{ $tzKey }}" @selected($tz === $tzKey)>{{ $tzLabel }}</option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="btn btn-pk-primary px-4">
                <i class="bi bi-check2-circle me-1"></i> Save Payment Settings
            </button>
        </form>
    </div>

    <div class="col-lg-4">
        <div class="md-card p-4">
            <h6 class="fw-bold mb-3">Supported Checkout Modes</h6>
            <ul class="list-unstyled small d-grid gap-2 mb-0 text-muted">
                <li><i class="bi bi-check-circle-fill text-primary me-1"></i> <strong>Online Only:</strong> Instant verified checkout &amp; auto-print.</li>
                <li><i class="bi bi-check-circle-fill text-success me-1"></i> <strong>Cash Only:</strong> Counter payment using Print Code &amp; approval.</li>
                <li><i class="bi bi-check-circle-fill text-dark me-1"></i> <strong>Online + Cash:</strong> Customer picks preferred method per order.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
