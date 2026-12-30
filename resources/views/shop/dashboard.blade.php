@extends('layouts.shop')

@section('title', $shop->name . ' – Shop Dashboard')

@push('styles')
<style>
    .shop-content {
        background:
            radial-gradient(circle at 12% 10%, rgba(99, 102, 241, 0.14), transparent 36%),
            radial-gradient(circle at 88% 12%, rgba(0, 191, 165, 0.13), transparent 34%),
            radial-gradient(circle at 55% 90%, rgba(59, 130, 246, 0.08), transparent 40%),
            #eef2f9 !important;
    }
    .glass-surface {
        background: rgba(255, 255, 255, 0.72);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.85);
        border-radius: 20px;
        box-shadow: 0 8px 30px rgba(15, 23, 42, 0.06);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .glass-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 34px rgba(15, 23, 42, 0.09);
    }
    .glass-pill {
        background: rgba(255, 255, 255, 0.68);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.9);
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        border-radius: 999px;
        padding: 0.4rem 0.85rem;
        font-size: 0.8rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    .glass-icon {
        width: 46px;
        height: 46px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        flex-shrink: 0;
    }
    .glass-banner-accent {
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.82), rgba(238, 242, 255, 0.78));
        border: 1px solid rgba(99, 102, 241, 0.22);
    }
    .glass-table thead th {
        background: rgba(248, 250, 252, 0.65);
        border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        font-weight: 600;
        color: #475569;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .glass-table tbody td {
        border-bottom-color: rgba(148, 163, 184, 0.14);
        padding-top: 0.75rem;
        padding-bottom: 0.75rem;
    }
</style>
@endpush

@section('content')
<div class="glass-surface p-4 mb-4" style="position: relative; z-index: 40;">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h4 class="fw-bold mb-0 text-dark">Dashboard Overview</h4>
                <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle text-uppercase px-2">{{ $shop->status }}</span>
                @if(!empty($prioritySupport))
                    <span class="badge rounded-pill" style="background: #FF6A00; color: #fff;"><i class="bi bi-lightning-charge-fill me-1"></i>Priority Support</span>
                @endif
            </div>
            <div class="text-muted small mt-1">
                <i class="bi bi-geo-alt me-1"></i>{{ $shop->city }}, {{ $shop->state }}
                @if($license)
                    &middot; License: <span class="fw-semibold text-primary">{{ $license->status }}</span>
                    @if(!empty($isBranchShop) && !empty($mainShop) && (int) $license->shop_id === (int) $mainShop->id)
                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1" style="font-size: 0.65rem;">Shared from {{ $mainShop->name }}</span>
                    @endif
                    @if($license->expires_at)
                        (Exp: {{ $license->expires_at->format('d M Y') }})
                    @endif
                @endif
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="glass-pill {{ $onlineAgents > 0 ? 'text-success' : 'text-danger' }}">
                <span class="rounded-circle d-inline-block {{ $onlineAgents > 0 ? 'bg-success' : 'bg-danger' }}" style="width:8px;height:8px;"></span>
                Agent: {{ $onlineAgents > 0 ? "{$onlineAgents} Online" : 'Offline' }}
            </span>
            <span class="glass-pill text-dark">
                <i class="bi bi-printer text-primary"></i>
                {{ $activePrinters }} Active Printer(s)
            </span>
            <span class="glass-pill {{ $shop->qr_enabled ? 'text-primary' : 'text-secondary' }}">
                <i class="bi bi-qr-code"></i>
                QR: {{ $shop->qr_enabled ? 'Active' : 'Paused' }} &bull; {{ $shop->qr_scans_count }} scans
            </span>
            @if($accessibleShops->count() > 1)
                <div class="dropdown">
                    <button class="btn btn-light btn-sm rounded-pill border dropdown-toggle px-3" data-bs-toggle="dropdown">
                        <i class="bi bi-arrow-left-right me-1"></i> Switch Shop
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="z-index: 1055;">
                        @foreach($accessibleShops as $s)
                            <li class="d-flex align-items-center justify-content-between pe-2">
                                <form method="POST" action="{{ route('shop.switch', $s) }}" class="flex-grow-1">
                                    @csrf
                                    <button type="submit" class="dropdown-item {{ $s->id === $shop->id ? 'active' : '' }}">
                                        {{ $s->name }}
                                        @if(!empty($mainShop) && $s->id === $mainShop->id)
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.6rem;">Main</span>
                                        @endif
                                    </button>
                                </form>
                                @if($canManageLicense && empty($isBranchShop) && !empty($mainShop) && $s->id !== $mainShop->id && (int) $s->owner_id === (int) auth()->id())
                                    <button type="button"
                                            class="btn btn-link btn-sm text-danger p-1 ms-1"
                                            title="Delete branch {{ $s->name }}"
                                            data-branch-name="{{ $s->name }}"
                                            data-destroy-url="{{ route('shop.branches.destroy', $s) }}"
                                            data-otp-url="{{ route('shop.branches.delete.send-otp', $s) }}"
                                            onclick="openDeleteBranchOtpModal(this)">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                @endif
                            </li>
                        @endforeach
                        @if(!empty($branchQuota) && $branchQuota['can_create'])
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a href="{{ route('shop.onboarding.create') }}" class="dropdown-item text-primary fw-semibold">
                                    <i class="bi bi-plus-circle me-1"></i> Add New Branch ({{ $branchQuota['used'] }}/{{ $branchQuota['max'] }})
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            @endif
            @if(!empty($branchQuota) && $canManageLicense)
                @if($branchQuota['can_create'])
                    <a href="{{ route('shop.onboarding.create') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3" title="Create another branch under your account">
                        <i class="bi bi-plus-circle me-1"></i> Add Branch
                    </a>
                @elseif($branchQuota['has_explicit_limit'])
                    <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-warning btn-sm rounded-pill px-3" title="Branch limit reached ({{ $branchQuota['used'] }}/{{ $branchQuota['max'] }}). Upgrade for more branches.">
                        <i class="bi bi-lock me-1"></i> Upgrade for Branches ({{ $branchQuota['used'] }}/{{ $branchQuota['max'] }})
                    </a>
                @endif
            @endif
        </div>
    </div>
