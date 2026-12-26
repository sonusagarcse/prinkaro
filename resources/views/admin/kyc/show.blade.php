@extends('layouts.admin')

@section('title', 'KYC Details – ' . $account->business_name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">{{ $account->business_name }}</h4>
        <p class="text-muted small mb-0">Shop: {{ $account->shop?->name }} &bull; Submitted {{ $account->created_at?->format('d M Y, h:i A') }}</p>
    </div>
    <div class="d-flex gap-2">
        @if(!$reveal)
            <a href="{{ route('admin.kyc.show', ['account' => $account, 'reveal' => 1]) }}" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-eye me-1"></i>Reveal Full PAN, Aadhaar &amp; Bank
            </a>
        @else
            <a href="{{ route('admin.kyc.show', $account) }}" class="btn btn-outline-secondary btn-sm">Mask Sensitive Fields</a>
        @endif
        <a href="{{ route('admin.kyc.index') }}" class="btn btn-outline-dark btn-sm">Back to KYC List</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="glass-card p-4 mb-4">
            <h6 class="fw-bold mb-3">Merchant &amp; KYC Particulars</h6>
            <div class="row g-3 small">
                <div class="col-md-6"><span class="text-muted d-block">Business Name</span><strong>{{ $account->business_name }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Business Type</span><strong>{{ ucfirst($account->business_type) }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Owner Name</span><strong>{{ $account->owner_name }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Mobile / Email</span><strong>{{ $account->mobile }} &bull; {{ $account->email }}</strong></div>
                <div class="col-md-6">
                    <span class="text-muted d-block">PAN Number</span>
                    <code class="fs-6">{{ $reveal && $decryptedPan ? $decryptedPan : $account->pan_masked }}</code>
                </div>
                <div class="col-md-6">
                    <span class="text-muted d-block">Aadhaar Number</span>
                    <code class="fs-6">{{ $reveal && $decryptedAadhaar ? $decryptedAadhaar : ($account->aadhaar_masked ?? 'Not Provided') }}</code>
                </div>
                <div class="col-md-6">
                    <span class="text-muted d-block">Bank Account Number</span>
                    <code class="fs-6">{{ $reveal && $decryptedBank ? $decryptedBank : '****' . $account->bank_account_last4 }}</code>
                </div>
                <div class="col-md-6"><span class="text-muted d-block">IFSC Code</span><code>{{ $account->ifsc_code }}</code></div>
                <div class="col-md-6"><span class="text-muted d-block">Beneficiary Name</span><strong>{{ $account->beneficiary_name }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Razorpay Linked Account ID</span><code>{{ $account->provider_account_id ?? 'Not Assigned' }}</code></div>
                <div class="col-md-6">
                    <span class="text-muted d-block">Commission Policy</span>
                    <strong>{{ ucfirst($account->commission_type) }} (Consent: {{ $account->merchant_consent_accepted ? 'Yes' : 'No' }})</strong>
                </div>
            </div>
        </div>

        <div class="glass-card p-4">
            <h6 class="fw-bold mb-3">Submitted KYC Documents &amp; Audit Trail</h6>
            @if(!empty($account->documents_meta))
                <ul class="list-group list-group-flush small mb-3">
                    @foreach($account->documents_meta as $docKey => $docVal)
                        <li class="list-group-item bg-transparent d-flex justify-content-between">
                            <span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', (string) $docKey)) }}</span>
                            <span class="text-muted">{{ is_array($docVal) ? json_encode($docVal) : $docVal }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="small text-muted">No extra document metadata attached.</p>
            @endif

            <h6 class="fw-bold mt-3 mb-2 small text-uppercase text-muted">Onboarding Logs</h6>
            <div class="table-responsive">
                <table class="table table-sm small mb-0">
                    <thead><tr><th>Time</th><th>Actor</th><th>Status Transition</th><th>Note</th></tr></thead>
                    <tbody>
                        @forelse($account->logs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('d M, H:i') }}</td>
                            <td>{{ $log->actor?->name ?? 'System' }}</td>
                            <td><strong>{{ str_replace('_', ' ', ucfirst((string) ($log->status ?? $log->to_status ?? '-'))) }}</strong></td>
                            <td>{{ $log->message }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-muted">No logs recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <form method="POST" action="{{ route('admin.merchants.status', $account) }}" class="glass-card p-4">
            @csrf
            <h6 class="fw-bold mb-3">Verification Decision</h6>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Current Status</label>
                <div>
                    <span class="badge {{ $account->kyc_status === 'active' ? 'bg-success' : 'bg-warning text-dark' }} fs-6">
                        {{ str_replace('_', ' ', ucfirst($account->kyc_status)) }}
                    </span>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Razorpay Linked Account ID</label>
                <input type="text" name="provider_account_id" class="form-control form-control-sm" value="{{ $account->provider_account_id }}" placeholder="acc_xxxxxxxxxxxx">
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Update KYC Status</label>
                <select name="kyc_status" class="form-select form-select-sm">
                    <option value="kyc_pending" @selected($account->kyc_status === 'kyc_pending')>KYC Pending</option>
                    <option value="verification_in_progress" @selected($account->kyc_status === 'verification_in_progress')>Verification In Progress</option>
                    <option value="active" @selected($account->kyc_status === 'active')>Active (Approve Live Routing)</option>
                    <option value="rejected" @selected($account->kyc_status === 'rejected')>Rejected</option>
                    <option value="suspended" @selected($account->kyc_status === 'suspended')>Suspended</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Rejection / Review Reason</label>
                <textarea name="rejection_reason" rows="3" class="form-control form-control-sm" placeholder="Optional note for shop owner...">{{ $account->rejection_reason }}</textarea>
            </div>
            <button type="submit" class="btn btn-pk-primary w-100">Update KYC Decision</button>
        </form>
    </div>
</div>
@endsection
