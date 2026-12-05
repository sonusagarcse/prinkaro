@extends('layouts.shop')

@section('title', 'Smart Duplex Management')
@section('page_title', 'Smart Duplex Printing')

@section('content')
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card card-pk p-3 h-100 border-start border-4 border-success">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small fw-semibold text-uppercase">Automatic Duplex Printers</span>
                <span class="badge bg-success">{{ $autoDuplexPrinters->count() }}</span>
            </div>
            <div class="small text-muted">Hardware duplexer supported natively by printer driver.</div>
            <ul class="list-unstyled mt-2 mb-0 small">
                @forelse($autoDuplexPrinters as $p)
                    <li class="py-1 border-top"><i class="bi bi-check-circle-fill text-success me-1"></i>{{ $p->name }}</li>
                @empty
                    <li class="text-muted fst-italic">No automatic duplex printers detected.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card card-pk p-3 h-100 border-start border-4 border-primary">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small fw-semibold text-uppercase">Manual Duplex Printers</span>
                <span class="badge bg-primary">{{ $manualDuplexPrinters->count() }}</span>
            </div>
            <div class="small text-muted">Two-pass odd/even engine with operator paper reinsertion.</div>
            <ul class="list-unstyled mt-2 mb-0 small">
                @forelse($manualDuplexPrinters as $p)
                    @php $cal = $p->duplexProfile?->calibration_status ?? 'not_calibrated'; @endphp
                    <li class="py-1 border-top d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-arrow-repeat text-primary me-1"></i>{{ $p->name }}</span>
                        <span class="badge {{ $cal === 'calibration_successful' ? 'bg-success' : ($cal === 'calibration_failed' ? 'bg-danger' : 'bg-warning text-dark') }}">
                            {{ str_replace('_', ' ', ucfirst($cal)) }}
                        </span>
                    </li>
                @empty
                    <li class="text-muted fst-italic">No manual duplex printers configured.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card card-pk p-3 h-100 border-start border-4 border-secondary">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small fw-semibold text-uppercase">Single-Side Only Printers</span>
                <span class="badge bg-secondary">{{ $singleSidePrinters->count() }}</span>
            </div>
            <div class="small text-muted">Accepts single-sided jobs unless Manual Duplex is enabled &amp; calibrated.</div>
            <ul class="list-unstyled mt-2 mb-0 small">
                @forelse($singleSidePrinters as $p)
                    <li class="py-1 border-top"><i class="bi bi-file-earmark text-secondary me-1"></i>{{ $p->name }}</li>
                @empty
                    <li class="text-muted fst-italic">No single-side-only printers.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

@if($pendingDuplexJobs->isNotEmpty() || $failedDuplexJobs->isNotEmpty())
<div class="row g-3 mb-4">
    @if($pendingDuplexJobs->isNotEmpty())
    <div class="col-lg-6">
        <div class="card card-pk p-3 h-100">
            <h6 class="fw-bold mb-3"><i class="bi bi-hourglass-split text-warning me-1"></i>Pending Manual Duplex Jobs ({{ $pendingDuplexJobs->count() }})</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Order / Doc</th><th>Printer</th><th>Pages</th><th>Stage</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($pendingDuplexJobs as $dj)
                        <tr>
                            <td>
                                <div class="fw-semibold small">{{ $dj->printJob?->order?->order_number ?? $dj->printJob?->job_uid }}</div>
                                <div class="text-muted small">{{ $dj->printJob?->document?->original_name }}</div>
                            </td>
                            <td class="small">{{ $dj->printer?->name }}</td>
                            <td class="small">{{ $dj->total_pages }}p / {{ $dj->total_sheets }}s</td>
                            <td><span class="badge bg-info text-dark">{{ $dj->current_stage }}</span></td>
                            <td>
                                <form method="POST" action="{{ route('shop.duplex.jobs.cancel', $dj) }}" onsubmit="return confirm('Cancel this duplex job?')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">Cancel</button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    @if($failedDuplexJobs->isNotEmpty())
    <div class="col-lg-6">
        <div class="card card-pk p-3 h-100 border border-danger-subtle">
            <h6 class="fw-bold text-danger mb-3"><i class="bi bi-exclamation-triangle-fill me-1"></i>Failed / Review Duplex Jobs ({{ $failedDuplexJobs->count() }})</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Order</th><th>Pass Status</th><th>Error</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($failedDuplexJobs as $dj)
                        <tr>
                            <td class="small fw-semibold">{{ $dj->printJob?->order?->order_number ?? $dj->printJob?->job_uid }}</td>
                            <td class="small">P1: <strong>{{ $dj->first_pass_status }}</strong> | P2: <strong>{{ $dj->second_pass_status }}</strong></td>
                            <td class="small text-danger">{{ $dj->logs?->last()?->error_message ?? 'Second pass failed' }}</td>
                            <td>
                                @if($dj->first_pass_status === 'FIRST_PASS_SUBMITTED' || $dj->first_pass_status === 'COMPLETED')
                                <form method="POST" action="{{ route('shop.duplex.jobs.retry-pass2', $dj) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-warning">Retry Pass 2 Only</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
