@extends('layouts.admin')

@section('title', $user->name . ' – Pending Onboarding Details')

@section('content')
@php
    $digits = preg_replace('/\D+/', '', (string) ($user->phone ?? ''));
    $waDigits = strlen($digits) === 10 ? ('91' . $digits) : $digits;
@endphp
<div class="container-fluid px-2 px-lg-3 py-2" style="max-width: 980px;">
    <div class="glass-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">PENDING SHOP ONBOARDING</span>
                    <span class="badge {{ $user->is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                        {{ $user->is_active ? 'ACTIVE ACCOUNT' : 'SUSPENDED' }}
                    </span>
                </div>
                <h4 class="fw-bold mb-1 text-dark">#{{ $user->id }} &mdash; {{ $user->name }}</h4>
                <div class="text-muted small">Registered on {{ $user->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST ({{ $user->created_at?->diffForHumans() }})</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @if(!empty($digits))
                    <a href="tel:{{ $user->phone }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                        <i class="bi bi-telephone me-1"></i>Call
                    </a>
                    <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm rounded-pill px-3">
                        <i class="bi bi-whatsapp me-1"></i>WhatsApp
                    </a>
                @endif
                <a href="{{ route('admin.shops.index', ['plan_filter' => 'pending_onboarding']) }}" class="btn btn-light border btn-sm rounded-pill px-3">
                    <i class="bi bi-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="glass-card p-4 h-100">
                <h6 class="fw-bold mb-3"><i class="bi bi-person-badge text-primary me-2"></i>Registered User Details</h6>
                <div class="d-grid gap-2 small mb-4">
                    <div class="d-flex justify-content-between gap-3">
                        <span class="text-muted">Full Name</span>
                        <strong class="text-dark">{{ $user->name }}</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <span class="text-muted">Email Address</span>
                        <strong class="text-dark text-break">{{ $user->email }}</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <span class="text-muted">Mobile Number</span>
                        <strong class="text-dark">{{ $user->phone ?: 'Not provided' }}</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <span class="text-muted">Last Login</span>
                        <strong class="text-dark">{{ $user->last_login_at ? $user->last_login_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') . ' IST' : 'Never logged in again' }}</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <span class="text-muted">Onboarding Status</span>
                        <span class="text-warning-emphasis fw-semibold">Shop details not submitted yet</span>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.shops.pending-users.reset-password', $user) }}" class="pt-3 border-top row g-2 align-items-end">
                    @csrf
                    <div class="col-sm-8">
                        <label class="form-label small fw-semibold">Set / Reset Login Password</label>
                        <input type="text" name="new_password" class="form-control form-control-sm" placeholder="Enter new password (min 8 chars)" minlength="8" required>
                    </div>
                    <div class="col-sm-4">
                        <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill w-100" data-loading-text="Updating...">Update Password</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="glass-card p-4 h-100 d-flex flex-column justify-content-between gap-3">
                <div>
                    <h6 class="fw-bold mb-2"><i class="bi bi-shield-check text-primary me-2"></i>Account Controls</h6>
                    <p class="small text-muted mb-3">
                        If the user forgot their password while setting up their shop, set a temporary password on the left so they can sign in and finish onboarding.
                    </p>
                    <form method="POST" action="{{ route('admin.shops.pending-users.toggle', $user) }}" class="mb-2">
                        @csrf
                        <button type="submit" class="btn btn-sm rounded-pill w-100 {{ $user->is_active ? 'btn-outline-warning' : 'btn-success' }}">
                            {{ $user->is_active ? 'Suspend Account' : 'Activate Account' }}
                        </button>
                    </form>
                </div>

                <div class="pt-3 border-top">
                    <form method="POST" action="{{ route('admin.shops.pending-users.destroy', $user) }}"
                          onsubmit="return confirm('Permanently delete incomplete registration {{ addslashes($user->name) }}?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill w-100">
                            <i class="bi bi-trash me-1"></i>Delete Incomplete Registration
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
