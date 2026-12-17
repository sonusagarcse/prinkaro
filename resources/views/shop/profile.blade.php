@extends('layouts.shop')

@section('title', 'Shop Profile & Settings – ' . $shop->name)

@push('styles')
<style>
    .shop-content {
        background:
            radial-gradient(circle at 10% 8%, rgba(99, 102, 241, 0.14), transparent 36%),
            radial-gradient(circle at 90% 14%, rgba(0, 191, 165, 0.13), transparent 34%),
            radial-gradient(circle at 50% 88%, rgba(59, 130, 246, 0.08), transparent 42%),
            #eef2f9 !important;
    }
    .glass-surface {
        background: rgba(255, 255, 255, 0.74);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.88);
        border-radius: 20px;
        box-shadow: 0 8px 30px rgba(15, 23, 42, 0.06);
    }
    .glass-subtile {
        background: rgba(255, 255, 255, 0.62);
        border: 1px solid rgba(148, 163, 184, 0.22);
        border-radius: 16px;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .glass-subtile:hover {
        border-color: rgba(63, 81, 181, 0.32);
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .glass-nav-pill {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.9);
        border-radius: 999px;
        padding: 0.38rem 0.9rem;
        font-size: 0.8rem;
        font-weight: 600;
        color: #334155;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        transition: all 0.15s ease;
    }
    .glass-nav-pill:hover {
        background: #ffffff;
        color: #3f51b5;
        box-shadow: 0 4px 12px rgba(63, 81, 181, 0.12);
    }
    .glass-section-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }
    .glass-surface .form-control,
    .glass-surface .form-select {
        background-color: rgba(255, 255, 255, 0.86);
        border-color: rgba(148, 163, 184, 0.35);
        border-radius: 10px;
    }
    .glass-surface .form-control:focus,
    .glass-surface .form-select:focus {
        background-color: #ffffff;
        border-color: #3f51b5;
        box-shadow: 0 0 0 0.2rem rgba(63, 81, 181, 0.14);
    }
</style>
@endpush

@section('content')
@php
    $settings = $shop->settings;
    $schedule = $shop->getScheduleSettings();
    $isClosedNow = $shop->isCurrentlyClosed();
    $onlineOn = (bool) ($settings?->online_payment_enabled ?? true);
    $cashOn = (bool) ($settings?->cash_payment_enabled ?? false);
    $voiceOn = (bool) ($settings?->payment_voice_alert_enabled ?? true);
    $tz = $settings?->timezone ?? 'Asia/Kolkata';
@endphp

