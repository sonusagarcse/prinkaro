@extends('layouts.admin')

@section('title', 'Subscription Plans – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Subscription Plans</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <div class="row g-4">
        @foreach($plans as $plan)
            <div class="col-md-4">
                <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="card card-pk p-4">
                    @csrf
                    @method('PUT')
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h5 class="fw-bold mb-0">{{ $plan->name }}</h5>
                        <div>
                            @if($plan->is_demo)
                                <span class="badge bg-info text-dark">DEMO</span>
                            @endif
                            <span class="badge {{ $plan->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">{{ $plan->description }}</p>
                    <div class="mb-2"><label class="form-label small">Monthly Price (₹)</label><input type="number" step="0.01" name="price_monthly" class="form-control form-control-sm" value="{{ $plan->price_monthly }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Devices</label><input type="number" name="max_devices" class="form-control form-control-sm" value="{{ $plan->max_devices }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Printers</label><input type="number" name="max_printers" class="form-control form-control-sm" value="{{ $plan->max_printers }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Storage (MB)</label><input type="number" name="max_storage_mb" class="form-control form-control-sm" value="{{ $plan->max_storage_mb }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Monthly Orders</label><input type="number" name="max_monthly_orders" class="form-control form-control-sm" value="{{ $plan->max_monthly_orders }}"></div>
                    <div class="mb-2"><label class="form-label small">Demo Duration (Days)</label><input type="number" min="1" max="365" name="demo_days" class="form-control form-control-sm" value="{{ $plan->demo_days ?? 14 }}"></div>
                    @php $ent = $plan->effectiveEntitlements(); @endphp
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small">Max Staff</label>
                            <input type="number" min="0" max="100" name="max_staff" class="form-control form-control-sm" value="{{ $ent['max_staff'] ?? 0 }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Max Branches</label>
                            <input type="number" min="1" max="50" name="max_branches" class="form-control form-control-sm" value="{{ $ent['max_branches'] ?? 1 }}">
                        </div>
                    </div>
                    <div class="d-grid gap-1 mb-3 small">
                        <input type="hidden" name="allow_advanced_reports" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="allow_advanced_reports" value="1" class="form-check-input me-1" {{ !empty($ent['allow_advanced_reports']) ? 'checked' : '' }}> Advanced Reports &amp; CSV
                        </label>
                        <input type="hidden" name="allow_customer_history" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="allow_customer_history" value="1" class="form-check-input me-1" {{ !empty($ent['allow_customer_history']) ? 'checked' : '' }}> Customer History
                        </label>
                        <input type="hidden" name="priority_support" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="priority_support" value="1" class="form-check-input me-1" {{ !empty($ent['priority_support']) ? 'checked' : '' }}> Priority Support
                        </label>
                    </div>
                    <div class="d-flex gap-3 mb-3 small">
                        <input type="hidden" name="is_active" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="is_active" value="1" class="form-check-input me-1" {{ $plan->is_active ? 'checked' : '' }}> Active
                        </label>
                        <input type="hidden" name="is_demo" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="is_demo" value="1" class="form-check-input me-1" {{ $plan->is_demo ? 'checked' : '' }}> Demo Plan
                        </label>
                    </div>
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100">Update Plan</button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
