@extends('layouts.app')

@section('title', 'Shop Setup – ' . ($brandName ?? 'EazyPrynt'))

@push('styles')
<style>
    .ob-wrap {
        max-width: 780px;
        margin: 0 auto;
    }
    .ob-steps {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: #ffffff;
        border: 1px solid #dbe6f7;
        border-radius: 999px;
        padding: 6px 14px;
        font-size: 0.8rem;
        font-weight: 600;
    }
    .ob-step-done {
        color: #0B3B8C;
    }
    .ob-step-active {
        color: #FF6A00;
        font-weight: 700;
    }
    .ob-card {
        background: #ffffff;
        border: 1px solid #dbe6f7;
        border-radius: 18px;
        box-shadow: 0 12px 34px -18px rgba(11, 59, 140, 0.14);
    }
    .ob-url-preview {
        background: #F8FAFF;
        border: 1px dashed #93b4eb;
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 0.84rem;
        color: #1F2937;
    }
    .ob-url-preview code {
        color: #0B3B8C;
        font-weight: 700;
        background: transparent;
    }
    .ob-group-title {
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #6b7280;
        margin-bottom: 12px;
    }
    .ob-input {
        border: 1px solid #cbd8ee;
        border-radius: 10px;
        padding: 0.6rem 0.85rem;
        font-size: 0.93rem;
        color: #1F2937;
        background-color: #ffffff;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .ob-input:focus {
        border-color: #1976FF;
        box-shadow: 0 0 0 3px rgba(25, 118, 255, 0.12);
    }
    .ob-submit {
        background: #FF6A00;
        border: 0;
        color: #ffffff;
        font-weight: 700;
        border-radius: 10px;
        padding: 0.72rem 1.65rem;
        transition: background-color 0.18s ease, transform 0.18s ease;
    }
    .ob-submit:hover {
        background: #e55f00;
        color: #ffffff;
        transform: translateY(-1px);
    }
</style>
@endpush

@section('content')
<div class="container py-4 py-md-5">
    <div class="ob-wrap">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 mb-4">
            <div>
                <h2 class="fw-bold mb-1" style="color: #0B3B8C; letter-spacing: -0.02em;">Set up your print shop</h2>
                <p class="text-muted small mb-0">Enter your counter details once to generate your customer QR link.</p>
            </div>
            <div class="ob-steps">
                <span class="ob-step-done"><i class="bi bi-check-circle-fill me-1"></i>Account</span>
                <span class="text-muted">/</span>
                <span class="ob-step-active">2. Shop Profile</span>
                <span class="text-muted">/</span>
                <span class="text-muted">QR Portal</span>
            </div>
        </div>

        <div class="ob-card p-4 p-md-5">
            @if($errors->any())
                <div class="alert alert-danger small rounded-3 mb-4">
                    <ul class="mb-0 ps-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('shop.onboarding.store') }}">
                @csrf

                <div class="ob-url-preview d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-qr-code text-primary"></i>
                        <span class="text-muted">Your customer portal link:</span>
                    </div>
                    <code id="shopUrlSlugPreview">{{ url('/shop') }}/<span id="slugPart">your-shop-name</span></code>
                </div>

                <div class="ob-group-title">Shop Details</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="name" class="form-label small fw-semibold">Shop Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Imamganj Digital Cafe" required>
                    </div>
                    <div class="col-md-6">
                        <label for="mobile" class="form-label small fw-semibold">Shop Mobile Number <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="mobile" name="mobile" value="{{ old('mobile', auth()->user()->phone) }}" placeholder="10-digit mobile" required>
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold">Shop Email <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="email" class="form-control ob-input" id="email" name="email" value="{{ old('email', auth()->user()->email) }}" placeholder="shop@example.com">
                    </div>
                    <div class="col-md-6">
                        <label for="gst_number" class="form-label small fw-semibold">GST Number <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" class="form-control ob-input" id="gst_number" name="gst_number" value="{{ old('gst_number') }}" placeholder="15-character GSTIN">
                    </div>
                </div>

                <hr class="my-4" style="border-color: #e6eefc;">

                <div class="ob-group-title">Counter Address</div>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="address" class="form-label small fw-semibold">Street Address <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="address" name="address" value="{{ old('address') }}" placeholder="Shop No, Building, Main Road" required>
                    </div>
                    <div class="col-md-6">
                        <label for="city" class="form-label small fw-semibold">City / Town <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="city" name="city" value="{{ old('city') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="district" class="form-label small fw-semibold">District <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="district" name="district" value="{{ old('district') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="state" class="form-label small fw-semibold">State <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="state" name="state" value="{{ old('state') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="pin_code" class="form-label small fw-semibold">PIN Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control ob-input" id="pin_code" name="pin_code" value="{{ old('pin_code') }}" placeholder="6-digit PIN" required>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-top d-flex flex-column flex-sm-row justify-content-between align-items-center gap-3">
                    <span class="small text-muted">Editable anytime from Shop Settings.</span>
                    <button type="submit" class="btn ob-submit w-100 w-sm-auto">
                        Create Shop &amp; Generate QR <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const nameInput = document.getElementById('name');
        const slugPart = document.getElementById('slugPart');
        if (!nameInput || !slugPart) return;
        const updateSlug = () => {
            const raw = (nameInput.value || '').trim().toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
            slugPart.textContent = raw || 'your-shop-name';
        };
        nameInput.addEventListener('input', updateSlug);
        updateSlug();
    })();
</script>
@endpush
