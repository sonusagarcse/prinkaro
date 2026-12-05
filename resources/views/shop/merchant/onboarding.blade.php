@extends('layouts.shop')

@section('title', 'Merchant KYC Onboarding – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Razorpay Route Merchant Onboarding</h4>
        <p class="text-muted small mb-0">Link your bank account to receive direct customer printing payouts</p>
    </div>
    @if($account)
        <span class="badge {{ $account->kyc_status === 'active' ? 'bg-success' : 'bg-warning text-dark' }} px-3 py-2 text-uppercase">
            {{ str_replace('_', ' ', $account->kyc_status) }}
        </span>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('shop.merchant.onboarding.store') }}" class="md-card p-4">
            @csrf
            <h5 class="fw-bold mb-3">Business &amp; Bank Details</h5>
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
                        <option value="proprietorship">Proprietorship</option>
                        <option value="individual">Individual</option>
                        <option value="partnership">Partnership</option>
                        <option value="llp">LLP</option>
                        <option value="private_limited">Private Limited</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">PAN Number</label>
                    <input type="text" name="pan" class="form-control form-control-sm" placeholder="{{ $account?->pan_masked ?? 'ABCDE1234F' }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Bank Account Number</label>
                    <input type="text" name="bank_account_number" class="form-control form-control-sm" placeholder="{{ $account ? '****' . $account->bank_account_last4 : 'Account Number' }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">IFSC Code</label>
                    <input type="text" name="ifsc_code" class="form-control form-control-sm" value="{{ old('ifsc_code', $account?->ifsc_code) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Account Beneficiary Name</label>
                    <input type="text" name="beneficiary_name" class="form-control form-control-sm" value="{{ old('beneficiary_name', $account?->beneficiary_name) }}" required>
                </div>
            </div>

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="merchant_consent_accepted" value="1" id="consentCb" required>
                <label class="form-check-label small" for="consentCb">
                    I authorize {{ $brandName ?? "EazyPrynt" }} &amp; Razorpay Route to onboard this shop as a Linked Account (0% default platform commission).
                </label>
            </div>

            <button type="submit" class="btn btn-pk-primary btn-sm px-4">Submit KYC &amp; Bank Details</button>
        </form>
    </div>

    <div class="col-lg-4">
        <div class="md-card p-4">
            <h5 class="fw-bold mb-3">Linked Account Status</h5>
            @if($account)
                <p class="small mb-1"><strong>Provider Account:</strong> <code>{{ $account->provider_account_id ?? 'Pending Assignment' }}</code></p>
                <p class="small mb-1"><strong>PAN:</strong> {{ $account->pan_masked }}</p>
                <p class="small mb-1"><strong>Bank:</strong> ****{{ $account->bank_account_last4 }} ({{ $account->ifsc_code }})</p>
                <p class="small mb-3"><strong>Commission Policy:</strong> <span class="badge bg-success-subtle text-success">{{ strtoupper($account->commission_type) }}</span></p>
            @else
                <p class="small text-muted mb-0">Complete the onboarding form to link your shop bank account.</p>
            @endif
        </div>
    </div>
</div>
@endsection
