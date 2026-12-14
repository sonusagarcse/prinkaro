@extends('layouts.shop')

@section('title', 'Shop Profile & Settings – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Shop Profile &amp; Settings</h3>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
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

    <form method="POST" action="{{ route('shop.profile.update') }}" class="card card-pk p-4">
        @csrf
        @method('PUT')
        <h5 class="fw-bold mb-3">Business Details</h5>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Shop Name</label>
                <input type="text" class="form-control" name="name" value="{{ old('name', $shop->name) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Mobile</label>
                <input type="text" class="form-control" name="mobile" value="{{ old('mobile', $shop->mobile) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Email</label>
                <input type="email" class="form-control" name="email" value="{{ old('email', $shop->email) }}">
            </div>
            <div class="col-md-8">
                <label class="form-label fw-semibold">Address</label>
                <input type="text" class="form-control" name="address" value="{{ old('address', $shop->address) }}" required>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">GST Number</label>
                <input type="text" class="form-control" name="gst_number" value="{{ old('gst_number', $shop->gst_number) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">City</label>
                <input type="text" class="form-control" name="city" value="{{ old('city', $shop->city) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">District</label>
                <input type="text" class="form-control" name="district" value="{{ old('district', $shop->district) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">State</label>
                <input type="text" class="form-control" name="state" value="{{ old('state', $shop->state) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">PIN Code</label>
                <input type="text" class="form-control" name="pin_code" value="{{ old('pin_code', $shop->pin_code) }}" required>
            </div>
        </div>

        <h5 class="fw-bold mb-3">Printing &amp; Order Settings</h5>
        @php $settings = $shop->settings; @endphp
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Max File Size (MB)</label>
                <input type="number" class="form-control" name="max_file_size_mb" value="{{ old('max_file_size_mb', $settings?->max_file_size_mb ?? 25) }}" min="1" max="100" required>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Min Order Amount (₹)</label>
                <input type="number" step="0.01" class="form-control" name="minimum_order_amount" value="{{ old('minimum_order_amount', $settings?->minimum_order_amount ?? 0) }}" min="0" required>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Tax Percentage (%)</label>
                <input type="number" step="0.01" class="form-control" name="tax_percentage" value="{{ old('tax_percentage', $settings?->tax_percentage ?? 0) }}" min="0" max="50" required>
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" name="auto_approve_jobs" value="1" id="autoApprove" @checked(old('auto_approve_jobs', $settings?->auto_approve_jobs ?? true))>
                    <label class="form-check-label" for="autoApprove">Auto-approve paid print jobs</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" name="auto_print_enabled" value="1" id="autoPrint" @checked(old('auto_print_enabled', $settings?->auto_print_enabled ?? true))>
                    <label class="form-check-label" for="autoPrint">Enable automatic printing via Print Agent</label>
                </div>
            </div>
        </div>

        @php
            $schedule = $shop->getScheduleSettings();
            $isClosedNow = $shop->isCurrentlyClosed();
        @endphp
        <hr class="my-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="bi bi-clock text-primary me-2"></i>Shop Open &amp; Close Timing (QR Portal)</h5>
                <p class="small text-muted mb-0">Display a Closed Shop page automatically when customers scan your QR outside working hours (IST).</p>
            </div>
            <span class="badge {{ !$schedule['schedule_enabled'] ? 'bg-secondary' : ($isClosedNow ? 'bg-danger' : 'bg-success') }}">
                {{ !$schedule['schedule_enabled'] ? 'Always Open' : ($isClosedNow ? 'Closed Now' : 'Open Now') }}
            </span>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="schedule_enabled" value="1" id="scheduleEnabled" @checked(old('schedule_enabled', $schedule['schedule_enabled']))>
                    <label class="form-check-label fw-semibold" for="scheduleEnabled">Enforce Shop Open / Close Timing on QR Scan</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="sunday_open" value="1" id="sundayOpen" @checked(old('sunday_open', $schedule['sunday_open']))>
                    <label class="form-check-label fw-semibold" for="sundayOpen">
                        Open on Sundays <span class="text-muted small fw-normal">(Turn OFF to close shop all day Sunday)</span>
                    </label>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Opening Time</label>
                <input type="time" class="form-control" name="open_time" value="{{ old('open_time', $schedule['open_time']) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Closing Time</label>
                <input type="time" class="form-control" name="close_time" value="{{ old('close_time', $schedule['close_time']) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Closed Notice Message</label>
                <input type="text" class="form-control" name="closed_note" value="{{ old('closed_note', $schedule['closed_note']) }}" placeholder="Please visit again during our working hours.">
            </div>
        </div>

        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-pk-primary px-4 fw-semibold">Save Changes</button>
        </div>
    </form>
</div>
@endsection
