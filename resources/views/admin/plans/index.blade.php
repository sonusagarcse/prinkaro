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
                    <h5 class="fw-bold mb-1">{{ $plan->name }}</h5>
                    <p class="text-muted small mb-3">{{ $plan->description }}</p>
                    <div class="mb-2"><label class="form-label small">Monthly Price (₹)</label><input type="number" step="0.01" name="price_monthly" class="form-control form-control-sm" value="{{ $plan->price_monthly }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Devices</label><input type="number" name="max_devices" class="form-control form-control-sm" value="{{ $plan->max_devices }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Printers</label><input type="number" name="max_printers" class="form-control form-control-sm" value="{{ $plan->max_printers }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Storage (MB)</label><input type="number" name="max_storage_mb" class="form-control form-control-sm" value="{{ $plan->max_storage_mb }}"></div>
                    <div class="mb-3"><label class="form-label small">Max Monthly Orders</label><input type="number" name="max_monthly_orders" class="form-control form-control-sm" value="{{ $plan->max_monthly_orders }}"></div>
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100">Update Plan</button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
