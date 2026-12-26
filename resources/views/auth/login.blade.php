@extends('layouts.public')

@section('title', 'Login – ' . ($brandName ?? 'EazyPrynt') . '')
@section('canonical', route('login'))
@section('meta_description', 'Sign in to your ' . ($brandName ?? 'EazyPrynt') . ' shop owner, staff, or customer account to manage QR print ordering, live print queues, and online payments.')
@section('meta_keywords', 'EazyPrynt login, EazyPrynt shop dashboard login, QR print ordering login')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="stone-card overflow-hidden">
                <div class="row g-0">
                    <div class="col-lg-5 dark-panel border-0 rounded-0 p-4 p-lg-5 d-flex flex-column justify-content-between">
                        <div>
                            <span class="badge mb-3" style="background: rgba(225, 29, 72, 0.22); color: #fda4af;">SHOP &amp; STAFF PORTAL</span>
                            <h3 class="fw-bold mb-3">Welcome back to {{ $brandName ?? "EazyPrynt" }}</h3>
                            <p class="small text-white-50 mb-4">
                                Monitor live print queues, configure smart printer routing, download your QR standee, and track daily UPI revenue.
                            </p>
                        </div>
                        <ul class="list-unstyled small text-white-50 d-grid gap-2 mb-0">
                            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Real-time Windows Print Agent sync</li>
                            <li><i class="bi bi-check-circle-fill text-success me-2"></i>0% Commission on customer prints</li>
                            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Multi-printer load balancing</li>
                        </ul>
                    </div>

                    <div class="col-lg-7 p-4 p-lg-5 bg-white">
                        <h3 class="fw-bold mb-1">Sign in to your account</h3>
                        <p class="text-muted small mb-4">Access your Super Admin, Shop Owner, or Customer dashboard</p>

                        @if(!empty($selectedPlan))
                            <div class="alert alert-primary border-0 small mb-3">
                                <i class="bi bi-bag-check-fill me-1"></i>
                                Sign in to complete checkout for <strong>{{ $selectedPlan['name'] }} ({{ $selectedPlan['cycle_label'] }} &mdash; ₹{{ number_format((float) $selectedPlan['price'], 0) }})</strong>.
                            </div>
                        @endif

                        @if($errors->any())
                            <div class="alert alert-danger small">{{ $errors->first() }}</div>
                        @endif

                        <form method="POST" action="{{ route('login.submit') }}">
                            @csrf
                            <div class="mb-3">
                                <label for="email" class="form-label small fw-semibold">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autofocus>
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label small fw-semibold">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <div class="mb-4 form-check">
                                <input type="checkbox" class="form-check-input" id="remember" name="remember" checked>
                                <label class="form-check-label small" for="remember">Keep me signed in</label>
                            </div>
                            <button type="submit" class="btn btn-rose w-100 py-2">
                                Sign In <i class="bi bi-arrow-right ms-1"></i>
                            </button>
                        </form>

                        <div class="text-center mt-4 small text-muted">
                            New Cyber Cafe? <a href="{{ !empty($selectedPlan) ? route('register', ['plan' => $selectedPlan['slug'], 'cycle' => $selectedPlan['cycle']]) : route('register') }}" class="fw-bold text-decoration-none" style="color: var(--rose-600);">Register your shop</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
