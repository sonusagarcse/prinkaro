@extends('layouts.admin')

@section('title', 'Payment Gateway Settings – Super Admin')

@section('content')
@php
    $activeGateway = $rzp['payment_gateway'] ?? 'razorpay';
    $isGatewayOn = ($rzp['razorpay_enabled'] ?? '1') === '1' && $rzp['razorpay_mode'] !== 'off';
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Payment Gateway &amp; Route Settings</h4>
        <p class="text-muted small mb-0">Select Razorpay or Cashfree as your active online payment gateway and manage API credentials</p>
    </div>
    <span class="badge {{ !$isGatewayOn ? 'bg-danger' : ($rzp['razorpay_mode'] === 'live' ? 'bg-success' : 'bg-warning text-dark') }} px-3 py-2 rounded-pill">
        {{ !$isGatewayOn ? 'GATEWAY OFF' : strtoupper($activeGateway) . ' • ' . strtoupper($rzp['razorpay_mode']) }}
    </span>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('admin.razorpay.update') }}" class="glass-card p-4">
            @csrf
            @method('PUT')

            <div class="d-flex justify-content-between align-items-center p-3 mb-4 rounded-3 border bg-white">
                <div>
                    <div class="fw-bold small">Online Payment Gateway</div>
                    <div class="text-muted" style="font-size: 0.78rem;">Turn OFF to disable online checkout. Customers can still use Cash Payment if enabled by the shop.</div>
                </div>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" name="razorpay_enabled" value="1" id="gatewayEnabledToggle" @checked($isGatewayOn)>
                    <label class="form-check-label small fw-semibold" for="gatewayEnabledToggle">{{ $isGatewayOn ? 'ON' : 'OFF' }}</label>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Active Payment Gateway</label>
                    <select name="payment_gateway" id="activeGatewaySelect" class="form-select form-select-sm">
                        <option value="razorpay" @selected($activeGateway === 'razorpay')>Razorpay</option>
                        <option value="cashfree" @selected($activeGateway === 'cashfree')>Cashfree Payments</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Environment Mode</label>
                    <select name="razorpay_mode" class="form-select form-select-sm">
                        <option value="off" @selected($rzp['razorpay_mode'] === 'off' || !$isGatewayOn)>Off (Gateway Disabled)</option>
                        <option value="test" @selected($rzp['razorpay_mode'] === 'test' && $isGatewayOn)>Test Mode (Sandbox)</option>
                        <option value="live" @selected($rzp['razorpay_mode'] === 'live' && $isGatewayOn)>Live Mode (Production)</option>
                    </select>
                </div>
            </div>

            <h6 class="fw-bold mb-3"><i class="bi bi-credit-card-2-front text-primary me-2"></i>Razorpay Credentials</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-12">
                    <label class="form-label small fw-semibold">Razorpay Key ID</label>
                    <input type="text" name="razorpay_key_id" class="form-control form-control-sm" value="{{ $rzp['razorpay_key_id'] }}" placeholder="rzp_test_... or rzp_live_...">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">
                        Razorpay Key Secret
                        @if($hasKeySecret)<span class="badge bg-success-subtle text-success ms-1">Saved (Encrypted)</span>@endif
                    </label>
                    <input type="password" name="razorpay_key_secret" class="form-control form-control-sm" placeholder="{{ $hasKeySecret ? 'Leave blank to keep existing secret' : 'Enter Razorpay Key Secret' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">
                        Razorpay Webhook Secret
                        @if($hasWebhookSecret)<span class="badge bg-success-subtle text-success ms-1">Saved (Encrypted)</span>@endif
                    </label>
                    <input type="password" name="razorpay_webhook_secret" class="form-control form-control-sm" placeholder="{{ $hasWebhookSecret ? 'Leave blank to keep existing webhook secret' : 'Enter Webhook Secret' }}">
                </div>
            </div>

            <h6 class="fw-bold mb-3 pt-3 border-top"><i class="bi bi-lightning-charge-fill text-warning me-2"></i>Cashfree Credentials (Sandbox / Production)</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-12">
                    <label class="form-label small fw-semibold">Cashfree App ID (Client ID)</label>
                    <input type="text" name="cashfree_app_id" class="form-control form-control-sm" value="{{ $rzp['cashfree_app_id'] ?? '' }}" placeholder="Enter Cashfree App ID">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">
                        Cashfree Secret Key
                        @if(!empty($hasCashfreeSecret))<span class="badge bg-success-subtle text-success ms-1">Saved (Encrypted)</span>@endif
                    </label>
                    <input type="password" name="cashfree_secret_key" class="form-control form-control-sm" placeholder="{{ !empty($hasCashfreeSecret) ? 'Leave blank to keep existing secret' : 'Enter Cashfree Secret Key' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">
                        Cashfree Webhook Secret (Optional)
                        @if(!empty($hasCashfreeWebhookSecret))<span class="badge bg-success-subtle text-success ms-1">Saved (Encrypted)</span>@endif
                    </label>
                    <input type="password" name="cashfree_webhook_secret" class="form-control form-control-sm" placeholder="{{ !empty($hasCashfreeWebhookSecret) ? 'Defaults to Secret Key if blank' : 'Leave blank to use Secret Key' }}">
                </div>
            </div>

            <h6 class="fw-bold mb-3 pt-3 border-top"><i class="bi bi-diagram-3 text-success me-2"></i>Razorpay Route &amp; Commission Policy</h6>
            <div class="row g-3">
                <div class="col-md-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="razorpay_route_enabled" value="1" id="routeToggle" @checked($rzp['razorpay_route_enabled'] === '1')>
                        <label class="form-check-label small fw-semibold" for="routeToggle">
                            Enable Razorpay Route Linked Account Transfers (Route customer print payments directly to approved shops)
                        </label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Default Platform Commission Policy</label>
                    <select name="default_commission_type" class="form-select form-select-sm">
                        <option value="zero" @selected($rzp['default_commission_type'] === 'zero')>Zero Platform Commission (0%)</option>
                        <option value="fixed" @selected($rzp['default_commission_type'] === 'fixed')>Fixed Commission (₹ per order)</option>
                        <option value="percentage" @selected($rzp['default_commission_type'] === 'percentage')>Percentage Commission (%)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Default Commission Value (₹ or %)</label>
                    <input type="number" step="0.01" min="0" name="default_commission_value" class="form-control form-control-sm" value="{{ $rzp['default_commission_value'] }}">
                </div>
            </div>

            <div class="mt-4 d-flex justify-content-between align-items-center gap-2">
                <button type="submit" form="testRazorpayForm" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-plug me-1"></i>Test Active Gateway Connection
                </button>
                <button type="submit" class="btn btn-pk-primary px-4">
                    <i class="bi bi-shield-lock me-1"></i>Save Gateway Settings
                </button>
            </div>
        </form>
        <form id="testRazorpayForm" method="POST" action="{{ route('admin.razorpay.test') }}" class="d-none">
            @csrf
        </form>
    </div>

    <div class="col-lg-4">
        <div class="glass-card p-4 mb-3">
            <h6 class="fw-bold mb-2"><i class="bi bi-link-45deg text-primary me-1"></i>Webhook Endpoint URL</h6>
            <p class="small text-muted">Configure this URL in your Razorpay Dashboard &rarr; Webhooks for <code>payment.captured</code>, <code>transfer.processed</code>, <code>settlement.processed</code>, and <code>refund.processed</code>.</p>
            <div class="input-group input-group-sm">
                <input type="text" class="form-control font-monospace" id="whUrl" value="{{ $webhookUrl }}" readonly>
                <button class="btn btn-outline-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('whUrl').value)">Copy</button>
            </div>
        </div>
        <div class="glass-card p-4">
            <h6 class="fw-bold mb-2">Security Notes</h6>
            <ul class="small text-muted ps-3 mb-0">
                <li>Key Secret &amp; Webhook Secret are encrypted at rest using Laravel <code>Crypt</code>.</li>
                <li>Changes take effect immediately across Customer Checkout, SaaS Subscriptions, and Route Transfers.</li>
                <li>Customer printing revenue and {{ $brandName ?? "EazyPrynt" }} SaaS revenue remain strictly separated.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
