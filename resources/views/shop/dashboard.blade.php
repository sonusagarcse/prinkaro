@extends('layouts.shop')

@section('title', $shop->name . ' – Shop Dashboard')

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0">Dashboard Overview</h4>
            <span class="badge bg-success-subtle text-success border border-success-subtle text-uppercase">{{ $shop->status }}</span>
            @if(!empty($prioritySupport))
                <span class="badge rounded-pill" style="background: #FF6A00; color: #fff;"><i class="bi bi-lightning-charge-fill me-1"></i>Priority Support</span>
            @endif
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
    </div>
</div>

@if((!$license || !$license->isValidForUse()) && $availableDemoPlan && $canManageLicense)
    <div class="md-card p-4 mb-4 border-start border-4 border-success bg-success-subtle bg-opacity-25">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <span class="badge bg-success mb-2">FREE {{ (int) ($availableDemoPlan->demo_days ?? 14) }}-DAY DEMO AVAILABLE</span>
                <h5 class="fw-bold mb-1">Claim Your Free {{ $availableDemoPlan->name }} Plan</h5>
                <p class="text-muted small mb-0">
                    {{ $availableDemoPlan->resolvedDescription() }}
                    ({{ $availableDemoPlan->max_devices }} Windows Agent(s), {{ $availableDemoPlan->max_printers }} Printer(s), {{ $availableDemoPlan->max_monthly_orders }} monthly orders).
                    Your demo license code will be generated instantly.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <form method="POST" action="{{ route('shop.plans.claim-demo') }}">
                    @csrf
                    <button type="submit" class="btn btn-success fw-semibold">
                        <i class="bi bi-gift me-1"></i> Claim Free Demo &amp; Generate License
                    </button>
                </form>
                <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-dark">
                    View Paid Plans
                </a>
            </div>
        </div>
    </div>
@elseif(!$license || !$license->isValidForUse())
    <div class="md-card p-4 mb-4 border-start border-4 border-warning">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h5 class="fw-bold mb-1">
                    {{ $license ? 'Your Plan License Is ' . $license->status : 'No Active Plan / License Yet' }}
                </h5>
                <p class="text-muted small mb-0">
                    Purchase a subscription plan to generate your license code and activate the Windows Print Agent.
                </p>
            </div>
            <a href="{{ route('shop.plans.index') }}" class="btn btn-pk-primary flex-shrink-0">
                <i class="bi bi-bag-check me-1"></i> Purchase Plan
            </a>
        </div>
    </div>
@endif

@if($pendingCashCount > 0)
    <div class="alert alert-warning border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <i class="bi bi-cash-coin me-1"></i>
            <strong>{{ $pendingCashCount }} Pending Cash Order(s)</strong> awaiting cash collection &amp; approval before printing.
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('shop.cash-orders.pending') }}" class="btn btn-outline-dark btn-sm">Review Pending Orders</a>
        </div>
    </div>
@endif

