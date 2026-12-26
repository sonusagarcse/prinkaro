@extends('layouts.shop')

@section('title', 'Customers – ' . $shop->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-people text-primary me-2"></i>Customers</h4>
        <p class="text-muted small mb-0">View customers who have saved their details or ordered at <strong>{{ $shop->name }}</strong>.</p>
    </div>
    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
        <i class="bi bi-shield-lock me-1"></i>Your Store Only (View)
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="small text-muted fw-semibold">Total Customers</div>
            <div class="fs-4 fw-bold text-dark mt-1">{{ number_format($stats['total_customers']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="small text-muted fw-semibold">Repeat Customers</div>
            <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($stats['repeat_customers']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="small text-muted fw-semibold">With Email</div>
            <div class="fs-4 fw-bold text-info mt-1">{{ number_format($stats['with_email']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="small text-muted fw-semibold">Total Spent</div>
            <div class="fs-4 fw-bold text-success mt-1">₹{{ number_format($stats['total_spent'], 2) }}</div>
        </div>
    </div>
</div>

<div class="md-card p-3 p-md-4">
    <form method="GET" action="{{ route('shop.customers.index') }}" class="row g-2 align-items-center mb-3">
        <div class="col-12 col-sm-8 col-md-6">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="q" class="form-control" value="{{ $search }}" placeholder="Search by name, mobile, or email...">
            </div>
        </div>
        <div class="col-auto d-flex gap-2">
            <button type="submit" class="btn btn-pk-primary btn-sm px-3">Search</button>
            @if($search !== '')
                <a href="{{ route('shop.customers.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Customer Name</th>
                    <th>Mobile</th>
                    <th>Email</th>
                    <th class="text-center">Orders</th>
                    <th class="text-end">Total Spent</th>
                    <th class="text-end">Last Updated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $customer)
                    @php
                        $orderCount = max((int) $customer->total_orders, (int) ($customer->orders_count ?? 0));
                        $spentAmount = max((float) $customer->total_spent, (float) ($customer->actual_spent ?? 0));
                    @endphp
                    <tr>
                        <td class="fw-semibold text-dark">{{ $customer->name ?: 'Walk-in / Guest' }}</td>
                        <td>
                            @if($customer->mobile)
                                <code>{{ $customer->mobile }}</code>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>{{ $customer->email ?: '-' }}</td>
                        <td class="text-center">
                            <span class="badge {{ $orderCount > 1 ? 'bg-primary' : 'bg-secondary-subtle text-dark' }} rounded-pill px-2">
                                {{ $orderCount }}
                            </span>
                        </td>
                        <td class="text-end fw-semibold text-success">₹{{ number_format($spentAmount, 2) }}</td>
                        <td class="text-end text-muted">{{ $customer->updated_at?->format('d M Y, h:i A') ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            <i class="bi bi-people fs-3 d-block mb-1 opacity-50"></i>
                            {{ $search !== '' ? 'No customers matched your search.' : 'No customers saved yet for your store.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($customers->hasPages())
        <div class="mt-3">
            {{ $customers->links() }}
        </div>
    @endif
</div>
@endsection