</div>
@endif

<div class="card card-pk p-4 mb-4">
    <h5 class="fw-bold mb-1">Printer Manual Duplex Profiles &amp; Calibration</h5>
    <p class="text-muted small mb-3">Configure paper reinsertion orientation per printer and run operator-verified calibration before enabling Manual Duplex for customers.</p>

    @forelse($printers as $printer)
        @php
            $profile = $printer->duplexProfile;
            $isAuto = (bool) ($printer->capabilities?->supports_duplex);
            $calStatus = $profile?->calibration_status ?? 'not_calibrated';
        @endphp
        <div class="border rounded-3 p-3 mb-3 bg-light-subtle">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0">{{ $printer->name }}</h6>
                    <small class="text-muted">Driver: {{ $printer->driver_name ?: 'Standard' }} |
                        @if($isAuto)
                            <span class="text-success fw-semibold">Hardware Auto-Duplex Capable</span>
                        @else
                            <span class="text-secondary">Single-Side Hardware</span>
                        @endif
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge {{ $calStatus === 'calibration_successful' ? 'bg-success' : ($calStatus === 'calibration_failed' ? 'bg-danger' : ($calStatus === 'calibration_pending' ? 'bg-info text-dark' : 'bg-secondary')) }}">
                        Calibration: {{ str_replace('_', ' ', ucfirst($calStatus)) }}
                    </span>
                    <a href="{{ route('shop.duplex.calibration-pdf', $printer) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-file-earmark-pdf me-1"></i>Download Calibration PDF
                    </a>
                </div>
            </div>

            <form method="POST" action="{{ route('shop.duplex.profile.save', $printer) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Duplex Mode</label>
                    <select name="duplex_mode" class="form-select form-select-sm">
                        <option value="disabled" @selected(($profile?->duplex_mode ?? ($isAuto ? 'auto_duplex' : 'disabled')) === 'disabled')>Single-Side Only</option>
                        <option value="auto_duplex" @selected(($profile?->duplex_mode ?? ($isAuto ? 'auto_duplex' : 'disabled')) === 'auto_duplex')>Automatic Duplex</option>
                        <option value="manual_duplex" @selected(($profile?->duplex_mode ?? '') === 'manual_duplex')>Manual Duplex (2-Pass)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Reinsert Side</label>
                    <select name="feed_orientation" class="form-select form-select-sm">
                        <option value="face_down" @selected(($profile?->feed_orientation ?? 'face_down') === 'face_down')>Face Down</option>
                        <option value="face_up" @selected(($profile?->feed_orientation ?? '') === 'face_up')>Face Up</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Feed Edge</label>
                    <select name="feed_edge" class="form-select form-select-sm">
                        <option value="top_edge_first" @selected(($profile?->feed_edge ?? 'top_edge_first') === 'top_edge_first')>Top Edge First</option>
                        <option value="bottom_edge_first" @selected(($profile?->feed_edge ?? '') === 'bottom_edge_first')>Bottom Edge First</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Binding Edge</label>
                    <select name="binding_edge" class="form-select form-select-sm">
                        <option value="long_edge" @selected(($profile?->binding_edge ?? 'long_edge') === 'long_edge')>Long Edge</option>
                        <option value="short_edge" @selected(($profile?->binding_edge ?? '') === 'short_edge')>Short Edge</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Even Page Order</label>
                    <select name="even_page_order" class="form-select form-select-sm">
                        <option value="normal" @selected(($profile?->even_page_order ?? 'normal') === 'normal')>Normal (2, 4, 6)</option>
                        <option value="reverse" @selected(($profile?->even_page_order ?? '') === 'reverse')>Reverse (6, 4, 2)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Orientation / Paper</label>
                    <div class="input-group input-group-sm">
                        <select name="paper_orientation" class="form-select">
                            <option value="portrait" @selected(($profile?->paper_orientation ?? 'portrait') === 'portrait')>Portrait</option>
                            <option value="landscape" @selected(($profile?->paper_orientation ?? '') === 'landscape')>Landscape</option>
                        </select>
                        <input type="text" name="paper_size" class="form-control" value="{{ $profile?->paper_size ?? 'A4' }}" maxlength="16" placeholder="A4">
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Input Tray</label>
                    <input type="text" name="input_tray" class="form-control form-control-sm" value="{{ $profile?->input_tray ?? 'Auto Select' }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Manual Fee (Rs)</label>
                    <input type="number" step="0.5" min="0" name="manual_handling_charge" class="form-control form-control-sm" value="{{ $profile?->manual_handling_charge ?? 0 }}">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Operator Reinsertion Instructions</label>
                    <input type="text" name="reinsertion_instructions" class="form-control form-control-sm" value="{{ $profile?->reinsertion_instructions }}" placeholder="Leave blank to auto-generate from feed settings">
                </div>
                <div class="col-md-3 d-flex align-items-center justify-content-between gap-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="manual_duplex_enabled" value="1" id="mde_{{ $printer->id }}" @checked((bool) ($profile?->manual_duplex_enabled))>
                        <label class="form-check-label small" for="mde_{{ $printer->id }}">Enable Manual</label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Save Profile</button>
                </div>
            </form>

            <form method="POST" action="{{ route('shop.duplex.calibration.verify', $printer) }}" class="mt-3 pt-2 border-top d-flex flex-wrap align-items-center gap-2">
                @csrf
                <span class="small fw-semibold text-muted me-1">Verify Calibration Output:</span>
                <input type="text" name="calibration_notes" class="form-control form-control-sm w-auto flex-grow-1" placeholder="Optional inspection note (e.g., Page 2 aligned with Page 1)" value="{{ $profile?->calibration_notes }}">
                <button type="submit" name="outcome" value="success" class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1"></i>Mark Calibration Successful</button>
                <button type="submit" name="outcome" value="failed" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Mark Failed</button>
            </form>
        </div>
    @empty
        <div class="alert alert-info mb-0">No printers synced yet. Connect {{ $brandName ?? "EazyPrynt" }} Agent to sync printers first.</div>
    @endforelse