<!-- Real-Time Today's Total Revenue Widget -->
<div class="md-card p-4 mb-4 border-start border-4 border-success">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="small text-muted fw-bold text-uppercase">Today's Total Revenue</span>
                <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-circle-fill me-1" style="font-size:0.45rem;"></i>Live ({{ $revenueSummary['timezone'] }})</span>
                @if($revenueSummary['growth_percent'] !== null)
                    <span class="badge {{ $revenueSummary['growth_percent'] >= 0 ? 'bg-primary-subtle text-primary' : 'bg-danger-subtle text-danger' }}">
                        {{ $revenueSummary['growth_percent'] >= 0 ? '+' : '' }}{{ $revenueSummary['growth_percent'] }}% vs Yesterday
                    </span>
                @endif
            </div>
            <div class="fs-2 fw-bold text-dark" id="revTotal">₹{{ number_format((float) $revenueSummary['today_total_revenue'], 2) }}</div>
            @if($revenueSummary['today_refunds'] > 0)
                <div class="small text-muted">
                    Refunds: <span class="text-danger">-₹{{ number_format((float) $revenueSummary['today_refunds'], 2) }}</span>
                    &middot; Net Revenue: <strong id="revNet">₹{{ number_format((float) $revenueSummary['today_net_revenue'], 2) }}</strong>
                </div>
            @endif
        </div>
        <div class="row g-2 flex-grow-1" style="max-width: 540px;">
            <div class="col-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                    <div class="small text-muted">Online Revenue</div>
                    <div class="fw-bold fs-5 text-primary" id="revOnline">₹{{ number_format((float) $revenueSummary['today_online_revenue'], 2) }}</div>
                </div>
            </div>
            <div class="col-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                    <div class="small text-muted">Cash Revenue</div>
                    <div class="fw-bold fs-5 text-success" id="revCash">₹{{ number_format((float) $revenueSummary['today_cash_revenue'], 2) }}</div>
                </div>
            </div>
            <div class="col-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                    <div class="small text-muted">Orders Counted</div>
                    <div class="fw-bold fs-5 text-dark" id="revCount">{{ $revenueSummary['counted_orders'] }}</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-success-subtle text-success"><i class="bi bi-currency-rupee"></i></div>
            <div>
                <div class="text-muted small">Today's Sales</div>
                <div class="fs-4 fw-bold" id="revKpiSales">₹{{ number_format((float) $todaySales, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-primary-subtle text-primary"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="text-muted small">Today's Orders</div>
                <div class="fs-4 fw-bold" id="revTodayOrders">{{ $todayOrders }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-info-subtle text-info"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="text-muted small">Queued / Active</div>
                <div class="fs-4 fw-bold" id="revQueuedJobs">{{ $queuedJobs }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="md-card md-kpi-card p-3 d-flex align-items-center gap-3">
            <div class="md-icon-circle bg-warning-subtle text-warning"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="text-muted small">Completed / Failed</div>
                <div class="fs-4 fw-bold"><span id="revCompletedJobs">{{ $completedJobs }}</span> <span class="text-danger fs-6">/ <span id="revFailedJobs">{{ $failedJobs }}</span></span></div>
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

<div class="md-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-0">Today's Revenue Transactions</h6>
            <div class="small text-muted">Recognized only after verified online payment + print authorization or confirmed cash collection + approval.</div>
        </div>
        <div class="btn-group btn-group-sm">
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'all']) }}" class="btn {{ $revMode === 'all' ? 'btn-dark' : 'btn-outline-secondary' }}">All</a>
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'online']) }}" class="btn {{ $revMode === 'online' ? 'btn-primary' : 'btn-outline-secondary' }}">Online</a>
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'cash']) }}" class="btn {{ $revMode === 'cash' ? 'btn-success' : 'btn-outline-secondary' }}">Cash</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Order ID</th>
                    <th>Print Code</th>
                    <th>Customer</th>
                    <th>Mode</th>
                    <th>Amount</th>
                    <th>Revenue Event</th>
                    <th>Time</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="revTableBody">
                @forelse($revenueEntries as $entry)
                    <tr>
                        <td class="fw-semibold">{{ $entry->order?->order_number }}</td>
                        <td>{{ $entry->order?->print_code ?: '—' }}</td>
                        <td>{{ $entry->order?->customer?->name ?: 'Walk-in / Guest' }}</td>
                        <td>
                            <span class="badge {{ $entry->payment_mode === 'cash' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' }} text-uppercase">
                                {{ $entry->payment_mode }}
                            </span>
                        </td>
                        <td class="fw-bold {{ (float) $entry->amount < 0 ? 'text-danger' : 'text-dark' }}">₹{{ number_format((float) $entry->amount, 2) }}</td>
                        <td><code>{{ $entry->revenue_event }}</code></td>
                        <td>{{ $entry->recognized_at?->setTimezone($revenueSummary['timezone'])->format('h:i:s A') }}</td>
                        <td>{{ $entry->order?->printJobs->first()?->status ?: $entry->order?->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-3">No recognized revenue transactions today yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($revenueEntries->hasPages())
        <div class="mt-3">{{ $revenueEntries->links() }}</div>
    @endif
</div>

<div class="md-card p-4">
    <h6 class="fw-bold text-uppercase text-muted small mb-3">Quick Links</h6>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('shop.cash-orders.pending') }}" class="btn btn-outline-warning btn-sm"><i class="bi bi-cash-coin me-1"></i> Pending Cash Orders</a>
        <a href="{{ route('shop.qr.index') }}" class="btn btn-outline-success btn-sm"><i class="bi bi-qr-code me-1"></i> View &amp; Download Shop QR</a>
        <a href="{{ route('shop.queue.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-list-check me-1"></i> Live Print Queue</a>
        @if(auth()->user()->can('manageStaff', $shop))
            <a href="{{ route('shop.pricing.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-currency-rupee me-1"></i> Update Print Rates</a>
        @endif
        <a href="{{ route('shop.reports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-bar-chart-line me-1"></i> Revenue Reports</a>
    </div>
