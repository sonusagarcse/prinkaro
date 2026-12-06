@extends('layouts.shop')

@section('title', 'Pending Cash Orders – ' . $shop->name)

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Pending Cash Orders</h4>
        <p class="text-muted small mb-0">Review cash print requests, collect payment at the counter, and approve printing.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill" id="liveCashBadge">
            <span class="spinner-grow spinner-grow-sm me-1" style="width: 8px; height: 8px;" role="status"></span>
            Live Auto-Refresh
        </span>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Total Cash</div><div class="fs-4 fw-bold" id="cnt-total">{{ $counters['total'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3 border-start border-4 border-warning"><div class="small text-muted">Pending Approval</div><div class="fs-4 fw-bold text-warning" id="cnt-pending">{{ $counters['pending'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Approved</div><div class="fs-4 fw-bold text-success" id="cnt-approved">{{ $counters['approved'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Printing</div><div class="fs-4 fw-bold text-primary" id="cnt-printing">{{ $counters['printing'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Completed</div><div class="fs-4 fw-bold text-success" id="cnt-completed">{{ $counters['completed'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Rejected</div><div class="fs-4 fw-bold text-danger" id="cnt-rejected">{{ $counters['rejected'] }}</div></div></div>
</div>

<div class="md-card p-3 mb-4">
    <form method="GET" action="{{ route('shop.cash-orders.pending') }}" class="row g-2 align-items-center">
        <div class="col-md-5">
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
        <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-dark btn-sm">Apply Filter</button>
        </div>
    </form>
</div>

<div class="md-card overflow-hidden">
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
    if (!tbody) return;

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
                });
            }
            if (typeof data.rows_html === 'string' && tbody.innerHTML !== data.rows_html) {
                tbody.innerHTML = data.rows_html;
            }
        } catch (e) {
        } finally {
            polling = false;
        }
    }, 3000);
})();
</script>
@endpush