</div>

@if((!$license || !$license->isValidForUse()) && $availableDemoPlan && $canManageLicense)
    <div class="glass-surface p-4 mb-4 border-start border-4 border-success">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <span class="badge bg-success rounded-pill mb-2">FREE {{ (int) ($availableDemoPlan->demo_days ?? 14) }}-DAY DEMO AVAILABLE</span>
                <h5 class="fw-bold mb-1">Claim Your Free {{ $availableDemoPlan->name }} Plan</h5>
                <p class="text-muted small mb-0">
                    {{ $availableDemoPlan->resolvedDescription() }}
                    ({{ $availableDemoPlan->max_devices }} Agent, {{ $availableDemoPlan->max_printers }} Printer, {{ $availableDemoPlan->max_monthly_orders }} monthly orders).
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <form method="POST" action="{{ route('shop.plans.claim-demo') }}">
                    @csrf
                    <button type="submit" class="btn btn-success rounded-pill fw-semibold px-3">
                        <i class="bi bi-gift me-1"></i> Claim Free Demo &amp; Generate License
                    </button>
                </form>
                <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-dark rounded-pill px-3">View Paid Plans</a>
            </div>
        </div>
    </div>
@elseif(!$license || !$license->isValidForUse())
    <div class="glass-surface p-4 mb-4 border-start border-4 border-warning">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h5 class="fw-bold mb-1">{{ $license ? 'Your Plan License Is ' . $license->status : 'No Active Plan / License Yet' }}</h5>
                @if(!empty($isBranchShop) && !empty($mainShop))
                    <p class="text-muted small mb-0">Plans and renewals can only be purchased from your Main Shop (<strong>{{ $mainShop->name }}</strong>). Switch to Main Shop to renew for all branches.</p>
                @else
                    <p class="text-muted small mb-0">Purchase a subscription plan to generate your license code and activate the Windows Print Agent.</p>
                @endif
            </div>
            @if(!empty($isBranchShop) && !empty($mainShop))
                <form method="POST" action="{{ route('shop.switch', $mainShop) }}" class="flex-shrink-0">
                    @csrf
                    <button type="submit" class="btn btn-pk-primary rounded-pill px-3">
                        <i class="bi bi-arrow-left-right me-1"></i> Switch to Main Shop to Renew
                    </button>
                </form>
            @else
                <a href="{{ route('shop.plans.index') }}" class="btn btn-pk-primary rounded-pill px-3 flex-shrink-0">
                    <i class="bi bi-bag-check me-1"></i> Purchase Plan
                </a>
            @endif
        </div>
    </div>
