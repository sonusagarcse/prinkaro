@extends('layouts.admin')

@section('title', 'Shop & Order Analytics – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-bar-chart-line-fill text-primary me-2"></i>Shop &amp; Order Analytics</h4>
        <p class="text-muted small mb-0">
            Track daily processed orders, Cash vs Online revenue, print health, and analyze each shop individually &bull; <strong>{{ $window['label'] }}</strong> (IST)
        </p>
    </div>
    <a href="{{ route('admin.analytics.export', request()->query()) }}" class="btn btn-pk-primary btn-sm px-3">
        <i class="bi bi-download me-1"></i>Export CSV
    </a>
</div>

{{-- Filter Bar --}}
<div class="glass-card p-3 mb-4">
    <form method="GET" action="{{ route('admin.analytics.index') }}" class="row g-2 align-items-end">
        <div class="col-lg-4">
            <label class="form-label small fw-semibold mb-1">Timeframe</label>
            <div class="btn-group btn-group-sm w-100" role="group">
                @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => '7 Days', 'month' => 'This Month'] as $rKey => $rLabel)
                    <a href="{{ route('admin.analytics.index', array_merge(request()->except(['from', 'to']), ['range' => $rKey])) }}"
                       class="btn {{ $window['range'] === $rKey ? 'btn-primary' : 'btn-outline-primary' }}">
                        {{ $rLabel }}
                    </a>
                @endforeach
            </div>
        </div>
        <div class="col-md-3 col-lg-2">
            <label class="form-label small fw-semibold mb-1">From</label>
            <input type="date" name="from" value="{{ $window['from_date'] }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-3 col-lg-2">
            <label class="form-label small fw-semibold mb-1">To</label>
            <input type="date" name="to" value="{{ $window['to_date'] }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-3 col-lg-2">
            <label class="form-label small fw-semibold mb-1">Shop</label>
            <select name="shop_id" class="form-select form-select-sm">
                <option value="">All Shops</option>
                @foreach($allShops as $s)
                    <option value="{{ $s->id }}" @selected((int) $selectedShopId === (int) $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 col-lg-2 d-flex gap-1">
            <input type="hidden" name="range" value="custom">
            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search shop...">
            <button type="submit" class="btn btn-pk-primary btn-sm px-3"><i class="bi bi-funnel"></i></button>
        </div>
    </form>
</div>

{{-- Platform Summary KPI Cards --}}
@php
    $totalRevPaise = max(0, $totals['total_revenue_paise']);
    $onlineShare = $totalRevPaise > 0 ? round(($totals['online_net_paise'] / $totalRevPaise) * 100) : 0;
    $cashShare = $totalRevPaise > 0 ? max(0, 100 - $onlineShare) : 0;
    $totalJobs = $totals['jobs_completed'] + $totals['jobs_queued'] + $totals['jobs_failed'];
    $jobSuccessRate = $totalJobs > 0 ? round(($totals['jobs_completed'] / $totalJobs) * 100) : 100;
@endphp

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Orders Processed</div>
            <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($totals['confirmed_orders']) }}</div>
            <div class="text-muted" style="font-size: 0.72rem;">
                {{ $totals['online_orders'] }} Online &bull; {{ $totals['cash_orders'] }} Cash
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Online Revenue (Net)</div>
            <div class="fs-4 fw-bold text-success mt-1">₹{{ number_format($totals['online_net_paise'] / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.72rem;">
                @if($totals['refund_paise'] > 0)
                    Refunds: -₹{{ number_format($totals['refund_paise'] / 100, 2) }}
                @else
                    {{ $onlineShare }}% of print volume
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Cash Revenue</div>
            <div class="fs-4 fw-bold text-dark mt-1">₹{{ number_format($totals['cash_paise'] / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.72rem;">
                {{ $cashShare }}% share
                @if($totals['pending_cash_orders'] > 0)
                    &bull; <span class="text-warning-emphasis">{{ $totals['pending_cash_orders'] }} pending</span>
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Total Print Volume</div>
            <div class="fs-4 fw-bold text-primary mt-1">₹{{ number_format($totals['total_revenue_paise'] / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.72rem;">{{ number_format($totals['pages_printed']) }} pages printed</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small d-flex align-items-center justify-content-between">
                <span>Active Shops</span>
                <span class="badge bg-success-subtle text-success" style="font-size: 0.62rem;">LIVE</span>
            </div>
            <div class="fs-4 fw-bold text-dark mt-1">{{ $totals['active_shops_with_orders'] }} <span class="fs-6 text-muted">/ {{ $totals['total_shops'] }}</span></div>
            <div class="text-muted d-flex align-items-center gap-1" style="font-size: 0.72rem;">
                <span id="liveOnlineAgentsDot" class="rounded-circle d-inline-block {{ $totals['online_agents'] > 0 ? 'bg-success' : 'bg-secondary' }}" style="width: 7px; height: 7px;"></span>
                <span><strong id="liveOnlineAgentsCount" class="{{ $totals['online_agents'] > 0 ? 'text-success' : 'text-dark' }}">{{ $totals['online_agents'] }}</strong> online PC agent(s)</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Print Reliability</div>
            <div class="fs-4 fw-bold {{ $totals['jobs_failed'] > 0 ? 'text-warning-emphasis' : 'text-success' }} mt-1">{{ $jobSuccessRate }}%</div>
            <div class="text-muted" style="font-size: 0.72rem;">
                {{ $totals['jobs_completed'] }} ok &bull; {{ $totals['jobs_failed'] }} failed
            </div>
        </div>
    </div>
</div>

{{-- Payment Mode Split Bar --}}
<div class="glass-card p-3 mb-4 small">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="fw-semibold text-dark">Payment Mode Mix ({{ $window['label'] }})</span>
        <span class="text-muted">Online: <strong>{{ $onlineShare }}%</strong> (₹{{ number_format($totals['online_net_paise'] / 100, 2) }}) &bull; Cash: <strong>{{ $cashShare }}%</strong> (₹{{ number_format($totals['cash_paise'] / 100, 2) }})</span>
    </div>
    <div class="progress" style="height: 10px; border-radius: 999px;">
        <div class="progress-bar bg-primary" style="width: {{ $onlineShare }}%;" role="progressbar"></div>
        <div class="progress-bar bg-success" style="width: {{ $cashShare }}%;" role="progressbar"></div>
    </div>
</div>

{{-- Per-Shop Performance Breakdown --}}
<div class="glass-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0">Per-Shop Performance Breakdown</h5>
            <div class="text-muted small">Analyze each shop's orders, Cash vs Online split, print jobs, and operational health individually</div>
        </div>
        <span class="badge bg-primary-subtle text-primary px-3 py-2">{{ $shopRows->count() }} Shop(s)</span>
    </div>

    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Shop &amp; Location</th>
                    <th class="text-center">Agents / Printers</th>
                    <th class="text-center">Orders (Online / Cash)</th>
                    <th class="text-center">Print Jobs</th>
                    <th class="text-center">Pages</th>
                    <th class="text-end">Online Net</th>
                    <th class="text-end">Cash</th>
                    <th class="text-end">Total Revenue</th>
                    <th class="text-end">Analyze</th>
                </tr>
            </thead>
            <tbody>
                @forelse($shopRows as $row)
                    @php $s = $row['shop']; @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold text-dark">{{ $s->name }}</div>
                            <div class="text-muted">
                                {{ collect([$s->city, $s->state])->filter()->implode(', ') ?: 'Location N/A' }}
                                &bull; {{ $s->owner?->name ?? '-' }}
                            </div>
                            <span class="badge {{ $s->status === 'active' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                {{ strtoupper($s->status) }}
                            </span>
                            @if($row['pending_cash_orders'] > 0)
                                <span class="badge bg-warning-subtle text-warning-emphasis ms-1">{{ $row['pending_cash_orders'] }} Pending Cash</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span id="shopAgentsBadge-{{ $s->id }}" class="badge {{ $row['online_agents'] > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-dark' }}">
                                {{ $row['online_agents'] }}/{{ $row['total_agents'] }} Agents
                            </span>
                            <div class="text-muted mt-1" style="font-size: 0.72rem;">{{ $row['enabled_printers'] }} Printer(s)</div>
                        </td>
                        <td class="text-center">
                            <div class="fw-bold fs-6">{{ $row['confirmed_orders'] }}</div>
                            <div class="text-muted" style="font-size: 0.72rem;">
                                <span class="text-primary">{{ $row['online_orders'] }} Onl</span> &bull;
                                <span class="text-success">{{ $row['cash_orders'] }} Cash</span>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-success-subtle text-success">{{ $row['jobs_completed'] }} Done</span>
                            @if($row['jobs_queued'] > 0)
                                <span class="badge bg-info-subtle text-info-emphasis">{{ $row['jobs_queued'] }} Queue</span>
                            @endif
                            @if($row['jobs_failed'] > 0)
                                <span class="badge bg-danger-subtle text-danger">{{ $row['jobs_failed'] }} Fail</span>
                            @endif
                        </td>
                        <td class="text-center fw-semibold">{{ number_format($row['pages_printed']) }}</td>
                        <td class="text-end text-primary fw-semibold">₹{{ number_format($row['online_net_paise'] / 100, 2) }}</td>
                        <td class="text-end text-success fw-semibold">₹{{ number_format($row['cash_paise'] / 100, 2) }}</td>
                        <td class="text-end">
                            <div class="fw-bold text-dark">₹{{ number_format($row['total_revenue_paise'] / 100, 2) }}</div>
                            @if($row['confirmed_orders'] > 0)
                                <div class="text-muted" style="font-size: 0.7rem;">Avg ₹{{ number_format($row['avg_order_paise'] / 100, 2) }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.analytics.show', ['shop' => $s, 'range' => $window['range'], 'from' => $window['from_date'], 'to' => $window['to_date']]) }}"
                               class="btn btn-outline-primary btn-sm">
                                Analyze <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">No shops matched your filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    {{-- 7-Day Daily Trend --}}
    <div class="col-lg-5">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">Last 7 Days Daily Trend (IST)</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th class="text-center">Orders</th>
                            <th class="text-end">Online</th>
                            <th class="text-end">Cash</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dailyTrend as $day)
                            <tr>
                                <td class="fw-semibold">{{ $day['label'] }}</td>
                                <td class="text-center"><span class="badge bg-primary-subtle text-primary">{{ $day['orders'] }}</span></td>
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

    {{-- Live Orders in Selected Window --}}
    <div class="col-lg-7">
        <div class="glass-card p-4 h-100">
            <h5 class="fw-bold mb-3">Orders Activity ({{ $window['label'] }})</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Shop</th>
                            <th>Mode</th>
                            <th>Status</th>
                            <th class="text-end">Amount</th>
                            <th>Time (IST)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentOrders as $order)
                            <tr>
                                <td class="fw-semibold">{{ $order->order_number }}</td>
                                <td>{{ $order->shop?->name ?? '-' }}</td>
                                <td>
                                    <span class="badge {{ $order->payment_mode === 'cash' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' }} text-uppercase">
                                        {{ $order->payment_mode }}
                                    </span>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $order->status }}</span></td>
                                <td class="text-end fw-semibold">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td class="text-muted">{{ $order->created_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No orders placed in this timeframe.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@php
    $liveAgentsEndpoint = route('admin.analytics.live-agents', array_filter([
        'shop_id' => $selectedShopId,
        'q' => $search !== '' ? $search : null,
    ]));
@endphp
<script>
(function startLiveAgentAnalyticsPolling() {
    const liveUrl = @json($liveAgentsEndpoint);

    async function refreshLiveAgents() {
        if (document.hidden) return;
        try {
            const res = await fetch(liveUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();

            const countEl = document.getElementById('liveOnlineAgentsCount');
            const dotEl = document.getElementById('liveOnlineAgentsDot');
            const totalOnline = Number(data.total_online_agents || 0);
            if (countEl) {
                countEl.textContent = String(totalOnline);
                countEl.className = totalOnline > 0 ? 'text-success' : 'text-dark';
            }
            if (dotEl) {
                dotEl.className = 'rounded-circle d-inline-block ' + (totalOnline > 0 ? 'bg-success' : 'bg-secondary');
            }

            if (data.shops && typeof data.shops === 'object') {
                Object.entries(data.shops).forEach(function ([shopId, stats]) {
                    const badge = document.getElementById('shopAgentsBadge-' + shopId);
                    if (!badge || !stats) return;
                    const online = Number(stats.online || 0);
                    const total = Number(stats.total || 0);
                    badge.className = 'badge ' + (online > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-dark');
                    badge.textContent = `${online}/${total} Agents`;
                });
            }
        } catch (_) {
            // Ignore transient polling failures
        }
    }

    setInterval(refreshLiveAgents, 5000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) refreshLiveAgents();
    });
})();
</script>
@endsection
