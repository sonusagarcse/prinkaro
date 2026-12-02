@extends('layouts.admin')

@section('title', 'Merchant KYC Details – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Merchant KYC &amp; Onboarding Verification</h4>
        <p class="text-muted small mb-0">Inspect PAN, Bank, IFSC, Business documents, and Razorpay Route Linked Accounts</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Total Submissions</div><div class="fs-4 fw-bold">{{ $counts['all'] }}</div></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Pending / Verifying</div><div class="fs-4 fw-bold text-warning">{{ $counts['pending'] }}</div></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Active Approved</div><div class="fs-4 fw-bold text-success">{{ $counts['active'] }}</div></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Rejected / Suspended</div><div class="fs-4 fw-bold text-danger">{{ $counts['rejected'] }}</div></div></div>
</div>

<div class="glass-card p-4">
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search business, owner, mobile, acc_..." value="{{ $search }}">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All KYC Statuses</option>
                <option value="onboarding_pending" @selected($status === 'onboarding_pending')>Onboarding Pending</option>
                <option value="kyc_pending" @selected($status === 'kyc_pending')>KYC Pending</option>
                <option value="verification_in_progress" @selected($status === 'verification_in_progress')>Verification In Progress</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="rejected" @selected($status === 'rejected')>Rejected</option>
                <option value="suspended" @selected($status === 'suspended')>Suspended</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-pk-primary btn-sm w-100">Filter</button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead>
                <tr>
                    <th>Shop &amp; Owner</th>
                    <th>Business / Type</th>
                    <th>PAN &amp; Bank</th>
                    <th>Linked Account</th>
                    <th>KYC Status</th>
                    <th class="text-end">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($accounts as $acc)
                <tr>
                    <td>
                        <div class="fw-semibold">{{ $acc->shop?->name }}</div>
                        <div class="text-muted">{{ $acc->owner_name }} &bull; {{ $acc->mobile }}</div>
                    </td>
                    <td>
                        <div>{{ $acc->business_name }}</div>
                        <div class="text-muted">{{ ucfirst($acc->business_type) }}</div>
                    </td>
                    <td>
                        <div>PAN: <code>{{ $acc->pan_masked }}</code></div>
                        <div class="text-muted">A/C ****{{ $acc->bank_account_last4 }} ({{ $acc->ifsc_code }})</div>
                    </td>
                    <td><code>{{ $acc->provider_account_id ?? 'Not Assigned' }}</code></td>
                    <td>
                        <span class="badge {{ $acc->kyc_status === 'active' ? 'bg-success' : (in_array($acc->kyc_status, ['rejected', 'suspended']) ? 'bg-danger' : 'bg-warning text-dark') }}">
                            {{ str_replace('_', ' ', ucfirst($acc->kyc_status)) }}
                        </span>
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.kyc.show', $acc) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                            Inspect KYC
                        </a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No merchant KYC records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $accounts->links() }}</div>
</div>
@endsection
