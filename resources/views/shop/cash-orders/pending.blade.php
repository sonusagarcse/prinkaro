@extends('layouts.shop')

@section('title', 'Pending Cash Orders – ' . $shop->name)

@section('content')
<style>
    .cash-mob-stats {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        gap: 8px;
        padding-bottom: 4px;
        max-width: 100%;
        width: 100%;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
    }
    .cash-mob-stats::-webkit-scrollbar { display: none; }
    .cash-mob-stat-pill {
        flex: 0 0 auto;
        min-width: 92px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 9px 12px;
        text-align: center;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }
    .cash-mob-stat-pill .stat-label {
        font-size: 0.66rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        white-space: nowrap;
    }
    .cash-mob-stat-pill .stat-val {
        font-size: 1.25rem;
        font-weight: 800;
        line-height: 1.15;
        margin-top: 2px;
        font-variant-numeric: tabular-nums;
    }
    #cashOrdersMobileList {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        width: 100%;
        max-width: 100%;
    }
    .cash-mob-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 14px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        box-sizing: border-box;
    }
    .cash-chip {
        display: inline-flex;
        align-items: center;
        padding: 3px 8px;
        border-radius: 999px;
        font-size: 0.7rem;
        font-weight: 700;
        background: #f1f5f9;
        color: #334155;
    }
    .cash-chip-color {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .cash-chip-paid {
        background: #dcfce7;
        color: #15803d;
    }
    .min-w-0 { min-width: 0 !important; }
    @media (max-width: 767.98px) {
        #cashFilterCard .form-control,
        #cashFilterCard .form-select {
            font-size: 15px;
            min-height: 40px;
            border-radius: 10px;
        }
        #cashFilterCard button[type="submit"] {
            min-height: 40px;
            border-radius: 10px;
            font-weight: 600;
        }
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 mb-md-4">
    <div>
        <h4 class="fw-bold mb-0 mb-md-1">Pending Cash Orders</h4>
        <p class="text-muted small mb-0 d-none d-sm-block">Review cash print requests, collect payment at the counter, and approve printing.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 px-md-3 py-2 rounded-pill" id="liveCashBadge">
            <span class="spinner-grow spinner-grow-sm me-1" style="width: 7px; height: 7px;" role="status"></span>
            <span class="d-none d-sm-inline">Live Auto-Refresh</span>
            <span class="d-sm-none">Live</span>
        </span>
    </div>
</div>

<!-- Mobile Compact Horizontal Stats Strip (Android) -->
<div class="cash-mob-stats d-md-none mb-3">
    <div class="cash-mob-stat-pill" style="border-bottom: 3px solid #f59e0b;">
        <div class="stat-label">Pending</div>
        <div class="stat-val text-warning" id="mcnt-pending">{{ $counters['pending'] }}</div>
    </div>
    <div class="cash-mob-stat-pill">
        <div class="stat-label">Total</div>
        <div class="stat-val text-dark" id="mcnt-total">{{ $counters['total'] }}</div>
    </div>
    <div class="cash-mob-stat-pill">
        <div class="stat-label">Approved</div>
        <div class="stat-val text-success" id="mcnt-approved">{{ $counters['approved'] }}</div>
    </div>
    <div class="cash-mob-stat-pill">
        <div class="stat-label">Printing</div>
        <div class="stat-val text-primary" id="mcnt-printing">{{ $counters['printing'] }}</div>
    </div>
    <div class="cash-mob-stat-pill">
        <div class="stat-label">Done</div>
        <div class="stat-val text-success" id="mcnt-completed">{{ $counters['completed'] }}</div>
    </div>
    <div class="cash-mob-stat-pill">
        <div class="stat-label">Rejected</div>
        <div class="stat-val text-danger" id="mcnt-rejected">{{ $counters['rejected'] }}</div>
    </div>
</div>

<!-- Desktop Stats Grid (unchanged) -->
<div class="row g-3 mb-4 d-none d-md-flex">
    <div class="col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Total Cash</div><div class="fs-4 fw-bold" id="cnt-total">{{ $counters['total'] }}</div></div></div>
    <div class="col-md-4 col-xl-2"><div class="md-card p-3 border-start border-4 border-warning"><div class="small text-muted">Pending Approval</div><div class="fs-4 fw-bold text-warning" id="cnt-pending">{{ $counters['pending'] }}</div></div></div>
    <div class="col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Approved</div><div class="fs-4 fw-bold text-success" id="cnt-approved">{{ $counters['approved'] }}</div></div></div>
    <div class="col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Printing</div><div class="fs-4 fw-bold text-primary" id="cnt-printing">{{ $counters['printing'] }}</div></div></div>
    <div class="col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Completed</div><div class="fs-4 fw-bold text-success" id="cnt-completed">{{ $counters['completed'] }}</div></div></div>
    <div class="col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Rejected</div><div class="fs-4 fw-bold text-danger" id="cnt-rejected">{{ $counters['rejected'] }}</div></div></div>