<div class="container py-2" style="max-width: 1120px;">
    <!-- Top Glass Header & Section Quick Jump -->
    <div class="glass-surface p-4 mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h4 class="fw-bold mb-1 text-dark">Shop Profile &amp; Settings</h4>
                <p class="text-muted small mb-0">Manage your shop details, printing defaults, working hours, payment methods, and account security from one clean workspace.</p>
            </div>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-light border rounded-pill btn-sm px-3 align-self-start align-self-md-center">
                <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top border-light">
            <a href="#business-details" class="glass-nav-pill"><i class="bi bi-shop text-primary"></i>Business Details</a>
            <a href="#printing-rules" class="glass-nav-pill"><i class="bi bi-sliders text-info"></i>Printing &amp; Timing</a>
            <a href="#payment-settings" class="glass-nav-pill"><i class="bi bi-wallet2 text-success"></i>Payments &amp; Soundbox</a>
            <a href="#security-password" class="glass-nav-pill"><i class="bi bi-shield-lock text-warning"></i>Reset Password</a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger small rounded-4 shadow-sm border-0">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Form 1: Business Details + Printing Defaults + Open/Close Timing -->
    <form method="POST" action="{{ route('shop.profile.update') }}" class="mb-4">
        @csrf
        @method('PUT')

        <!-- Card 1: Business & Location Details -->
        <div class="glass-surface p-4 mb-4" id="business-details">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="glass-section-icon bg-primary-subtle text-primary"><i class="bi bi-shop"></i></div>
                <div>
                    <h5 class="fw-bold mb-0">Business &amp; Location Details</h5>
                    <div class="small text-muted">Displayed on invoices, customer receipts, and QR portal.</div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Shop Name</label>
                    <input type="text" class="form-control" name="name" value="{{ old('name', $shop->name) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Mobile</label>
                    <input type="text" class="form-control" name="mobile" value="{{ old('mobile', $shop->mobile) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Email <span class="badge bg-secondary-subtle text-secondary ms-1">Locked</span></label>
                    <input type="email" class="form-control bg-light" value="{{ $shop->email }}" readonly disabled>
                    <div class="form-text text-muted">Email is locked and cannot be changed.</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label small fw-semibold">Address</label>
                    <input type="text" class="form-control" name="address" value="{{ old('address', $shop->address) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">GST Number <span class="text-muted fw-normal">(Optional)</span></label>
                    <input type="text" class="form-control" name="gst_number" value="{{ old('gst_number', $shop->gst_number) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">City</label>
                    <input type="text" class="form-control" name="city" value="{{ old('city', $shop->city) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">District</label>
                    <input type="text" class="form-control" name="district" value="{{ old('district', $shop->district) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">State</label>
                    <input type="text" class="form-control" name="state" value="{{ old('state', $shop->state) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">PIN Code</label>
                    <input type="text" class="form-control" name="pin_code" value="{{ old('pin_code', $shop->pin_code) }}" required>
                </div>
            </div>
        </div>

        <!-- Card 2: Printing Defaults & Shop Timing -->
        <div class="glass-surface p-4" id="printing-rules">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="glass-section-icon bg-info-subtle text-info"><i class="bi bi-sliders"></i></div>
                <div>
                    <h5 class="fw-bold mb-0">Printing Limits &amp; Order Defaults</h5>
                    <div class="small text-muted">Upload caps, taxes, and automatic print agent triggers.</div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Max File Size (MB)</label>
                    <input type="number" class="form-control" name="max_file_size_mb" value="{{ old('max_file_size_mb', $settings?->max_file_size_mb ?? 25) }}" min="1" max="100" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Min Order Amount (₹)</label>
                    <input type="number" step="0.01" class="form-control" name="minimum_order_amount" value="{{ old('minimum_order_amount', $settings?->minimum_order_amount ?? 0) }}" min="0" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tax Percentage (%)</label>
                    <input type="number" step="0.01" class="form-control" name="tax_percentage" value="{{ old('tax_percentage', $settings?->tax_percentage ?? 0) }}" min="0" max="50" required>
                </div>
                <div class="col-md-6">
                    <div class="glass-subtile p-3 d-flex justify-content-between align-items-center">
                        <label class="form-check-label small fw-semibold mb-0" for="autoApprove">Auto-approve paid print jobs</label>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="auto_approve_jobs" value="1" id="autoApprove" @checked(old('auto_approve_jobs', $settings?->auto_approve_jobs ?? true))>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="glass-subtile p-3 d-flex justify-content-between align-items-center">
                        <label class="form-check-label small fw-semibold mb-0" for="autoPrint">Enable automatic printing via Print Agent</label>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="auto_print_enabled" value="1" id="autoPrint" @checked(old('auto_print_enabled', $settings?->auto_print_enabled ?? true))>
                        </div>
                    </div>
                </div>
            </div>

            <hr class="my-4 opacity-25">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="glass-section-icon bg-primary-subtle text-primary"><i class="bi bi-clock"></i></div>
                    <div>
                        <h5 class="fw-bold mb-0">Shop Open &amp; Close Timing (QR Portal)</h5>
                        <p class="small text-muted mb-0">Show a Closed Shop screen automatically outside working hours (IST).</p>
                    </div>
                </div>
                <span class="badge rounded-pill px-3 py-2 {{ !$schedule['schedule_enabled'] ? 'bg-secondary-subtle text-secondary' : ($isClosedNow ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success') }}">
                    {{ !$schedule['schedule_enabled'] ? 'Always Open' : ($isClosedNow ? 'Closed Now' : 'Open Now') }}
                </span>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="glass-subtile p-3 d-flex justify-content-between align-items-center">
                        <label class="form-check-label small fw-semibold mb-0" for="scheduleEnabled">Enforce Shop Open / Close Timing on QR Scan</label>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="schedule_enabled" value="1" id="scheduleEnabled" @checked(old('schedule_enabled', $schedule['schedule_enabled']))>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="glass-subtile p-3 d-flex justify-content-between align-items-center">
                        <label class="form-check-label small fw-semibold mb-0" for="sundayOpen">
                            Open on Sundays <span class="text-muted fw-normal">(OFF = Closed all day Sunday)</span>
                        </label>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="sunday_open" value="1" id="sundayOpen" @checked(old('sunday_open', $schedule['sunday_open']))>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Opening Time</label>
                    <input type="time" class="form-control" name="open_time" value="{{ old('open_time', $schedule['open_time']) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Closing Time</label>
                    <input type="time" class="form-control" name="close_time" value="{{ old('close_time', $schedule['close_time']) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Closed Notice Message</label>
                    <input type="text" class="form-control" name="closed_note" value="{{ old('closed_note', $schedule['closed_note']) }}" placeholder="Please visit again during our working hours.">
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-pk-primary rounded-pill px-4 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Save Changes
                </button>
            </div>
        </div>
    </form>

    <!-- Form 2: Payment & Checkout Settings (Moved / Integrated right inside Shop Settings) -->
    <form method="POST" action="{{ route('shop.payment-settings.update') }}" class="glass-surface p-4 mb-4" id="payment-settings">
        @csrf
        @method('PUT')

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex align-items-center gap-3">
                <div class="glass-section-icon bg-success-subtle text-success"><i class="bi bi-wallet2"></i></div>
                <div>
                    <h5 class="fw-bold mb-0">Payment &amp; Checkout Settings</h5>
                    <div class="small text-muted">Choose customer payment options, soundbox voice alerts, and shop timezone.</div>
                </div>
            </div>
            <div>
                @if($onlineOn && $cashOn)
                    <span class="badge rounded-pill bg-success px-3 py-2">Active Mode: Online + Cash</span>
                @elseif($onlineOn)
                    <span class="badge rounded-pill bg-primary px-3 py-2">Active Mode: Online Only</span>
                @elseif($cashOn)
                    <span class="badge rounded-pill bg-warning text-dark px-3 py-2">Active Mode: Cash Only</span>
                @else
                    <span class="badge rounded-pill bg-danger px-3 py-2">Checkout Disabled</span>
                @endif
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="glass-subtile p-3 h-100 d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="fw-bold d-flex align-items-center gap-2">
                            <i class="bi bi-credit-card-2-front text-primary"></i>
                            <span>Online Payment (UPI / Gateway)</span>
                        </div>
                        <div class="small text-muted mt-1">
                            Customers pay online and verified print jobs queue automatically.
                        </div>
                    </div>
                    <div class="form-check form-switch fs-4 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="onlineSwitch" name="online_payment_enabled" value="1" @checked($onlineOn)>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="glass-subtile p-3 h-100 d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="fw-bold d-flex align-items-center gap-2">
                            <i class="bi bi-cash-stack text-success"></i>
                            <span>Cash Payment at Counter</span>
                        </div>
                        <div class="small text-muted mt-1">
                            Generates a Print Code (e.g. <code>PK-729184</code>); prints after you approve.
                        </div>
                    </div>
                    <div class="form-check form-switch fs-4 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="cashSwitch" name="cash_payment_enabled" value="1" @checked($cashOn)>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="glass-subtile p-3 h-100 d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="fw-bold d-flex align-items-center gap-2">
                            <i class="bi bi-volume-up-fill text-primary"></i>
                            <span>Payment Voice Alert (Speaker Soundbox)</span>
                        </div>
                        <div class="small text-muted mt-1">
                            Hindi voice announcement on online payments &amp; incoming cash orders.
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="window.printkaroSpeakPayment && window.printkaroSpeakPayment(5, @js($shop->name), true, 'online')">
                                <i class="bi bi-play-circle me-1"></i> Test Online Alert
                            </button>
                            <button type="button" class="btn btn-outline-warning btn-sm rounded-pill px-3" onclick="window.printkaroSpeakPayment && window.printkaroSpeakPayment(10, @js($shop->name), true, 'cash')">
                                <i class="bi bi-play-circle me-1"></i> Test Cash Alert
                            </button>
                        </div>
                    </div>
                    <div class="form-check form-switch fs-4 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="voiceSwitch" name="payment_voice_alert_enabled" value="1" @checked($voiceOn)>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="glass-subtile p-3 h-100">
                    <label class="form-label fw-semibold small">Shop Timezone</label>
                    <select name="timezone" class="form-select">
                        @foreach($timezones as $tzKey => $tzLabel)
                            <option value="{{ $tzKey }}" @selected($tz === $tzKey)>{{ $tzLabel }}</option>
                        @endforeach
                    </select>
                    <div class="form-text small">Used for Today's Revenue Ledger.</div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-pk-primary rounded-pill px-4 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i> Save Payment Settings
            </button>
        </div>
    </form>

    <!-- Section 3: Reset Password (Email OTP Verification) -->
    <div class="glass-surface p-4" id="security-password">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div class="d-flex align-items-center gap-3">
                <div class="glass-section-icon bg-warning-subtle text-warning"><i class="bi bi-shield-lock"></i></div>
                <div>
                    <h5 class="fw-bold mb-0">Reset Password (Email OTP Verification)</h5>
                    <div class="text-muted small">
                        @if($shopEmail !== '')
                            OTP will be sent to your shop email ID: <strong>{{ $shopEmail }}</strong>
                        @else
                            <span class="text-danger">No valid shop email ID found.</span>
                        @endif
                    </div>
                </div>
            </div>
            <button type="button"
                    id="sendShopPasswordOtpBtn"
                    class="btn btn-outline-primary rounded-pill btn-sm fw-semibold px-3"
                    onclick="sendShopPasswordOtp()"
                    @disabled($shopEmail === '')>
                Send OTP to Shop Email
            </button>
        </div>

        <div id="shopPasswordOtpAlert" class="alert {{ $otpVerified ? 'alert-success' : 'd-none' }} rounded-3 py-2 px-3 small mb-3" role="alert">
            @if($otpVerified)
                OTP verified! Now enter your new password below.
            @endif
        </div>

        <div id="shopOtpVerifyStep" class="{{ $otpVerified ? 'd-none' : '' }}">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Email Verification OTP</label>
                    <input type="text"
                           id="shopPasswordOtpInput"
                           class="form-control"
                           maxlength="6"
                           inputmode="numeric"
                           pattern="[0-9]{6}"
                           placeholder="Enter 6-digit OTP"
                           value="{{ old('otp') }}"
                           @disabled($shopEmail === '')>
                </div>
                <div class="col-md-4">
                    <button type="button"
                            id="verifyShopPasswordOtpBtn"
                            class="btn btn-primary rounded-pill fw-semibold px-4"
                            onclick="verifyShopPasswordOtp()"
                            @disabled($shopEmail === '')>
                        Verify OTP
                    </button>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('shop.profile.password.update') }}" id="shopNewPasswordStep" class="{{ $otpVerified ? '' : 'd-none' }}">
            @csrf
            @method('PUT')
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">New Password</label>
                    <input type="password"
                           class="form-control"
                           name="password"
                           minlength="8"
                           placeholder="Minimum 8 characters"
                           required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Confirm New Password</label>
                    <input type="password"
                           class="form-control"
                           name="password_confirmation"
                           minlength="8"
                           placeholder="Re-enter new password"
                           required>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3">
                <button type="submit" class="btn btn-pk-primary rounded-pill px-4 fw-semibold">
                    Update Password
                </button>
            </div>
        </form>
    </div>
