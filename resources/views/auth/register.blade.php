@extends('layouts.public')

@section('title', 'Register – ' . ($brandName ?? 'EazyPrynt') . '')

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
                                <div class="col-md-6">
                                    <label for="name" class="form-label small fw-semibold">Full Name</label>
                                    <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="phone" class="form-label small fw-semibold">Mobile Number</label>
                                    <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone') }}">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required>
                            </div>
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label for="password" class="form-label small fw-semibold">Password</label>
                                    <input type="password" class="form-control" id="password" name="password" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="password_confirmation" class="form-label small fw-semibold">Confirm Password</label>
                                    <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required>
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
