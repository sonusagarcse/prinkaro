@extends('layouts.shop')

@section('title', $shop->name . ' – Shop Dashboard')

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0">Dashboard Overview</h4>
            <span class="badge bg-success-subtle text-success border border-success-subtle text-uppercase">{{ $shop->status }}</span>
        </div>
        <p class="text-muted small mb-0 mt-1">
            <i class="bi bi-geo-alt me-1"></i>{{ $shop->city }}, {{ $shop->state }}
            @if($license)
                &middot; License: <span class="badge bg-primary">{{ $license->status }}</span> (Exp: {{ $license->expires_at?->format('d M Y') }})
            @endif
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if($accessibleShops->count() > 1)
            <div class="dropdown">
                <button class="btn btn-white border btn-sm dropdown-toggle shadow-sm" data-bs-toggle="dropdown">
                    <i class="bi bi-arrow-left-right me-1"></i> Switch Shop
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach($accessibleShops as $s)
                        <li>
                            <form method="POST" action="{{ route('shop.switch', $s) }}">
                                @csrf
                                <button type="submit" class="dropdown-item {{ $s->id === $shop->id ? 'active' : '' }}">{{ $s->name }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        <a href="{{ route('shop.manual-print.create') }}" class="btn btn-pk-primary btn-sm shadow-sm">
            <i class="bi bi-plus-lg me-1"></i> New Manual Print
        </a>
    </div>
</div>

@if($license && $license->isValidForUse())
    <div class="md-card p-3 mb-4 border-start border-4 border-primary">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small text-muted fw-semibold text-uppercase">
                    Active {{ $license->type === 'trial' ? 'Demo / Trial' : ucfirst($license->type) }} Plan &bull; {{ $license->plan?->name }}
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                    <span class="small text-muted">License Key:</span>
                    @if(!empty($licenseKeyPlain))
                        <code id="dashLicenseKey" class="fs-6 px-2 py-1 rounded bg-light border user-select-all" data-plain="{{ $licenseKeyPlain }}" data-masked="PKR-••••-••••-••••-••••">PKR-••••-••••-••••-••••</code>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleLicenseKey('dashLicenseKey', 'dashEyeIcon')" title="Show / Hide License Key">
                            <i id="dashEyeIcon" class="bi bi-eye"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('dashLicenseKey').dataset.plain)">
                            <i class="bi bi-clipboard me-1"></i>Copy
                        </button>
                    @else
                        <span class="small text-muted fst-italic">Key hidden (issued prior to key-vault; code: <code>{{ $license->license_code }}</code>)</span>
                    @endif
                </div>
            </div>
            <div class="text-md-end small">
                <div>Code: <strong>{{ $license->license_code }}</strong></div>
                <div class="text-muted">Expires: {{ $license->expires_at?->format('d M Y') }}</div>
            </div>
        </div>
    </div>
    <script>
        function toggleLicenseKey(codeId, iconId) {
            const el = document.getElementById(codeId);
            const icon = document.getElementById(iconId);
            if (!el) return;
            const isHidden = el.textContent === el.dataset.masked;
            el.textContent = isHidden ? el.dataset.plain : el.dataset.masked;
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        }
    </script>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-success-subtle text-success"><i class="bi bi-currency-rupee"></i></div>
            <div>
                <div class="text-muted small">Today's Sales</div>
                <div class="fs-4 fw-bold">₹{{ number_format((float) $todaySales, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-primary-subtle text-primary"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="text-muted small">Today's Orders</div>
                <div class="fs-4 fw-bold">{{ $todayOrders }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-info-subtle text-info"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="text-muted small">Queued / Active</div>
                <div class="fs-4 fw-bold">{{ $queuedJobs }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-warning-subtle text-warning"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="text-muted small">Completed / Failed</div>
                <div class="fs-4 fw-bold">{{ $completedJobs }} <span class="text-danger fs-6">/ {{ $failedJobs }}</span></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="md-card p-3">
            <div class="text-muted small">Active Printers</div>
            <div class="fs-5 fw-bold mt-1">{{ $activePrinters }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3">
            <div class="text-muted small">Online Print Agents</div>
            <div class="fs-5 fw-bold mt-1">{{ $onlineAgents }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3">
            <div class="text-muted small">Active Staff</div>
            <div class="fs-5 fw-bold mt-1">{{ $shop->staff_count }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3">
            <div class="text-muted small">QR Code Scans</div>
            <div class="fs-5 fw-bold mt-1">{{ $shop->qr_scans_count }}</div>
        </div>
    </div>
</div>

<div class="md-card p-4">
    <h6 class="fw-bold text-uppercase text-muted small mb-3">Quick Links</h6>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('shop.qr.index') }}" class="btn btn-outline-success btn-sm"><i class="bi bi-qr-code me-1"></i> View &amp; Download Shop QR</a>
        <a href="{{ route('shop.queue.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-list-check me-1"></i> Live Print Queue</a>
        <a href="{{ route('shop.pricing.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-currency-rupee me-1"></i> Update Print Rates</a>
        <a href="{{ route('shop.reports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-bar-chart-line me-1"></i> Revenue Reports</a>
    </div>
</div>
@endsection
