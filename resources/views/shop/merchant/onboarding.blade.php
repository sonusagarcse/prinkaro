@extends('layouts.shop')

@section('title', 'Merchant KYC Onboarding – ' . $shop->name)

@section('content')
@php
    $kycStatus = $account?->kyc_status ?? \App\Models\MerchantAccount::STATUS_ONBOARDING_PENDING;
    $isSubmittedPending = $account && in_array($kycStatus, [
        \App\Models\MerchantAccount::STATUS_KYC_PENDING,
        \App\Models\MerchantAccount::STATUS_VERIFICATION_IN_PROGRESS,
    ], true);
    $isApproved = $account && $kycStatus === \App\Models\MerchantAccount::STATUS_ACTIVE;
    $isRejected = $account && $kycStatus === \App\Models\MerchantAccount::STATUS_REJECTED;
    $showForm = !$account || $kycStatus === \App\Models\MerchantAccount::STATUS_ONBOARDING_PENDING || $isRejected;

    $maskMobile = static function (?string $val): string {
        $v = trim((string) $val);
        if (strlen($v) <= 4) return str_repeat('*', strlen($v));
        return str_repeat('*', strlen($v) - 4) . substr($v, -4);
    };
    $maskEmail = static function (?string $val): string {
        $v = trim((string) $val);
        if (!str_contains($v, '@')) return $v;
        [$user, $domain] = explode('@', $v, 2);
        $prefix = substr($user, 0, min(2, strlen($user)));
        return $prefix . str_repeat('*', max(3, strlen($user) - strlen($prefix))) . '@' . $domain;
    };
    $maskIfsc = static function (?string $val): string {
        $v = strtoupper(trim((string) $val));
        if (strlen($v) <= 6) return $v;
        return substr($v, 0, 4) . str_repeat('*', strlen($v) - 7) . substr($v, -3);
    };
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Razorpay Route Merchant Onboarding</h4>
        <p class="text-muted small mb-0">Link your bank account to receive direct customer printing payouts</p>
    </div>
    @if($account)
        <span class="badge {{ $isApproved ? 'bg-success' : ($isRejected ? 'bg-danger' : 'bg-warning text-dark') }} px-3 py-2 text-uppercase">
            {{ str_replace('_', ' ', $kycStatus) }}
        </span>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-8">
        @if($isSubmittedPending)
            <div class="md-card p-4 p-md-5 text-center">
                <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis" style="width: 60px; height: 60px;">
                    <i class="bi bi-hourglass-split fs-2"></i>
                </div>
                <h5 class="fw-bold mb-2">KYC Submitted — Pending Admin Approval</h5>
                <p class="text-muted small mb-3 mx-auto" style="max-width: 460px;">
                    Your business and bank details have been securely encrypted and submitted for verification. Form inputs are locked while admin reviews your application.
                </p>
                <span class="badge bg-warning text-dark px-3 py-2 text-uppercase">
                    Status: {{ str_replace('_', ' ', $kycStatus) }}
                </span>
            </div>
        @elseif($isApproved)
            <div class="md-card p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success rounded-circle p-2"><i class="bi bi-check-lg"></i></span>
                        <div>
                            <h5 class="fw-bold mb-0">KYC Verified &amp; Approved</h5>
                            <div class="text-muted small">
                                Approved {{ $account->approved_at ? 'on ' . $account->approved_at->format('d M Y, h:i A') : '' }}
                            </div>
                        </div>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">ACTIVE</span>
                </div>

                <div class="row g-3 small">
                    <div class="col-md-6">
                        <div class="text-muted">Legal Business Name</div>
                        <div class="fw-semibold">{{ $account->business_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Owner Name</div>
                        <div class="fw-semibold">{{ $account->owner_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Business Type</div>
                        <div class="fw-semibold text-capitalize">{{ str_replace('_', ' ', (string) $account->business_type) }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Beneficiary Name</div>
                        <div class="fw-semibold">{{ $account->beneficiary_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Mobile (Masked)</div>
                        <div class="fw-semibold"><code>{{ $maskMobile($account->mobile) }}</code></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Email (Masked)</div>
                        <div class="fw-semibold"><code>{{ $maskEmail($account->email) }}</code></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">PAN (Masked)</div>
                        <div class="fw-semibold"><code>{{ $account->pan_masked }}</code></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Aadhaar (Masked)</div>
                        <div class="fw-semibold"><code>{{ $account->aadhaar_masked ?? 'Not Provided' }}</code></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Bank Account</div>
                        <div class="fw-semibold"><code>****{{ $account->bank_account_last4 }}</code></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">IFSC Code (Masked)</div>
                        <div class="fw-semibold"><code>{{ $maskIfsc($account->ifsc_code) }}</code></div>
                    </div>
                </div>
            </div>
        @endif

        @if($showForm)
            @if($isRejected)
                <div class="alert alert-danger small mb-4">
                    <div class="fw-bold mb-1"><i class="bi bi-x-octagon-fill me-1"></i> KYC Application Rejected</div>
                    <div><strong>Reason:</strong> {{ $account->rejection_reason ?: 'Please review and re-submit valid business & bank details.' }}</div>
                </div>
            @endif

            <form method="POST" action="{{ route('shop.merchant.onboarding.store') }}" class="md-card p-4">
                @csrf
                <h5 class="fw-bold mb-3">{{ $isRejected ? 'Update &amp; Re-Submit Business &amp; Bank Details' : 'Business &amp; Bank Details' }}</h5>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Legal Business Name</label>
                        <input type="text" name="business_name" class="form-control form-control-sm" value="{{ old('business_name', $account?->business_name ?? $shop->name) }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Owner Name</label>
                        <input type="text" name="owner_name" class="form-control form-control-sm" value="{{ old('owner_name', $account?->owner_name ?? auth()->user()->name) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Mobile</label>
                        <input type="text" name="mobile" class="form-control form-control-sm" value="{{ old('mobile', $account?->mobile ?? $shop->mobile) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $account?->email ?? $shop->email) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Business Type</label>
                        <select name="business_type" class="form-select form-select-sm">
                            <option value="proprietorship" @selected(old('business_type', $account?->business_type) === 'proprietorship')>Proprietorship</option>
                            <option value="individual" @selected(old('business_type', $account?->business_type) === 'individual')>Individual</option>
                            <option value="partnership" @selected(old('business_type', $account?->business_type) === 'partnership')>Partnership</option>
                            <option value="llp" @selected(old('business_type', $account?->business_type) === 'llp')>LLP</option>
                            <option value="private_limited" @selected(old('business_type', $account?->business_type) === 'private_limited')>Private Limited</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">PAN Number *</label>
                        <input type="text" name="pan" class="form-control form-control-sm" placeholder="{{ $account?->pan_masked ?? 'ABCDE1234F' }}" value="{{ old('pan') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Aadhaar Number (12 Digits) *</label>
                        <input type="text" name="aadhaar" inputmode="numeric" maxlength="14" autocomplete="off" class="form-control form-control-sm" placeholder="{{ $account?->aadhaar_masked ?? '1234 5678 9012' }}" value="{{ old('aadhaar') }}" required>
                        @error('aadhaar')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bank Account Number *</label>
                        <input type="text" name="bank_account_number" class="form-control form-control-sm" placeholder="{{ $account ? '****' . $account->bank_account_last4 : 'Account Number' }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">IFSC Code *</label>
                        <input type="text" name="ifsc_code" class="form-control form-control-sm" value="{{ old('ifsc_code', $account?->ifsc_code) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Account Beneficiary Name *</label>
                        <input type="text" name="beneficiary_name" class="form-control form-control-sm" value="{{ old('beneficiary_name', $account?->beneficiary_name) }}" required>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="merchant_consent_accepted" value="1" id="consentCb" required>
                    <label class="form-check-label small" for="consentCb">
                        I authorize {{ $brandName ?? "EazyPrynt" }} &amp; Razorpay Route to onboard this shop as a Linked Account (0% default platform commission).
                    </label>
                </div>

                <button type="submit" class="btn btn-pk-primary btn-sm px-4">
                    {{ $isRejected ? 'Re-Submit KYC & Bank Details' : 'Submit KYC & Bank Details' }}
                </button>
            </form>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="md-card p-4">
            <h5 class="fw-bold mb-3">Linked Account Status</h5>
            @if($account)
                <p class="small mb-1"><strong>Status:</strong> <span class="text-uppercase fw-semibold">{{ str_replace('_', ' ', $kycStatus) }}</span></p>
                <p class="small mb-1"><strong>Provider Account:</strong> <code>{{ $account->provider_account_id ?? 'Pending Assignment' }}</code></p>
                @if($isApproved)
                    <p class="small mb-1"><strong>PAN:</strong> {{ $account->pan_masked }}</p>
                    @if($account->aadhaar_masked)
                        <p class="small mb-1"><strong>Aadhaar:</strong> {{ $account->aadhaar_masked }}</p>
                    @endif
                    <p class="small mb-1"><strong>Bank:</strong> ****{{ $account->bank_account_last4 }} ({{ $maskIfsc($account->ifsc_code) }})</p>
                @endif
                <p class="small mb-0"><strong>Commission Policy:</strong> <span class="badge bg-success-subtle text-success">{{ strtoupper($account->commission_type) }}</span></p>
            @else
                <p class="small text-muted mb-0">Complete the onboarding form to link your shop bank account.</p>
            @endif
        </div>
    </div>
</div>
@endsection