</div>

<div class="card card-pk p-4">
    <h5 class="fw-bold mb-3">Duplex Job History</h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Order / Document</th>
                    <th>Printer</th>
                    <th>Type</th>
                    <th>Pages / Sheets</th>
                    <th>Pass 1</th>
                    <th>Pass 2</th>
                    <th>Stage</th>
                    <th>Updated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($historyDuplexJobs as $dj)
                <tr>
                    <td>#{{ $dj->id }}</td>
                    <td>
                        <div class="fw-semibold">{{ $dj->printJob?->order?->order_number ?? $dj->printJob?->job_uid }}</div>
                        <div class="text-muted">{{ $dj->printJob?->document?->original_name }}</div>
                    </td>
                    <td>{{ $dj->printer?->name ?? 'Unassigned' }}</td>
                    <td><span class="badge bg-light text-dark border">{{ ucfirst($dj->duplex_mode) }}</span></td>
                    <td>{{ $dj->total_pages }}p / {{ $dj->total_sheets }}s</td>
                    <td><span class="badge bg-secondary">{{ $dj->first_pass_status }}</span></td>
                    <td><span class="badge bg-secondary">{{ $dj->second_pass_status }}</span></td>
                    <td><span class="badge {{ $dj->current_stage === 'COMPLETED' ? 'bg-success' : ($dj->current_stage === 'FAILED' ? 'bg-danger' : 'bg-primary') }}">{{ $dj->current_stage }}</span></td>
                    <td>{{ $dj->updated_at?->diffForHumans() }}</td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No duplex print jobs recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