@endif

@if($canManageLicense && !$setupAllDone)
    <div class="glass-surface glass-banner-accent p-3 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 px-1">
            <div>
                <div class="fw-bold text-dark">
                    <i class="bi bi-rocket-takeoff text-primary me-2"></i>New Shop Setup: {{ $setupDoneCount }} / {{ count($setupChecklist) }} Steps Done
                </div>
                <div class="small text-muted">
                    Complete the quick step-by-step setup guide to connect your printer and start accepting QR print orders.
                </div>
            </div>
            <a href="{{ route('shop.setup-guide') }}" class="btn btn-primary btn-sm rounded-pill fw-semibold px-3 flex-shrink-0">
                Open Complete Setup Guide <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
@endif

@if($pendingCashCount > 0)
    <div class="glass-surface p-3 mb-4 border-start border-4 border-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small fw-semibold text-dark">
            <i class="bi bi-cash-coin text-warning me-2"></i>
            <strong>{{ $pendingCashCount }} Pending Cash Order(s)</strong> awaiting cash collection &amp; approval before printing.
        </div>
        <a href="{{ route('shop.cash-orders.pending') }}" class="btn btn-warning btn-sm rounded-pill fw-semibold px-3">Review Pending Orders</a>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="glass-surface glass-kpi p-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="text-muted small fw-semibold text-uppercase">Today's Revenue</span>
                <span class="badge bg-success-subtle text-success rounded-pill" style="font-size: 0.7rem;">
                    <i class="bi bi-circle-fill me-1" style="font-size:0.42rem;"></i>Live ({{ $revenueSummary['timezone'] }})
                </span>
            </div>
            <div class="fs-2 fw-bold text-dark" id="revTotal">₹{{ number_format((float) $revenueSummary['today_total_revenue'], 2) }}</div>
            <div class="small text-muted mt-2 d-flex flex-wrap gap-3">
                <span>Online: <strong class="text-primary" id="revOnline">₹{{ number_format((float) $revenueSummary['today_online_revenue'], 2) }}</strong></span>
                <span>Cash: <strong class="text-success" id="revCash">₹{{ number_format((float) $revenueSummary['today_cash_revenue'], 2) }}</strong></span>
            </div>
            @if($revenueSummary['today_refunds'] > 0)
                <div class="small text-muted mt-1">
                    Refunds: <span class="text-danger">-₹{{ number_format((float) $revenueSummary['today_refunds'], 2) }}</span>
                    &middot; Net: <strong id="revNet">₹{{ number_format((float) $revenueSummary['today_net_revenue'], 2) }}</strong>
                </div>
            @endif
        </div>
    </div>

    <div class="col-6 col-sm-6 col-xl-3">
        <div class="glass-surface glass-kpi p-4 d-flex align-items-center gap-3 h-100">
            <div class="glass-icon bg-primary-subtle text-primary"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="text-muted small fw-semibold">Today's Orders</div>
                <div class="fs-3 fw-bold text-dark" id="revTodayOrders">{{ $todayOrders }}</div>
                <div class="small text-muted">Counted: <span id="revCount">{{ $revenueSummary['counted_orders'] }}</span></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-sm-6 col-xl-2">
        <div class="glass-surface glass-kpi p-4 d-flex align-items-center gap-3 h-100">
            <div class="glass-icon bg-info-subtle text-info"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="text-muted small fw-semibold">Live Queue</div>
                <div class="fs-3 fw-bold text-dark" id="revQueuedJobs">{{ $queuedJobs }}</div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="glass-surface glass-kpi p-4 d-flex align-items-center gap-3 h-100">
            <div class="glass-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="text-muted small fw-semibold">Completed / Failed</div>
                <div class="fs-3 fw-bold text-dark"><span id="revCompletedJobs">{{ $completedJobs }}</span> <span class="text-danger fs-5">/ <span id="revFailedJobs">{{ $failedJobs }}</span></span></div>
            </div>
        </div>
    </div>
</div>