</div>

<div class="md-card p-3 mb-3 mb-md-4" id="cashFilterCard">
    <form method="GET" action="{{ route('shop.cash-orders.pending') }}" class="row g-2 align-items-center">
        <div class="col-12 col-md-5">
            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search Print Code, Order ID, Document, Customer...">
        </div>
        <div class="col-6 col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="pending" @selected($filter === 'pending')>Pending Approval</option>
                <option value="approved" @selected($filter === 'approved')>Approved</option>
                <option value="printing" @selected($filter === 'printing')>Printing</option>
                <option value="completed" @selected($filter === 'completed')>Completed</option>
                <option value="rejected" @selected($filter === 'rejected')>Rejected</option>
                <option value="cancelled" @selected($filter === 'cancelled')>Cancelled</option>
                <option value="all" @selected($filter === 'all')>All Cash Orders</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="sort" class="form-select form-select-sm">
                <option value="newest" @selected($sort === 'newest')>Newest First</option>
                <option value="oldest" @selected($sort === 'oldest')>Oldest First</option>
                <option value="highest_amount" @selected($sort === 'highest_amount')>Highest Amount</option>
                <option value="lowest_amount" @selected($sort === 'lowest_amount')>Lowest Amount</option>
            </select>
        </div>
        <div class="col-12 col-md-2 d-grid">
            <button type="submit" class="btn btn-dark btn-sm">Apply Filter</button>
        </div>
    </form>
</div>

<!-- Mobile App-Style Cards (Android) -->
<div class="d-md-none mb-3" id="cashOrdersMobileList">
    @include('shop.cash-orders._cards', ['orders' => $orders])
</div>
@if($orders->hasPages())
    <div class="d-md-none mb-4">{{ $orders->links() }}</div>
@endif

<!-- Desktop Table (unchanged) -->
<div class="md-card overflow-hidden d-none d-md-block">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Print Code</th>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Document</th>
                    <th>Pages / Copies</th>
                    <th>Settings</th>
                    <th>Total</th>
                    <th>Submitted</th>
                    <th>Payment</th>
                    <th>Approval</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="cashOrdersTbody">
                @include('shop.cash-orders._rows', ['orders' => $orders])
            </tbody>
        </table>
    </div>
    @if($orders->hasPages())
        <div class="p-3 border-top">{{ $orders->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const tbody = document.getElementById('cashOrdersTbody');
    const mobileList = document.getElementById('cashOrdersMobileList');
    if (!tbody && !mobileList) return;

    const currentPage = Number(new URLSearchParams(window.location.search).get('page') || 1);
    if (currentPage > 1) return;

    let polling = false;
    @php
        $cashPollUrl = route('shop.cash-orders.pending', ['partial' => 1, 'status' => $filter, 'q' => $search, 'sort' => $sort]);
    @endphp
    const pollUrl = @json($cashPollUrl);

    setInterval(async () => {
        if (polling || document.hidden) return;
        polling = true;
        try {
            const res = await fetch(pollUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.counters) {
                ['total', 'pending', 'approved', 'printing', 'completed', 'rejected'].forEach((k) => {
                    const el = document.getElementById(`cnt-${k}`);
                    if (el && data.counters[k] !== undefined) el.textContent = data.counters[k];
                    const mel = document.getElementById(`mcnt-${k}`);
                    if (mel && data.counters[k] !== undefined) mel.textContent = data.counters[k];
                });
            }
            if (tbody && typeof data.rows_html === 'string' && tbody.innerHTML !== data.rows_html) {
                tbody.innerHTML = data.rows_html;
            }
            if (mobileList && typeof data.cards_html === 'string' && mobileList.innerHTML !== data.cards_html) {
                mobileList.innerHTML = data.cards_html;
            }
        } catch (e) {
        } finally {
            polling = false;
        }
    }, 3000);
})();
</script>
@endpush
