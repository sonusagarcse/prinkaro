@extends('layouts.public')

@section('title', 'Register – ' . ($brandName ?? 'EazyPrynt') . '')
@section('canonical', route('register'))
@section('meta_description', 'Register your print shop or customer account on ' . ($brandName ?? 'EazyPrynt') . ' — QR print ordering & online printing platform for local print pickup in India.')
@section('meta_keywords', 'EazyPrynt register, EazyPrynt for print shops, QR code print ordering software registration')

@push('styles')
<style>
    .terms-check-wrap .terms-check-input {
        width: 19px;
        height: 19px;
        min-width: 19px;
        border-radius: 6px;
        border: 1.5px solid #cbd5e1;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .terms-check-wrap .terms-check-input:checked {
        background-color: var(--brand-blue, #1976FF);
        border-color: var(--brand-blue, #1976FF);
        box-shadow: 0 3px 10px rgba(25, 118, 255, 0.25);
    }
    .terms-check-wrap .terms-check-input:focus {
        border-color: var(--brand-blue, #1976FF);
        box-shadow: 0 0 0 0.2rem rgba(25, 118, 255, 0.18);
    }
    .terms-check-wrap label {
        cursor: pointer;
        user-select: none;
        line-height: 1.4;
    }
    .terms-link {
        color: var(--brand-blue, #1976FF);
    }
    .terms-link:hover {
        color: var(--brand-primary-blue, #0B3B8C);
        text-decoration: underline !important;
    }
</style>
@endpush

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="stone-card overflow-hidden">
                <div class="row g-0">
                    <div class="col-lg-5 dark-panel border-0 rounded-0 p-4 p-lg-5 d-flex flex-column justify-content-between">
                        <div>
                            <span class="badge mb-3" style="background: rgba(225, 29, 72, 0.22); color: #fda4af;">START IN 2 MINUTES</span>
                            <h3 class="fw-bold mb-3">Automate Your Print Counter Today</h3>
                            <p class="small text-white-50 mb-4">
                                Create your Shop Owner account to get your unique counter QR code and Windows Print Agent license.
                            </p>
                        </div>
                        <div class="small text-white-50">
                            Already have an account?
                            <a href="{{ !empty($selectedPlan) ? route('login', ['plan' => $selectedPlan['slug'], 'cycle' => $selectedPlan['cycle']]) : route('login') }}" class="text-white fw-semibold">Sign in here</a>.
                        </div>
                    </div>

                    <div class="col-lg-7 p-4 p-lg-5 bg-white">
                        <h3 class="fw-bold mb-1">Create {{ $brandName ?? "EazyPrynt" }} Account</h3>
                        <p class="text-muted small mb-4">Register as a Cyber Cafe Shop Owner or Customer</p>

                        @if(!empty($selectedPlan))
                            <div class="alert alert-primary border-0 small d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <div>
                                    <i class="bi bi-bag-check-fill me-1"></i>
                                    <strong>Selected Plan:</strong> {{ $selectedPlan['name'] }} ({{ $selectedPlan['cycle_label'] }} &mdash; ₹{{ number_format((float) $selectedPlan['price'], 0) }})
                                </div>
                                <span class="badge bg-primary">Checkout Next</span>
                            </div>
                        @endif

                        @if($errors->any())
                            <div class="alert alert-danger small">
                                <ul class="mb-0 ps-3">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('register.submit') }}">
                            @csrf
                            @if(!empty($selectedPlan))
                                <input type="hidden" name="plan" value="{{ $selectedPlan['slug'] }}">
                                <input type="hidden" name="cycle" value="{{ $selectedPlan['cycle'] }}">
                            @endif
                            <div class="mb-3">
                                <label for="account_type" class="form-label small fw-semibold">Account Type</label>
                                @php $defaultType = old('account_type', !empty($selectedPlan) ? 'shop_owner' : 'shop_owner'); @endphp
                                <select class="form-select" id="account_type" name="account_type" required>
                                    <option value="shop_owner" @selected($defaultType === 'shop_owner')>Shop Owner (Cyber Cafe / Print Shop)</option>
                                    <option value="customer" @selected($defaultType === 'customer')>Customer</option>
                                </select>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-5">
                                    <label for="name" class="form-label small fw-semibold">Full Name</label>
                                    <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" required>
                                </div>
                                <div class="col-md-7">
                                    <label for="phone" class="form-label small fw-semibold">Mobile Number</label>
                                    @php
                                        $countryCodes = [
                                            '+91' => '🇮🇳 +91',
                                            '+1' => '🇺🇸 +1',
                                            '+44' => '🇬🇧 +44',
                                            '+971' => '🇦🇪 +971',
                                            '+966' => '🇸🇦 +966',
                                            '+974' => '🇶🇦 +974',
                                            '+65' => '🇸🇬 +65',
                                            '+60' => '🇲🇾 +60',
                                            '+61' => '🇦🇺 +61',
                                            '+977' => '🇳🇵 +977',
                                            '+880' => '🇧🇩 +880',
                                            '+94' => '🇱🇰 +94',
                                            '+49' => '🇩🇪 +49',
                                            '+33' => '🇫🇷 +33',
                                            '+81' => '🇯🇵 +81',
                                        ];
                                        $selectedCode = old('country_code', '+91');
                                    @endphp
                                    <div class="input-group">
                                        <select class="form-select flex-grow-0 px-2" id="country_code" name="country_code" aria-label="Country code" style="width: 96px;">
                                            @foreach($countryCodes as $code => $label)
                                                <option value="{{ $code }}" @selected($selectedCode === $code)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <input type="tel" class="form-control" id="phone" name="phone" inputmode="numeric" maxlength="15" placeholder="Mobile number" value="{{ old('phone') }}">
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="password" class="form-label small fw-semibold">Password</label>
                                    <input type="password" class="form-control" id="password" name="password" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="password_confirmation" class="form-label small fw-semibold">Confirm Password</label>
                                    <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required>
                                </div>
                            </div>
                            <div class="mb-4">
                                <div class="form-check terms-check-wrap d-flex align-items-center gap-2 ps-0">
                                    <input
                                        class="form-check-input terms-check-input m-0 @error('terms') is-invalid @enderror"
                                        type="checkbox"
                                        id="terms"
                                        name="terms"
                                        value="1"
                                        @checked(old('terms'))
                                        required
                                    >
                                    <label class="form-check-label small text-secondary mb-0" for="terms">
                                        I agree to the
                                        <a href="{{ route('terms') }}" target="_blank" rel="noopener" class="terms-link fw-medium text-decoration-none">Terms &amp; Conditions</a>
                                        and
                                        <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="terms-link fw-medium text-decoration-none">Privacy Policy</a>
                                    </label>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-rose w-100 py-2">
                                Create Account <i class="bi bi-arrow-right ms-1"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
