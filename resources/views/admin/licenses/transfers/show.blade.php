@extends('layouts.admin')

@section('title', 'Inspect Transfer ' . $transfer->shortCode())

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Transfer Request {{ $transfer->shortCode() }}</h4>
        <p class="text-muted small mb-0">Shop: {{ $transfer->shop?->name }} &bull; License: {{ $transfer->license?->license_code }}</p>
    </div>
    <a href="{{ route('admin.licenses.transfers.index') }}" class="btn btn-outline-dark btn-sm">Back to Transfer Requests</a>
</div>

@if(session('transfer_auth_token'))
    <div class="alert alert-warning border-2 border-warning">
        <div class="fw-bold"><i class="bi bi-key-fill me-1"></i>Single-Use Transfer Authorization Token (Copy Now — Shown Once):</div>
        <code class="fs-5 user-select-all">{{ session('transfer_auth_token') }}</code>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="glass-card p-4 mb-4">
            <h6 class="fw-bold mb-3">Request &amp; License Particulars</h6>
            <div class="row g-3 small">
                <div class="col-md-6"><span class="text-muted d-block">Status</span><span class="badge bg-primary">{{ $transfer->status }}</span> @if($transfer->is_emergency)<span class="badge bg-danger">EMERGENCY</span>@endif</div>
                <div class="col-md-6"><span class="text-muted d-block">License Expiry (Preserved)</span><strong>{{ $transfer->license?->expires_at?->format('d M Y') }}</strong> ({{ $transfer->license?->status }})</div>
                <div class="col-md-6"><span class="text-muted d-block">Previous Device</span><strong>{{ $transfer->old_device_name_snapshot ?? '-' }}</strong><div class="text-muted"><code>{{ $transfer->old_device_uid_snapshot ?? '' }}</code></div></div>
                <div class="col-md-6"><span class="text-muted d-block">New / Requested Device</span><strong>{{ $transfer->new_device_name_snapshot ?? ($transfer->requested_device_name ?? 'Pending') }}</strong><div class="text-muted"><code>{{ $transfer->new_device_uid_snapshot ?? '' }}</code></div></div>
                <div class="col-md-6"><span class="text-muted d-block">Transfer Reason &amp; Type</span><strong>{{ $transfer->reasonLabel() }}</strong> ({{ $transfer->typeLabel() }})</div>
                <div class="col-md-6"><span class="text-muted d-block">Self-Service Eligibility</span><strong>{{ $eligibility['remaining_self_service'] }} / {{ $eligibility['max_per_window'] }}</strong> in {{ $eligibility['cooldown_days'] }}d</div>
                <div class="col-12"><span class="text-muted d-block">Additional Notes</span><div>{{ $transfer->additional_notes ?: 'None' }}</div></div>
                @if($transfer->supporting_document_path)
                    <div class="col-12">
                        <a href="{{ route('admin.licenses.transfers.document', $transfer) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-paperclip me-1"></i>Download Supporting Document
                        </a>
                    </div>
                @endif
            </div>
        </div>

        <div class="glass-card p-4">
            <h6 class="fw-bold mb-3">Previous Transfer History for This License</h6>
            <div class="table-responsive">
                <table class="table table-sm small mb-0">
                    <thead><tr><th>ID</th><th>Old &rarr; New</th><th>Reason</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        @forelse($previousTransfers as $prev)
                        <tr>
                            <td>{{ $prev->shortCode() }}</td>
                            <td>{{ $prev->old_device_name_snapshot ?? '-' }} &rarr; {{ $prev->new_device_name_snapshot ?? '-' }}</td>
                            <td>{{ $prev->reasonLabel() }}</td>
                            <td><span class="badge bg-secondary">{{ $prev->status }}</span></td>
                            <td>{{ $prev->requested_at?->format('d M Y') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-muted">No previous transfers for this license.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5 d-grid gap-3 align-content-start">
        @if(in_array($transfer->status, ['PENDING', 'UNDER_REVIEW', 'MORE_INFORMATION_REQUIRED']))
            <form method="POST" action="{{ route('admin.licenses.transfers.approve', $transfer) }}" class="glass-card p-4">
                @csrf
                <h6 class="fw-bold text-success mb-2">Approve &amp; Revoke Old Device</h6>
                <p class="small text-muted">Atomically revokes old device authorization and issues a single-use Transfer Token.</p>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Approval Note (Mandatory for Emergency / Override / Suspended)</label>
                    <textarea name="approval_note" rows="2" class="form-control form-control-sm" placeholder="Reason or verification note..."></textarea>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="admin_override" value="1" id="admOv">
                    <label class="form-check-label small" for="admOv">Admin Policy Override</label>
                </div>
                <button type="submit" class="btn btn-success btn-sm w-100">Approve Transfer</button>
            </form>

            <form method="POST" action="{{ route('admin.licenses.transfers.request-info', $transfer) }}" class="glass-card p-4">
                @csrf
                <h6 class="fw-bold text-info mb-2">Request More Information</h6>
                <input type="text" name="info_request_note" class="form-control form-control-sm mb-2" placeholder="What details or document are needed?" required>
                <button type="submit" class="btn btn-outline-info btn-sm w-100">Request Information</button>
            </form>

            <form method="POST" action="{{ route('admin.licenses.transfers.reject', $transfer) }}" class="glass-card p-4">
                @csrf
                <h6 class="fw-bold text-danger mb-2">Reject Transfer Request</h6>
                <textarea name="rejection_reason" rows="2" class="form-control form-control-sm mb-2" placeholder="Mandatory rejection reason..." required></textarea>
                <button type="submit" class="btn btn-danger btn-sm w-100">Reject Request</button>
            </form>
        @endif

        @if($transfer->oldDevice && $transfer->oldDevice->status === 'active')
            <form method="POST" action="{{ route('admin.licenses.transfers.deactivate-old', $transfer) }}" class="glass-card p-3">
                @csrf
                <button type="submit" class="btn btn-outline-danger btn-sm w-100">Deactivate Old Device Immediately</button>
            </form>
        @endif

        @if(in_array($transfer->status, ['TRANSFER_PENDING_ACTIVATION', 'EXPIRED']) || $transfer->failed_activation_count > 0)
            <form method="POST" action="{{ route('admin.licenses.transfers.reissue-token', $transfer) }}" class="glass-card p-4">
                @csrf
                <h6 class="fw-bold text-warning mb-2">Recovery: Reissue Transfer Token</h6>
                <p class="small text-muted mb-2">Failed attempts: {{ $transfer->failed_activation_count }} @if($transfer->last_activation_error)({{ $transfer->last_activation_error }})@endif</p>
                <input type="text" name="recovery_note" class="form-control form-control-sm mb-2" placeholder="Recovery reason (required)..." required>
                <button type="submit" class="btn btn-warning btn-sm w-100">Reissue Single-Use Token</button>
            </form>
        @endif
    </div>
</div>
@endsection
