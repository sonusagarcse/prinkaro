@extends('layouts.admin')

@section('title', $shop->name . ' Analytics – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <a href="{{ route('admin.analytics.index', ['range' => $window['range']]) }}" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left me-1"></i>Back to All Shops Analytics
        </a>
        <h4 class="fw-bold mt-1 mb-0">{{ $shop->name }} &mdash; Performance Analytics</h4>
        <div class="text-muted small">
            {{ collect([$shop->city, $shop->state])->filter()->implode(', ') }} &bull; Owner: {{ $shop->owner?->name ?? '-' }} ({{ $shop->owner?->phone ?? '-' }}) &bull; <strong>{{ $window['label'] }}</strong>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.shops.show', $shop) }}" class="btn btn-outline-secondary btn-sm">Shop Details</a>
        <a href="{{ route('admin.settlements.shop', $shop) }}" class="btn btn-pk-primary btn-sm">Manual Settlement</a>
    </div>
</div>

{{-- Range Switcher --}}
<div class="mb-4">
    <div class="btn-group btn-group-sm">
        @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 Days', '30d' => 'Last 30 Days', 'month' => 'This Month'] as $rKey => $rLabel)
            <a href="{{ route('admin.analytics.show', ['shop' => $shop, 'range' => $rKey]) }}"
               class="btn {{ $window['range'] === $rKey ? 'btn-primary' : 'btn-outline-primary' }}">
                {{ $rLabel }}
            </a>
        @endforeach
    </div>
</div>

{{-- Today vs 7d vs 30d Comparison --}}
<div class="row g-3 mb-4">
    @foreach(['today' => 'Today', '7d' => 'Last 7 Days', '30d' => 'Last 30 Days'] as $sKey => $sTitle)
        @php $snap = $snapshots[$sKey]; @endphp
        <div class="col-md-4">
            <div class="glass-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small fw-semibold">{{ $sTitle }}</span>
                    <span class="badge bg-primary-subtle text-primary">{{ $snap['orders'] }} order(s)</span>
                </div>
                <div class="fs-4 fw-bold text-dark">₹{{ number_format($snap['total_paise'] / 100, 2) }}</div>
                <div class="small text-muted mt-1">
                    Online: <strong class="text-primary">₹{{ number_format($snap['online_paise'] / 100, 2) }}</strong>
                    &bull; Cash: <strong class="text-success">₹{{ number_format($snap['cash_paise'] / 100, 2) }}</strong>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- Selected Window Metrics --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="glass-card p-3">
            <div class="text-muted small">Confirmed Orders</div>
            <div class="fs-4 fw-bold text-primary">{{ $metrics['confirmed_orders'] }}</div>
            <div class="small text-muted">{{ $metrics['online_orders'] }} Online &bull; {{ $metrics['cash_orders'] }} Cash</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3">
            <div class="text-muted small">Online Net Revenue</div>
            <div class="fs-4 fw-bold text-primary">₹{{ number_format($metrics['online_net_paise'] / 100, 2) }}</div>
            <div class="small text-muted">Refunds: ₹{{ number_format($metrics['refund_paise'] / 100, 2) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3">
            <div class="text-muted small">Cash Revenue</div>
            <div class="fs-4 fw-bold text-success">₹{{ number_format($metrics['cash_paise'] / 100, 2) }}</div>
            <div class="small text-muted">Pending Cash: {{ $metrics['pending_cash_orders'] }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3">
            <div class="text-muted small">Pages &amp; Jobs</div>
            <div class="fs-4 fw-bold">{{ number_format($metrics['pages_printed']) }} pgs</div>
            <div class="small text-muted">{{ $metrics['jobs_completed'] }} done &bull; {{ $metrics['jobs_failed'] }} failed</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    {{-- Print Categories & Modes --}}
    <div class="col-lg-6">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">Print Modes &amp; Services ({{ $window['label'] }})</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Paper &amp; Mode</th>
                            <th class="text-center">Orders</th>
                            <th class="text-end">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($modeBreakdown as $mb)
                            <tr>
                                <td class="text-uppercase fw-semibold">{{ $mb->print_category ?: 'pdf' }}</td>
                                <td>{{ $mb->paper_size }} &bull; {{ strtoupper($mb->print_mode) }} &bull; {{ $mb->print_side }}</td>
                                <td class="text-center"><span class="badge bg-secondary-subtle text-dark">{{ $mb->items_count }}</span></td>
                                <td class="text-end fw-semibold">₹{{ number_format((float) $mb->total_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No paid print items in this window.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Printers & Agents Health --}}
    <div class="col-lg-6">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">Printers &amp; Agents Health</h5>
            <div class="mb-3">
                <div class="small fw-semibold text-muted mb-1">Windows Print Agents</div>
                @forelse($shop->printAgents as $agent)
                    <div class="d-flex justify-content-between align-items-center p-2 border rounded mb-1 small">
                        <span><i class="bi bi-pc-display me-1"></i>{{ $agent->name }}</span>
                        <span class="badge {{ $agent->status === 'online' ? 'bg-success' : 'bg-secondary' }}">{{ strtoupper($agent->status) }}</span>
                    </div>
                @empty
                    <div class="small text-muted">No agents paired yet.</div>
                @endforelse
            </div>
            <div>
                <div class="small fw-semibold text-muted mb-1">Configured Printers</div>
                @forelse($shop->printers as $printer)
                    <div class="d-flex justify-content-between align-items-center p-2 border rounded mb-1 small">
                        <span><i class="bi bi-printer me-1"></i>{{ $printer->name }}</span>
                        <span class="badge {{ $printer->is_enabled ? 'bg-primary-subtle text-primary' : 'bg-light text-muted' }}">
                            {{ $printer->status }} {{ $printer->is_enabled ? '' : '(Disabled)' }}
                        </span>
                    </div>
                @empty
                    <div class="small text-muted">No printers registered.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

{{-- Shop Recent Orders & Trend --}}
<div class="row g-4">
    <div class="col-lg-5">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">7-Day Shop Trend</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Date</th><th class="text-center">Orders</th><th class="text-end">Online</th><th class="text-end">Cash</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @foreach($dailyTrend as $day)
                            <tr>
                                <td class="fw-semibold">{{ $day['label'] }}</td>
                                <td class="text-center">{{ $day['orders'] }}</td>
                                <td class="text-end text-primary">₹{{ number_format($day['online_net_paise'] / 100, 2) }}</td>
                                <td class="text-end text-success">₹{{ number_format($day['cash_paise'] / 100, 2) }}</td>
                                <td class="text-end fw-bold">₹{{ number_format($day['total_paise'] / 100, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">Recent Orders ({{ $window['label'] }})</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead><tr><th>Order #</th><th>Mode</th><th>Status</th><th class="text-end">Amount</th><th>Time (IST)</th></tr></thead>
                    <tbody>
                        @forelse($recentOrders as $order)
                            <tr>
                                <td class="fw-semibold">{{ $order->order_number }}</td>
                                <td><span class="badge {{ $order->payment_mode === 'cash' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' }} text-uppercase">{{ $order->payment_mode }}</span></td>
                                <td><span class="badge bg-light text-dark border">{{ $order->status }}</span></td>
                                <td class="text-end fw-semibold">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td class="text-muted">{{ $order->created_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No orders in this window.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
