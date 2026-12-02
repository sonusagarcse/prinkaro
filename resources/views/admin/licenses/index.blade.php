@extends('layouts.admin')

@section('title', 'License Management – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">License Management</h3>
            <p class="text-muted small mb-0">Issue, renew, suspend, revoke licenses and manage registered devices</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Admin</a>
    </div>

    @if(session('issued_license_key'))
        <div class="alert alert-warning border-warning">
            <strong>New License Key (copy now — shown once):</strong>
            <code class="fs-5 ms-2">{{ session('issued_license_key') }}</code>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Issue New License</h5>
                <form method="POST" action="{{ route('admin.licenses.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Shop</label>
                        <select class="form-select" name="shop_id" required>
                            @foreach($shops as $shop)
                                <option value="{{ $shop->id }}">{{ $shop->name }} ({{ $shop->city }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Plan</label>
                        <select class="form-select" name="plan_id" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->max_devices }} Dev / {{ $plan->max_printers }} Prt)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Billing Cycle</label>
                        <select class="form-select" name="billing_cycle" required>
                            <option value="trial">Free Trial (14 Days)</option>
                            <option value="monthly" selected>Monthly (30 Days)</option>
                            <option value="quarterly">Quarterly (90 Days)</option>
                            <option value="half_yearly">Half-Yearly (180 Days)</option>
                            <option value="annual">Annual (365 Days)</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-pk-primary w-100 fw-semibold">Generate License Key</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Issued Licenses</h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Shop</th>
                                <th>Plan</th>
                                <th>Devices</th>
                                <th>Expires</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($licenses as $license)
                                <tr>
                                    <td class="fw-semibold">{{ $license->license_code }}</td>
                                    <td>{{ $license->shop?->name }}</td>
                                    <td>{{ $license->plan?->name }}</td>
                                    <td>{{ $license->devices->where('status', 'active')->count() }} / {{ $license->max_devices }}</td>
                                    <td>{{ $license->expires_at?->format('d M Y') }}</td>
                                    <td>
                                        <span class="badge {{ $license->status === 'ACTIVE' ? 'bg-success' : ($license->status === 'PENDING_ACTIVATION' ? 'bg-info' : 'bg-danger') }}">
                                            {{ $license->status }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.licenses.status', $license) }}" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $license->status === 'SUSPENDED' ? 'ACTIVE' : 'SUSPENDED' }}">
                                            <button type="submit" class="btn btn-outline-warning btn-sm">
                                                {{ $license->status === 'SUSPENDED' ? 'Reactivate' : 'Suspend' }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No licenses issued yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $licenses->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
