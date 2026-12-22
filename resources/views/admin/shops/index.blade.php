@extends('layouts.admin')

@section('title', 'Manage Shops – Super Admin')

@push('styles')
<style>
    .shop-filter-card {
        cursor: pointer;
        text-decoration: none;
        color: inherit;
        display: block;
    }
    .shop-filter-card.active-filter {
        border: 1.5px solid rgba(79, 70, 229, 0.55) !important;
        background: rgba(255, 255, 255, 0.9) !important;
        box-shadow: 0 12px 34px rgba(79, 70, 229, 0.16) !important;
    }
    .glass-shops-table thead th {
        background: rgba(248, 250, 252, 0.65);
        border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        font-weight: 700;
    }
    .glass-shops-table tbody td {
        border-bottom-color: rgba(148, 163, 184, 0.14);
        padding-top: 0.85rem;
        padding-bottom: 0.85rem;
    }
    .glass-card .form-control,
    .glass-card .form-select {
        background: rgba(255, 255, 255, 0.86);
        border-color: rgba(148, 163, 184, 0.32);
        border-radius: 10px;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-2 px-lg-3 py-2" style="max-width: 1360px;">
    <!-- Top Glass Header -->
    <div class="glass-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1 text-dark">Registered Shops</h4>
                <p class="text-muted small mb-0">
                    Monitor onboarded shops, filter by Demo Trial vs Purchased Plans, and manage account status.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    {{ $summaryCounts['active'] }} Active
                </span>
                @if($summaryCounts['suspended'] > 0)
                    <span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">
                        {{ $summaryCounts['suspended'] }} Suspended
                    </span>
                @endif
                @if($summaryCounts['pending_onboarding'] > 0)
                    <a href="{{ route('admin.shops.index', ['plan_filter' => 'pending_onboarding']) }}"
                       class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 text-decoration-none">
                        {{ $summaryCounts['pending_onboarding'] }} Pending Onboarding
                    </a>
                @endif
                <a href="{{ route('admin.dashboard') }}" class="btn btn-light border rounded-pill btn-sm px-3">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>
    </div>

    <!-- Clickable Glass Filter Summary Cards -->
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
        <div class="col">
            <a href="{{ route('admin.shops.index', array_filter(['plan_filter' => 'all', 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search ?: null])) }}"
               class="glass-card glass-kpi shop-filter-card p-3 h-100 {{ $planFilter === 'all' ? 'active-filter' : '' }}">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">All Shops</div>
                        <div class="fs-3 fw-bold text-dark mt-1">{{ $summaryCounts['total'] }}</div>
                        <div class="small text-muted">Onboarded shops</div>
                    </div>
                    <div class="md-glass-icon grad-indigo"><i class="bi bi-shop-window"></i></div>
                </div>
            </a>
        </div>

        <div class="col">
            <a href="{{ route('admin.shops.index', array_filter(['plan_filter' => 'paid', 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search ?: null])) }}"
               class="glass-card glass-kpi shop-filter-card p-3 h-100 {{ $planFilter === 'paid' ? 'active-filter' : '' }}">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Plan Purchased</div>
                        <div class="fs-3 fw-bold text-success mt-1">{{ $summaryCounts['paid'] }}</div>
                        <div class="small text-muted">Paid subscriptions</div>
                    </div>
                    <div class="md-glass-icon grad-emerald"><i class="bi bi-patch-check-fill"></i></div>
                </div>
            </a>
        </div>

        <div class="col">
            <a href="{{ route('admin.shops.index', array_filter(['plan_filter' => 'demo', 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search ?: null])) }}"
               class="glass-card glass-kpi shop-filter-card p-3 h-100 {{ $planFilter === 'demo' ? 'active-filter' : '' }}">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Demo Plan</div>
                        <div class="fs-3 fw-bold text-warning mt-1">{{ $summaryCounts['demo'] }}</div>
                        <div class="small text-muted">Free trial users</div>
                    </div>
                    <div class="md-glass-icon grad-amber"><i class="bi bi-gift-fill"></i></div>
                </div>
            </a>
        </div>

        <div class="col">
            <a href="{{ route('admin.shops.index', array_filter(['plan_filter' => 'none', 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search ?: null])) }}"
               class="glass-card glass-kpi shop-filter-card p-3 h-100 {{ $planFilter === 'none' ? 'active-filter' : '' }}">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">No Plan Yet</div>
                        <div class="fs-3 fw-bold text-danger mt-1">{{ $summaryCounts['none'] }}</div>
                        <div class="small text-muted">Unlicensed shops</div>
                    </div>
                    <div class="md-glass-icon grad-rose"><i class="bi bi-exclamation-circle-fill"></i></div>
                </div>
            </a>
        </div>

        <div class="col">
            <a href="{{ route('admin.shops.index', array_filter(['plan_filter' => 'pending_onboarding', 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search ?: null])) }}"
               class="glass-card glass-kpi shop-filter-card p-3 h-100 {{ $planFilter === 'pending_onboarding' ? 'active-filter' : '' }}">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Pending Setup</div>
                        <div class="fs-3 fw-bold text-primary mt-1">{{ $summaryCounts['pending_onboarding'] }}</div>
                        <div class="small text-muted">Drop-off signups</div>
                    </div>
                    <div class="md-glass-icon grad-indigo"><i class="bi bi-person-lines-fill"></i></div>
                </div>
            </a>
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="{{ route('admin.shops.index') }}" class="glass-card p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold mb-1">Search Shop / Owner / City</label>
                <input type="text" name="q" class="form-control form-control-sm" value="{{ $search }}" placeholder="Search by shop name, owner, mobile, email or city...">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Plan Filter</label>
                <select name="plan_filter" class="form-select form-select-sm">
                    <option value="all" @selected($planFilter === 'all')>All Plans</option>
                    <option value="paid" @selected($planFilter === 'paid')>Plan Purchased (Paid)</option>
                    <option value="demo" @selected($planFilter === 'demo')>Demo Plan (Trial)</option>
                    <option value="none" @selected($planFilter === 'none')>No Plan Yet</option>
                    <option value="pending_onboarding" @selected($planFilter === 'pending_onboarding')>Pending Setup (Registered Only)</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Shop Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="all" @selected($statusFilter === 'all')>All Status</option>
                    <option value="active" @selected($statusFilter === 'active')>Active Only</option>
                    <option value="suspended" @selected($statusFilter === 'suspended')>Suspended</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill flex-grow-1 fw-semibold">Filter</button>
                @if($planFilter !== 'all' || $statusFilter !== 'all' || $search !== '')
                    <a href="{{ route('admin.shops.index') }}" class="btn btn-light border btn-sm rounded-pill">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <!-- Glass Shops / Pending Onboarding Table -->
    <div class="glass-card p-4">
        @if($planFilter === 'pending_onboarding' && $pendingUsers)
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h6 class="fw-bold mb-0">
                        Registered Users — Pending Shop Onboarding
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">{{ $pendingUsers->total() }}</span>
                    </h6>
                    <div class="small text-muted">Users who registered an account but left before completing Shop Details. Not counted in All Shops until onboarding completes.</div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table glass-shops-table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Contact Details</th>
                            <th>Registered</th>
                            <th>Account Status</th>
                            <th class="text-end">Follow-up &amp; Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingUsers as $pUser)
                            @php
                                $digits = preg_replace('/\D+/', '', (string) ($pUser->phone ?? ''));
                                $waDigits = strlen($digits) === 10 ? ('91' . $digits) : $digits;
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><span class="text-muted fw-normal">#{{ $pUser->id }}</span> {{ $pUser->name }}</div>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Shop Details Incomplete</span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $pUser->phone ?: 'No phone' }}</div>
                                    <div class="text-muted" style="font-size: 0.76rem;">{{ $pUser->email }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $pUser->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div>
                                    <div class="text-muted" style="font-size: 0.76rem;">{{ $pUser->created_at?->diffForHumans() }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $pUser->is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                        {{ $pUser->is_active ? 'ACTIVE' : 'INACTIVE' }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.shops.pending-users.show', $pUser) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 me-1">
                                        <i class="bi bi-eye me-1"></i>View
                                    </a>
                                    @if(!empty($digits))
                                        <a href="tel:{{ $pUser->phone }}" class="btn btn-outline-secondary btn-sm rounded-pill px-2 me-1" title="Call">
                                            <i class="bi bi-telephone"></i>
                                        </a>
                                        <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm rounded-pill px-2 me-1" title="WhatsApp">
                                            <i class="bi bi-whatsapp"></i>
                                        </a>
                                    @endif
                                    <form method="POST" action="{{ route('admin.shops.pending-users.destroy', $pUser) }}" class="d-inline"
                                          onsubmit="return confirm('Remove incomplete signup {{ addslashes($pUser->name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No pending onboarding users found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $pendingUsers->links() }}</div>
        @else
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0">
                @if($planFilter === 'paid')
                    Plan Purchased Shops
                @elseif($planFilter === 'demo')
                    Demo Plan Shops
                @elseif($planFilter === 'none')
                    Unlicensed Shops
                @else
                    All Registered Shops
                @endif
                <span class="badge bg-light text-dark border ms-1">{{ $shops->total() }}</span>
            </h6>
        </div>

        <div class="table-responsive">
            <table class="table glass-shops-table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>ID / Shop</th>
                        <th>Owner &amp; Contact</th>
                        <th>Plan &amp; License</th>
                        <th>Orders / Printers</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($shops as $shop)
                        @php
                            $lic = $shop->latestLicense;
                            $isDemo = $lic && ($lic->type === 'trial' || (bool) ($lic->plan?->is_demo));
                            $isPaid = $lic && !$isDemo;
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><span class="text-muted fw-normal">#{{ $shop->id }}</span> {{ $shop->name }}</div>
                                <div class="text-muted" style="font-size: 0.76rem;">
                                    <code>{{ $shop->slug }}</code> &bull; {{ $shop->city }}, {{ $shop->state }}
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $shop->owner?->name }}</div>
                                <div class="text-muted" style="font-size: 0.76rem;">{{ $shop->email ?? $shop->owner?->email }} &bull; {{ $shop->mobile }}</div>
                            </td>
                            <td>
                                @if($isPaid)
                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-patch-check-fill me-1"></i>Plan Purchased: {{ $lic->plan?->name ?? 'Paid' }}
                                    </span>
                                    <div class="text-muted mt-1" style="font-size: 0.74rem;">
                                        {{ ucfirst((string) $lic->type) }} &bull; {{ $lic->status }}
                                        @if($lic->expires_at)
                                            &bull; Exp: {{ $lic->expires_at->format('d M Y') }}
                                        @elseif($lic->type === 'lifetime')
                                            &bull; Lifetime
                                        @endif
                                    </div>
                                @elseif($isDemo)
                                    <span class="badge rounded-pill bg-warning-subtle text-dark border border-warning-subtle">
                                        <i class="bi bi-gift-fill text-warning me-1"></i>Demo Plan: {{ $lic->plan?->name ?? 'Trial' }}
                                    </span>
                                    <div class="text-muted mt-1" style="font-size: 0.74rem;">
                                        {{ $lic->status }}
                                        @if($lic->expires_at)
                                            &bull; Exp: {{ $lic->expires_at->format('d M Y') }}
                                        @endif
                                    </div>
                                @else
                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary border">No Active Plan</span>
                                @endif
                            </td>
                            <td>
                                <span class="fw-semibold">{{ $shop->orders_count }}</span> orders
                                <span class="text-muted">&bull; {{ $shop->printers_count }} printer(s)</span>
                            </td>
                            <td>
                                <span class="badge rounded-pill {{ $shop->status === 'active' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' }}">
                                    {{ ucfirst($shop->status) }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.shops.show', $shop) }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 me-1">
                                    <i class="bi bi-eye me-1"></i>View
                                </a>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm rounded-pill px-3 me-1"
                                        onclick="openResetOnlineModal({{ $shop->id }}, @js($shop->name), {{ (int) ($shop->online_orders_count ?? 0) }}, {{ (float) ($onlineRevenueMap[$shop->id] ?? 0) }}, @js(route('admin.shops.reset-online.send-otp', $shop)), @js(route('admin.shops.reset-online.confirm', $shop)))">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Online
                                </button>
                                <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-warning btn-sm rounded-pill px-3">{{ $shop->status === 'suspended' ? 'Activate' : 'Suspend' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No shops match your selected filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $shops->links() }}</div>
        @endif
    </div>
</div>

<!-- Reset Online Transactions Modal with Email OTP -->
<div class="modal fade" id="resetOnlineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-shield-exclamation me-2"></i>Reset Online Transactions
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="resetOnlineForm" action="">
                @csrf
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Clear online demo orders, payments, online revenue entries, and settlements for <strong id="resetShopName"></strong>.
                        <span class="text-success fw-semibold">Cash orders, printers, agent license, KYC, and pricing remain safe.</span>
                    </p>

                    <div class="row g-2 mb-3 text-center">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Online Orders</div>
                                <div class="fw-bold fs-6" id="resetOnlineOrdersCount">0</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Online Revenue</div>
                                <div class="fw-bold fs-6 text-primary" id="resetOnlineRevenueAmt">₹0.00</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason</label>
                        <input type="text" name="reset_reason" class="form-control form-control-sm" value="Onboarding live demo cleanup" required>
                    </div>

                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="small">
                                <strong>Step 1:</strong> Send 6-digit OTP to<br>
                                <code>sonusagarpoly@gmail.com</code>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="sendResetOtpBtn" onclick="sendShopResetOtp()">
                                <i class="bi bi-envelope-check me-1"></i>Send OTP
                            </button>
                        </div>
                        <div id="resetOtpStatusMsg" class="small mt-2 d-none"></div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Step 2: Enter 6-Digit Email OTP</label>
                        <input type="text" name="otp" id="resetOtpInput" class="form-control form-control-sm" maxlength="6" pattern="\d{6}" placeholder="Enter 6-digit OTP from sonusagarpoly@gmail.com" required>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold" id="confirmResetSubmitBtn">
                        <i class="bi bi-trash3 me-1"></i>Verify OTP &amp; Reset Online Records
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let currentSendOtpUrl = '';

    function openResetOnlineModal(shopId, shopName, onlineOrders, onlineRevenue, sendOtpUrl, confirmUrl) {
        currentSendOtpUrl = sendOtpUrl;
        document.getElementById('resetShopName').textContent = shopName;
        document.getElementById('resetOnlineOrdersCount').textContent = String(onlineOrders);
        document.getElementById('resetOnlineRevenueAmt').textContent = '₹' + Number(onlineRevenue || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('resetOnlineForm').setAttribute('action', confirmUrl);
        document.getElementById('resetOtpInput').value = '';
        const msgEl = document.getElementById('resetOtpStatusMsg');
        msgEl.className = 'small mt-2 d-none';
        msgEl.textContent = '';

        const modalEl = document.getElementById('resetOnlineModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    async function sendShopResetOtp() {
        if (!currentSendOtpUrl) return;
        const btn = document.getElementById('sendResetOtpBtn');
        const msgEl = document.getElementById('resetOtpStatusMsg');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';
        msgEl.className = 'small mt-2 d-none';

        try {
            const res = await fetch(currentSendOtpUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            if (res.ok && data.success) {
                msgEl.className = 'small mt-2 text-success fw-semibold';
                msgEl.textContent = data.message;
                document.getElementById('resetOtpInput').focus();
            } else {
                msgEl.className = 'small mt-2 text-danger fw-semibold';
                msgEl.textContent = data.message || 'Could not send OTP.';
            }
        } catch (err) {
            msgEl.className = 'small mt-2 text-danger fw-semibold';
            msgEl.textContent = 'Network error while sending OTP.';
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-envelope-check me-1"></i>Resend OTP';
        }
    }
</script>
@endsection
