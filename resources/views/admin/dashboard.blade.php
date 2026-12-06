@extends('layouts.admin')

@section('title', 'Super Admin Dashboard – ' . ($brandName ?? 'EazyPrynt') . '')

@section('content')
<div class="glass-card p-4 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3"
     style="background: linear-gradient(135deg, rgba(67, 56, 202, 0.90), rgba(37, 99, 235, 0.86)); color: #fff;">
    <div>
        <span class="badge bg-white text-primary mb-2 px-3 py-1 rounded-pill">Platform Overview</span>
        <h4 class="fw-bold mb-1">Welcome back, {{ auth()->user()->displayName() }}</h4>
        <p class="small opacity-75 mb-0">Monitor registered Cyber Cafes, active licenses, revenue, and connected Windows Print Agents.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.licenses.index') }}" class="btn btn-light btn-sm fw-semibold rounded-pill px-3">
            <i class="bi bi-key-fill me-1"></i> Issue License
        </a>
        <a href="{{ route('admin.shops.index') }}" class="btn btn-outline-light btn-sm rounded-pill px-3">
            <i class="bi bi-shop me-1"></i> Manage Shops
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-indigo"><i class="bi bi-shop"></i></div>
            <div>
                <div class="text-muted small">Total Shops</div>
                <div class="fs-4 fw-bold">{{ $stats['total_shops'] }} <span class="fs-6 text-success">({{ $stats['active_shops'] }} active)</span></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-emerald"><i class="bi bi-currency-rupee"></i></div>
            <div>
                <div class="text-muted small">Platform Revenue</div>
                <div class="fs-4 fw-bold">₹{{ number_format((float) $stats['platform_revenue'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-blue"><i class="bi bi-patch-check-fill"></i></div>
            <div>
                <div class="text-muted small">Active Subscriptions</div>
                <div class="fs-4 fw-bold">{{ $stats['active_subscriptions'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-cyan"><i class="bi bi-printer-fill"></i></div>
            <div>
                <div class="text-muted small">Print Jobs / Orders</div>
                <div class="fs-4 fw-bold">{{ $stats['total_print_jobs'] }} <span class="fs-6 text-muted">/ {{ $stats['total_orders'] }}</span></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-emerald"><i class="bi bi-pc-display"></i></div>
            <div>
                <div class="text-muted small">Online / Offline Agents</div>
                <div class="fs-5 fw-bold">{{ $stats['online_agents'] }} <span class="text-muted fs-6">/ {{ $stats['offline_agents'] }}</span></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-blue"><i class="bi bi-people-fill"></i></div>
            <div>
                <div class="text-muted small">Total Customers</div>
                <div class="fs-5 fw-bold">{{ $stats['total_customers'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-amber"><i class="bi bi-clock-history"></i></div>
            <div>
                <div class="text-muted small">Expired Licenses</div>
                <div class="fs-5 fw-bold">{{ $stats['expired_licenses'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="glass-card glass-kpi p-3 d-flex align-items-center gap-3">
            <div class="md-glass-icon grad-rose"><i class="bi bi-exclamation-octagon-fill"></i></div>
            <div>
                <div class="text-muted small">Suspended / Failed Pay</div>
                <div class="fs-5 fw-bold">{{ $stats['suspended_shops'] }} <span class="text-danger fs-6">/ {{ $stats['failed_payments'] }}</span></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="glass-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Recent Registered Shops</h5>
                <a href="{{ route('admin.shops.index') }}" class="btn btn-sm btn-outline-primary rounded-pill">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Shop</th><th>City</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($recentShops as $s)
                            <tr>
                                <td class="fw-semibold">{{ $s->name }}<div class="text-muted">{{ $s->owner?->email }}</div></td>
                                <td>{{ $s->city }}</td>
                                <td><span class="badge {{ $s->status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ $s->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-3">No shops registered yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="glass-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Recent Audit Activity</h5>
                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Event</th><th>Actor</th><th>Time</th></tr></thead>
                    <tbody>
                        @forelse($recentLogs as $log)
                            <tr>
                                <td><code>{{ $log->event }}</code></td>
                                <td>{{ $log->actor?->email ?? 'System' }}</td>
                                <td class="text-muted">{{ $log->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-3">No audit activity yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
