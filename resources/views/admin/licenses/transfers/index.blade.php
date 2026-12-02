@extends('layouts.admin')

@section('title', 'License Transfer Requests – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">License Management &rarr; Transfer Requests</h4>
        <p class="text-muted small mb-0">Review device replacement requests, enforce single-device policies, and manage transfer limits</p>
    </div>
    <a href="{{ route('admin.licenses.index') }}" class="btn btn-outline-dark btn-sm">Back to Licenses</a>
</div>

<div class="glass-card p-4 mb-4">
    <h6 class="fw-bold mb-3"><i class="bi bi-sliders text-primary me-1"></i>Configurable Transfer Policies</h6>
    <form method="POST" action="{{ route('admin.licenses.transfers.policies') }}" class="row g-2 align-items-end small">
        @csrf
        <div class="col-md-2">
            <label class="form-label fw-semibold">Cooldown (Days)</label>
            <input type="number" name="transfer_cooldown_days" class="form-control form-control-sm" value="{{ $policy['cooldown_days'] }}" min="1" max="365">
        </div>
        <div class="col-md-2">
            <label class="form-label fw-semibold">Max Self-Service</label>
            <input type="number" name="transfer_max_per_window" class="form-control form-control-sm" value="{{ $policy['max_per_window'] }}" min="1" max="20">
        </div>
        <div class="col-md-2">
            <label class="form-label fw-semibold">Token TTL (Hours)</label>
            <input type="number" name="transfer_token_ttl_hours" class="form-control form-control-sm" value="{{ $policy['token_ttl_hours'] }}" min="1" max="168">
        </div>
        <div class="col-md-4 d-flex flex-column gap-1">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="transfer_emergency_bypass_limit" value="1" id="emBypass" @checked($policy['emergency_bypass_limit'])>
                <label class="form-check-label" for="emBypass">Allow Emergency Transfers Anytime</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="transfer_require_https" value="1" id="reqHttps" @checked($policy['require_https'])>
                <label class="form-check-label" for="reqHttps">Require HTTPS for Transfer Token API</label>
            </div>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-pk-primary btn-sm w-100">Save Policies</button>
        </div>
    </form>
</div>

<div class="glass-card p-4">
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                @foreach(['PENDING','UNDER_REVIEW','MORE_INFORMATION_REQUIRED','TRANSFER_PENDING_ACTIVATION','COMPLETED','REJECTED','EXPIRED','CANCELLED'] as $st)
                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead>
                <tr>
                    <th>Request ID</th>
                    <th>Shop Name</th>
                    <th>License ID</th>
                    <th>Current / Old Device</th>
                    <th>Requested Device</th>
                    <th>Reason / Type</th>
                    <th>Request Date</th>
                    <th>Status</th>
                    <th class="text-end">Admin Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transfers as $tr)
                <tr>
                    <td class="fw-semibold">
                        {{ $tr->shortCode() }}
                        @if($tr->is_emergency)<span class="badge bg-danger ms-1">EMERGENCY</span>@endif
                    </td>
                    <td>{{ $tr->shop?->name }}</td>
                    <td><code>{{ $tr->license?->license_code }}</code></td>
                    <td>{{ $tr->old_device_name_snapshot ?? '-' }}<div class="text-muted"><code>{{ $tr->old_device_uid_snapshot ?? '' }}</code></div></td>
                    <td>{{ $tr->new_device_name_snapshot ?? ($tr->requested_device_name ?? 'Any New PC') }}</td>
                    <td>{{ $tr->reasonLabel() }}<div class="text-muted">{{ $tr->typeLabel() }}</div></td>
                    <td>{{ $tr->requested_at?->format('d M Y, H:i') }}</td>
                    <td><span class="badge {{ $tr->status === 'COMPLETED' ? 'bg-success' : ($tr->status === 'REJECTED' ? 'bg-danger' : 'bg-primary') }}">{{ $tr->status }}</span></td>
                    <td class="text-end">
                        <a href="{{ route('admin.licenses.transfers.show', $tr) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">View &amp; Manage</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No license transfer requests found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $transfers->links() }}</div>
</div>
@endsection
