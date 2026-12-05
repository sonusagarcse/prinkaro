@extends('layouts.shop')

@section('title', 'Transfer License – ' . $shop->name)
@section('page_title', 'License Transfer & Device Migration')

@section('content')
<div class="container py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-0">My License &rarr; Transfer License</h4>
            <p class="text-muted small mb-0">Move your {{ $brandName ?? "EazyPrynt" }} license to a replacement Windows computer without purchasing a new license.</p>
        </div>
        <a href="{{ route('shop.license.index') }}" class="btn btn-outline-secondary btn-sm">Back to License</a>
    </div>

    @if(!$license)
        <div class="card card-pk p-4"><p class="mb-0 text-muted">No license found for this shop.</p></div>
    @else
        <div class="card card-pk p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h6 class="fw-bold mb-0">Current License &amp; Device Summary</h6>
                @if(!$activeRequest && !$license->isExpired() && $license->status !== 'REVOKED')
                    <button class="btn btn-pk-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#transferFormWrap">
                        <i class="bi bi-arrow-left-right me-1"></i>Request Device Transfer
                    </button>
                @endif
            </div>
            <div class="row g-3 small">
                <div class="col-md-3"><span class="text-muted d-block">Current License ID</span><strong>{{ $license->license_code }}</strong></div>
                <div class="col-md-3"><span class="text-muted d-block">Current Device Name</span><strong>{{ $currentDevice?->device_name ?? 'None Activated' }}</strong></div>
                <div class="col-md-3"><span class="text-muted d-block">Current Device ID</span><code>{{ $currentDevice?->device_uid ?? '-' }}</code></div>
                <div class="col-md-3"><span class="text-muted d-block">Activation Date</span><strong>{{ $currentDevice?->activated_at?->format('d M Y, h:i A') ?? '-' }}</strong></div>
                <div class="col-md-3"><span class="text-muted d-block">License Expiry Date</span><strong>{{ $license->expires_at?->format('d M Y') ?? '-' }}</strong> <span class="text-muted">(Unchanged on transfer)</span></div>
                <div class="col-md-3"><span class="text-muted d-block">Current License Status</span><span class="badge bg-primary">{{ $license->status }}</span></div>
                <div class="col-md-3"><span class="text-muted d-block">Last Verification</span><strong>{{ $currentDevice?->last_seen_at?->diffForHumans() ?? 'Never' }}</strong></div>
                <div class="col-md-3">
                    <span class="text-muted d-block">Previous Transfer / Eligibility</span>
                    <strong>{{ $eligibility['last_transfer_at']?->format('d M Y') ?? 'None' }}</strong>
                    <div class="text-muted">{{ $eligibility['remaining_self_service'] }}/{{ $eligibility['max_per_window'] }} left ({{ $eligibility['cooldown_days'] }}d policy)</div>
                </div>
            </div>
        </div>

        @if($activeRequest)
            <div class="card card-pk p-4 mb-4 border-start border-4 border-info">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="fw-bold mb-0">Active Transfer Request: {{ $activeRequest->shortCode() }}</h6>
                    <span class="badge bg-info text-dark">{{ $activeRequest->status }}</span>
                </div>
                <p class="small text-muted mb-2">
                    Type: <strong>{{ $activeRequest->typeLabel() }}</strong> &bull; Reason: <strong>{{ $activeRequest->reasonLabel() }}</strong>
                </p>
                @if($activeRequest->status === 'PENDING' || $activeRequest->status === 'UNDER_REVIEW')
                    <div class="alert alert-light border small mb-0">
                        Your request is awaiting Super Admin review. Your existing device remains authorized until approval.
                    </div>
                @elseif($activeRequest->status === 'TRANSFER_PENDING_ACTIVATION')
                    @if(session('shop_transfer_token'))
                        <div class="alert alert-success border-2 border-success mb-3">
                            <div class="fw-bold mb-1"><i class="bi bi-key-fill me-1"></i>Your Single-Use Transfer Token (Copy Now — Shown Once):</div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <code class="fs-5 user-select-all bg-white px-2 py-1 rounded border" id="shopTransferTok">{{ session('shop_transfer_token') }}</code>
                                <button type="button" class="btn btn-sm btn-outline-success" onclick="navigator.clipboard.writeText(document.getElementById('shopTransferTok').textContent)">Copy Token</button>
                            </div>
                            <div class="small mt-2">Open <strong>{{ $brandName ?? "EazyPrynt" }} Agent</strong> on your new Windows PC &rarr; <strong>License &amp; Settings</strong> &rarr; paste this token in <strong>License Key</strong> &rarr; click <strong>Activate License</strong>.</div>
                        </div>
                    @endif
                    <div class="alert alert-warning small mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <strong>Approved &amp; Awaiting New Device Activation:</strong> Old device authorization has been revoked. Generate your single-use Transfer Token here and activate on your new Windows PC before {{ $activeRequest->authorization_expires_at?->format('d M Y, h:i A') }}. License expiry ({{ $license->expires_at?->format('d M Y') }}) remains unchanged.
                        </div>
                        <form method="POST" action="{{ route('shop.license.transfer.generate-token', $activeRequest) }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-pk-primary btn-sm text-nowrap">
                                <i class="bi bi-key-fill me-1"></i>{{ session('shop_transfer_token') ? 'Regenerate Token' : 'Generate Transfer Token' }}
                            </button>
                        </form>
                    </div>
                @elseif($activeRequest->status === 'MORE_INFORMATION_REQUIRED')
                    <div class="alert alert-warning small mb-3">
                        <strong>Admin Requested More Information:</strong> {{ $activeRequest->info_request_note }}
                    </div>
                    <form method="POST" action="{{ route('shop.license.transfer.reply', $activeRequest) }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-md-8">
                            <input type="text" name="additional_notes" class="form-control form-control-sm" placeholder="Provide additional explanation..." required>
                        </div>
                        <div class="col-md-2">
                            <input type="file" name="supporting_document" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-pk-primary btn-sm w-100">Send Reply</button>
                        </div>
                    </form>
                @endif
            </div>
        @else
            <div class="collapse {{ $errors->any() ? 'show' : '' }} mb-4" id="transferFormWrap">
                <form method="POST" action="{{ route('shop.license.transfer.store') }}" enctype="multipart/form-data" class="card card-pk p-4">
                    @csrf
                    <input type="hidden" name="license_id" value="{{ $license->id }}">
                    <h6 class="fw-bold mb-3">Submit Device Transfer Request</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Reason for Transfer <span class="text-danger">*</span></label>
                            <select name="reason" class="form-select form-select-sm" required>
                                @foreach($reasons as $val => $label)
                                    <option value="{{ $val }}" @selected(old('reason') === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Transfer Type <span class="text-danger">*</span></label>
                            <select name="transfer_type" class="form-select form-select-sm" required>
                                @foreach($types as $val => $label)
                                    <option value="{{ $val }}" @selected(old('transfer_type') === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">New Device Name (Optional)</label>
                            <input type="text" name="requested_device_name" class="form-control form-control-sm" value="{{ old('requested_device_name') }}" placeholder="e.g. COUNTER-PC-2">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Supporting Document / Evidence (Optional, PDF/Image)</label>
                            <input type="file" name="supporting_document" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Additional Explanation (Optional)</label>
                            <textarea name="additional_notes" rows="3" class="form-control form-control-sm" placeholder="Describe hardware damage, replacement, or Windows reinstall details...">{{ old('additional_notes') }}</textarea>
                        </div>
                    </div>
                    <div class="mt-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-pk-primary btn-sm px-4">Submit Transfer Request</button>
                    </div>
                </form>
            </div>
        @endif

        <div class="card card-pk p-4">
            <h6 class="fw-bold mb-3">Transfer History</h6>
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead>
                        <tr>
                            <th>Request ID</th>
                            <th>Previous Device</th>
                            <th>New Device</th>
                            <th>Reason</th>
                            <th>Requested</th>
                            <th>Completed</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($history as $item)
                            <tr>
                                <td class="fw-semibold">{{ $item->shortCode() }}</td>
                                <td>{{ $item->old_device_name_snapshot ?? '-' }}<div class="text-muted"><code>{{ $item->old_device_uid_snapshot ?? '' }}</code></div></td>
                                <td>{{ $item->new_device_name_snapshot ?? ($item->requested_device_name ?? '-') }}<div class="text-muted"><code>{{ $item->new_device_uid_snapshot ?? '' }}</code></div></td>
                                <td>{{ $item->reasonLabel() }}<div class="text-muted">{{ $item->typeLabel() }}</div></td>
                                <td>{{ $item->requested_at?->format('d M Y, h:i A') }}</td>
                                <td>{{ $item->completed_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                <td>
                                    <span class="badge {{ $item->status === 'COMPLETED' ? 'bg-success' : ($item->status === 'REJECTED' ? 'bg-danger' : 'bg-primary') }}">{{ $item->status }}</span>
                                    @if($item->rejection_reason)
                                        <div class="text-danger mt-1">{{ $item->rejection_reason }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No transfer requests submitted yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
