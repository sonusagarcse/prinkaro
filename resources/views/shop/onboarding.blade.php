@extends('layouts.app')

@section('title', 'Register Your Cyber Cafe – ' . ($brandName ?? 'EazyPrynt') . '')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card card-pk p-4 p-md-5">
                <div class="mb-4">
                    <span class="badge bg-primary mb-2">Shop Onboarding</span>
                    <h3 class="fw-bold mb-1">Register Your Cyber Cafe / Print Shop</h3>
                    <p class="text-muted small mb-0">Set up your shop profile to get your unique QR code and start accepting automated print orders.</p>
                </div>

                @if($errors->any())
                    <div class="alert alert-danger small">
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('shop.onboarding.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label fw-semibold">Shop Name</label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Imamganj Digital Cafe" required>
                        </div>
                        <div class="col-md-6">
                            <label for="mobile" class="form-label fw-semibold">Shop Mobile Number</label>
                            <input type="text" class="form-control" id="mobile" name="mobile" value="{{ old('mobile', auth()->user()->phone) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label fw-semibold">Shop Email (Optional)</label>
                            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', auth()->user()->email) }}">
                        </div>
                        <div class="col-md-6">
                            <label for="gst_number" class="form-label fw-semibold">GST Number (Optional)</label>
                            <input type="text" class="form-control" id="gst_number" name="gst_number" value="{{ old('gst_number') }}">
                        </div>
                        <div class="col-12">
                            <label for="address" class="form-label fw-semibold">Street Address</label>
                            <input type="text" class="form-control" id="address" name="address" value="{{ old('address') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label for="city" class="form-label fw-semibold">City / Town</label>
                            <input type="text" class="form-control" id="city" name="city" value="{{ old('city') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label for="district" class="form-label fw-semibold">District</label>
                            <input type="text" class="form-control" id="district" name="district" value="{{ old('district') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label for="state" class="form-label fw-semibold">State</label>
                            <input type="text" class="form-control" id="state" name="state" value="{{ old('state') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label for="pin_code" class="form-label fw-semibold">PIN Code</label>
                            <input type="text" class="form-control" id="pin_code" name="pin_code" value="{{ old('pin_code') }}" required>
                        </div>
                    </div>

                    <div class="mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-pk-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i> Complete Shop Registration
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