</div>

<script>
(function () {
    const revMode = @json($revMode);
    const formatInr = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    window.addEventListener('printkaro:revenue-updated', (ev) => {
        const json = ev.detail;
        if (!json || !json.summary) return;
        const s = json.summary;

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };

        setTxt('revTotal', formatInr(s.today_total_revenue));
        setTxt('revKpiSales', formatInr(s.today_total_revenue));
        setTxt('revOnline', formatInr(s.today_online_revenue));
        setTxt('revCash', formatInr(s.today_cash_revenue));
        setTxt('revCount', s.counted_orders);

        if (json.counts) {
            setTxt('revTodayOrders', json.counts.today_orders);
            setTxt('revQueuedJobs', json.counts.queued_jobs);
            setTxt('revCompletedJobs', json.counts.completed_jobs);
            setTxt('revFailedJobs', json.counts.failed_jobs);
        }

        const tbody = document.getElementById('revTableBody');
        if (tbody && Array.isArray(json.recent)) {
            const filtered = json.recent.filter((row) => revMode === 'all' || row.payment_mode === revMode);
            tbody.innerHTML = '';
            if (filtered.length === 0) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 8;
                td.className = 'text-center text-muted py-3';
                td.textContent = 'No recognized revenue transactions today yet.';
                tr.appendChild(td);
                tbody.appendChild(tr);
                return;
            }

            filtered.forEach((row) => {
                const tr = document.createElement('tr');

                const tdOrder = document.createElement('td');
                tdOrder.className = 'fw-semibold';
                tdOrder.textContent = row.order_number || '';

                const tdCode = document.createElement('td');
                tdCode.textContent = row.print_code || '—';

                const tdCust = document.createElement('td');
                tdCust.textContent = row.customer_name || 'Walk-in / Guest';

                const tdMode = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = 'badge text-uppercase ' + (row.payment_mode === 'cash' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary');
                badge.textContent = row.payment_mode || '';
                tdMode.appendChild(badge);

                const tdAmt = document.createElement('td');
                tdAmt.className = 'fw-bold ' + (Number(row.amount || 0) < 0 ? 'text-danger' : 'text-dark');
                tdAmt.textContent = formatInr(row.amount);

                const tdEvt = document.createElement('td');
                const code = document.createElement('code');
                code.textContent = row.revenue_event || '';
                tdEvt.appendChild(code);

                const tdTime = document.createElement('td');
                tdTime.textContent = row.recognized_at || '';

                const tdStatus = document.createElement('td');
                tdStatus.textContent = row.order_status || '';

                tr.append(tdOrder, tdCode, tdCust, tdMode, tdAmt, tdEvt, tdTime, tdStatus);
                tbody.appendChild(tr);
            });
        }
    });
})();
</script>
@endsection
