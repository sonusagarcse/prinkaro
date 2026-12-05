@extends('layouts.admin')

@section('title', 'Financial & Merchant Management – Super Admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">SaaS Financial &amp; Merchant Onboarding</h4>
        <p class="text-muted small mb-0">{{ $brandName ?? "EazyPrynt" }} SaaS revenue is strictly separated from Shop printing settlements</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="glass-card p-3"><div class="text-muted small">SaaS Subscription Revenue</div><div class="fs-4 fw-bold text-primary">₹{{ number_format($saasRevenuePaise / 100, 2) }}</div></div></div>
    <div class="col-md-4"><div class="glass-card p-3"><div class="text-muted small">Active Paid Shops</div><div class="fs-4 fw-bold text-success">{{ $activePaidShops }}</div></div></div>
    <div class="col-md-4"><div class="glass-card p-3"><div class="text-muted small">Shop Printing Gross Volume</div><div class="fs-4 fw-bold">₹{{ number_format($printingGrossPaise / 100, 2) }}</div></div></div>
</div>

<div class="glass-card p-4 mb-4">
    <h5 class="fw-bold mb-3">Merchant Linked Accounts (Razorpay Route)</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead><tr><th>Shop</th><th>Business / PAN</th><th>Bank (Last 4)</th><th>Linked Account ID</th><th>KYC Status</th><th class="text-end">Approve / Update</th></tr></thead>
            <tbody>
                @forelse($merchants as $m)
                    <tr>
                        <td class="fw-semibold">{{ $m->shop?->name }}</td>
                        <td>{{ $m->business_name }}<div class="text-muted">{{ $m->pan_masked }}</div></td>
                        <td>****{{ $m->bank_account_last4 }} ({{ $m->ifsc_code }})</td>
                        <td><code>{{ $m->provider_account_id ?? '-' }}</code></td>
                        <td><span class="badge {{ $m->kyc_status === 'active' ? 'bg-success' : 'bg-warning text-dark' }}">{{ $m->kyc_status }}</span></td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.merchants.status', $m) }}" class="d-inline-flex gap-1">
                                @csrf
                                <input type="text" name="provider_account_id" class="form-control form-control-sm" style="width: 130px;" placeholder="acc_..." value="{{ $m->provider_account_id }}">
                                <select name="kyc_status" class="form-select form-select-sm" style="width: auto;">
                                    <option value="active" @selected($m->kyc_status === 'active')>Active</option>
                                    <option value="verification_in_progress" @selected($m->kyc_status === 'verification_in_progress')>Verifying</option>
                                    <option value="rejected" @selected($m->kyc_status === 'rejected')>Rejected</option>
                                    <option value="suspended" @selected($m->kyc_status === 'suspended')>Suspended</option>
                                </select>
                                <button type="submit" class="btn btn-pk-primary btn-sm">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No merchant onboarding submissions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $merchants->links() }}</div>
</div>
@endsection