</div>

<script>
async function sendShopPasswordOtp() {
    const btn = document.getElementById('sendShopPasswordOtpBtn');
    const alertBox = document.getElementById('shopPasswordOtpAlert');
    const verifyStep = document.getElementById('shopOtpVerifyStep');
    const passwordStep = document.getElementById('shopNewPasswordStep');
    const otpInput = document.getElementById('shopPasswordOtpInput');
    const originalText = btn.innerText;

    btn.disabled = true;
    btn.innerText = 'Sending OTP...';
    alertBox.className = 'alert d-none py-2 px-3 small mb-3';
    alertBox.textContent = '';

    try {
        const res = await fetch(@json(route('shop.profile.password.send-otp')), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token()),
            },
            body: JSON.stringify({}),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(data.message || 'Unable to send OTP.');
        }

        verifyStep.classList.remove('d-none');
        passwordStep.classList.add('d-none');
        if (otpInput) {
            otpInput.value = '';
            otpInput.focus();
        }

        alertBox.className = 'alert alert-success rounded-3 py-2 px-3 small mb-3';
        alertBox.textContent = data.message || 'OTP sent successfully.';
    } catch (err) {
        alertBox.className = 'alert alert-danger rounded-3 py-2 px-3 small mb-3';
        alertBox.textContent = err.message || 'Failed to send OTP.';
    } finally {
        btn.disabled = false;
        btn.innerText = originalText;
    }
}

