@extends('layouts.shop')

@section('title', 'Pending Cash Orders – ' . $shop->name)

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Pending Cash Orders</h4>
        <p class="text-muted small mb-0">Review cash print requests, collect payment at the counter, and approve printing.</p>
    </div>
    <a href="{{ route('shop.cash-orders.search') }}" class="btn btn-pk-primary btn-sm">
        <i class="bi bi-search me-1"></i> Search Print Code
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Total Cash</div><div class="fs-4 fw-bold">{{ $counters['total'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3 border-start border-4 border-warning"><div class="small text-muted">Pending Approval</div><div class="fs-4 fw-bold text-warning">{{ $counters['pending'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Approved</div><div class="fs-4 fw-bold text-success">{{ $counters['approved'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Printing</div><div class="fs-4 fw-bold text-primary">{{ $counters['printing'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Completed</div><div class="fs-4 fw-bold text-success">{{ $counters['completed'] }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-2"><div class="md-card p-3"><div class="small text-muted">Rejected</div><div class="fs-4 fw-bold text-danger">{{ $counters['rejected'] }}</div></div></div>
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
            <tbody>
                @forelse($orders as $order)
                    @php
                        $item = $order->items->first();
                        $doc = $item?->document;
                        $cfg = $item?->settings;
                    @endphp
                    <tr>
                        <td><span class="badge bg-dark fs-6">{{ $order->print_code }}</span></td>
                        <td class="fw-semibold">{{ $order->order_number }}</td>
                        <td>
                            <div>{{ $order->customer?->name ?? 'Guest' }}</div>
                            @if($order->customer?->mobile)
                                <div class="text-muted">{{ $order->customer->mobile }}</div>
                            @endif
                        </td>
                        <td class="text-truncate" style="max-width: 170px;">{{ $doc?->original_name ?? '-' }}</td>
                        <td>{{ $item?->pages_count ?? 1 }}p &times; {{ $item?->copies ?? 1 }}</td>
                        <td>{{ strtoupper($cfg?->paper_size ?? 'A4') }} &bull; {{ strtoupper($cfg?->print_mode ?? 'bw') }} &bull; {{ ucfirst($cfg?->print_side ?? 'single') }}</td>
                        <td class="fw-bold">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                        <td>{{ $order->created_at?->format('d M, h:i A') }}</td>
                        <td>
                            <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }} text-uppercase">{{ $order->payment_status }}</span>
                        </td>
                        <td>
                            <span class="badge {{ $order->approval_status === 'approved' ? 'bg-success' : ($order->approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }} text-uppercase">
                                {{ $order->approval_status }}
                            </span>
                        </td>
                        <td>
                            <a href="{{ route('shop.cash-orders.show', $order) }}" class="btn btn-sm btn-primary">
                                Review
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center py-4 text-muted">No cash orders matching this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($orders->hasPages())
        <div class="p-3 border-top">{{ $orders->links() }}</div>
    @endif
</div>
@endsection