<div class="glass-surface p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-0 text-dark">Today's Revenue Transactions</h6>
            <div class="small text-muted">Only verified online payments &amp; confirmed cash approvals appear here.</div>
        </div>
        <div class="btn-group btn-group-sm">
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'all']) }}" class="btn {{ $revMode === 'all' ? 'btn-dark' : 'btn-outline-secondary' }}">All</a>
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'online']) }}" class="btn {{ $revMode === 'online' ? 'btn-primary' : 'btn-outline-secondary' }}">Online</a>
            <a href="{{ route('shop.dashboard', ['rev_mode' => 'cash']) }}" class="btn {{ $revMode === 'cash' ? 'btn-success' : 'btn-outline-secondary' }}">Cash</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table glass-table align-middle mb-0 small">
            <thead>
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
                    <tr><td colspan="8" class="text-center text-muted py-4">No recognized revenue transactions today yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($revenueEntries->hasPages())
        <div class="mt-3">{{ $revenueEntries->links() }}</div>
    @endif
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
                td.className = 'text-center text-muted py-4';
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
@if($canManageLicense && empty($isBranchShop) && $accessibleShops->count() > 1)
    <div class="modal fade" id="deleteBranchOtpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form method="POST" id="deleteBranchOtpForm" action="#">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-danger">
                            <i class="bi bi-shield-exclamation me-1"></i> Verify Email to Delete Branch
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger small py-2 mb-3">
                            Branch <strong id="delBranchModalName"></strong> ke QR code, printers, orders, aur files permanently delete ho jayenge (revenue analytics safe rahenge).
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <span class="small text-muted">6-digit OTP owner email par bheja jayega:</span>
                            <button type="button" id="sendBranchDelOtpBtn" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="sendBranchDeleteOtp()">
                                <i class="bi bi-envelope-check me-1"></i> Send OTP
                            </button>
                        </div>
                        <div id="branchDelOtpStatus" class="small mb-2 d-none"></div>
                        <div>
                            <label for="branchDelOtpInput" class="form-label small fw-semibold">Enter 6-Digit Email OTP</label>
                            <input type="text" id="branchDelOtpInput" name="otp" class="form-control text-center fw-bold fs-5" inputmode="numeric" maxlength="6" pattern="\d{6}" placeholder="••••••" autocomplete="one-time-code" required>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">
                            <i class="bi bi-trash3 me-1"></i> Verify &amp; Delete Branch
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
    let _activeBranchOtpUrl = '';
    function openDeleteBranchOtpModal(btn) {
        const name = btn.dataset.branchName || 'Branch';
        const destroyUrl = btn.dataset.destroyUrl || '#';
        _activeBranchOtpUrl = btn.dataset.otpUrl || '';
        document.getElementById('delBranchModalName').textContent = name;
        document.getElementById('deleteBranchOtpForm').action = destroyUrl;
        document.getElementById('branchDelOtpInput').value = '';
        const st = document.getElementById('branchDelOtpStatus');
        if (st) { st.className = 'small mb-2 d-none'; st.textContent = ''; }
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteBranchOtpModal'));
        modal.show();
    }
    async function sendBranchDeleteOtp() {
        if (!_activeBranchOtpUrl) return;
        const btn = document.getElementById('sendBranchDelOtpBtn');
        const st = document.getElementById('branchDelOtpStatus');
        btn.disabled = true;
        btn.textContent = 'Sending...';
        if (st) { st.className = 'small mb-2 text-primary'; st.textContent = 'Sending verification OTP to your email...'; }
        try {
            const res = await fetch(_activeBranchOtpUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token()),
                },
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                if (st) { st.className = 'small mb-2 text-success fw-semibold'; st.textContent = data.message || 'OTP sent to your email!'; }
                btn.textContent = 'Resend OTP';
            } else {
                if (st) { st.className = 'small mb-2 text-danger fw-semibold'; st.textContent = data.message || 'Could not send OTP.'; }
                btn.textContent = 'Send OTP';
            }
        } catch (err) {
            if (st) { st.className = 'small mb-2 text-danger fw-semibold'; st.textContent = 'Network error sending OTP.'; }
            btn.textContent = 'Send OTP';
        } finally {
            btn.disabled = false;
        }
    }
    </script>
@endif

@endsection