async function verifyShopPasswordOtp() {
    const btn = document.getElementById('verifyShopPasswordOtpBtn');
    const alertBox = document.getElementById('shopPasswordOtpAlert');
    const otpInput = document.getElementById('shopPasswordOtpInput');
    const verifyStep = document.getElementById('shopOtpVerifyStep');
    const passwordStep = document.getElementById('shopNewPasswordStep');
    const otp = (otpInput?.value || '').trim();

    if (!/^\d{6}$/.test(otp)) {
        alertBox.className = 'alert alert-danger rounded-3 py-2 px-3 small mb-3';
        alertBox.textContent = 'Please enter a valid 6-digit OTP.';
        return;
    }

    const originalText = btn.innerText;
    btn.disabled = true;
    btn.innerText = 'Verifying...';
    alertBox.className = 'alert d-none py-2 px-3 small mb-3';
    alertBox.textContent = '';

    try {
        const res = await fetch(@json(route('shop.profile.password.verify-otp')), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token()),
            },
            body: JSON.stringify({ otp }),
        });

        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(data.message || 'Invalid verification OTP.');
        }

        verifyStep.classList.add('d-none');
        passwordStep.classList.remove('d-none');
        alertBox.className = 'alert alert-success rounded-3 py-2 px-3 small mb-3';
        alertBox.textContent = data.message || 'OTP verified! Now enter your new password below.';
    } catch (err) {
        alertBox.className = 'alert alert-danger rounded-3 py-2 px-3 small mb-3';
        alertBox.textContent = err.message || 'OTP verification failed.';
    } finally {
        btn.disabled = false;
        btn.innerText = originalText;
    }
}
</script>
@endsection
