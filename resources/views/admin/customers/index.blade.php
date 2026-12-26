@extends('layouts.admin')

@section('title', 'Customers – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-people-fill text-primary me-2"></i>All Store Customers</h4>
        <p class="text-muted small mb-0">Complete customer directory across every shop with store-wise filtering and CSV export.</p>
    </div>
    <a href="{{ route('admin.customers.export', ['shop_id' => $shopId > 0 ? $shopId : null, 'q' => $search !== '' ? $search : null]) }}" class="btn btn-outline-success btn-sm rounded-pill px-3">
        <i class="bi bi-download me-1"></i>Export CSV
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="glass-card p-3 h-100">
            <div class="small text-muted fw-semibold">Total Customers</div>
            <div class="fs-4 fw-bold text-dark mt-1">{{ number_format($stats['total_customers']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3 h-100">
            <div class="small text-muted fw-semibold">Stores Represented</div>
            <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($stats['stores_count']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3 h-100">
            <div class="small text-muted fw-semibold">Repeat Customers</div>
            <div class="fs-4 fw-bold text-info mt-1">{{ number_format($stats['repeat_customers']) }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-card p-3 h-100">
            <div class="small text-muted fw-semibold">Total Spend</div>
            <div class="fs-4 fw-bold text-success mt-1">₹{{ number_format($stats['total_spent'], 2) }}</div>
        </div>
    </div>
</div>

<div class="glass-card p-3 p-md-4">
    <form method="GET" action="{{ route('admin.customers.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-12 col-md-4">
            <label for="filterShop" class="form-label small fw-semibold mb-1">Filter by Store</label>
            <select id="filterShop" name="shop_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">All Stores</option>
                @foreach($shops as $s)
                    <option value="{{ $s->id }}" @selected($shopId === (int) $s->id)>
                        {{ $s->name }}{{ $s->city ? ' (' . $s->city . ')' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-5">
            <label for="filterQuery" class="form-label small fw-semibold mb-1">Search Customer</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input id="filterQuery" type="text" name="q" class="form-control" value="{{ $search }}" placeholder="Name, mobile, email, or store name...">
            </div>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-pk-primary btn-sm flex-grow-1">Apply Filter</button>
            @if($shopId > 0 || $search !== '')
                <a href="{{ route('admin.customers.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Store</th>
                    <th>Customer Name</th>
                    <th>Mobile</th>
                    <th>Email</th>
                    <th class="text-center">Orders</th>
                    <th class="text-end">Total Spent</th>
                    <th class="text-end">Last Active</th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $customer)
                    @php
                        $orderCount = max((int) $customer->total_orders, (int) ($customer->orders_count ?? 0));
                        $spentAmount = max((float) $customer->total_spent, (float) ($customer->actual_spent ?? 0));
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $customer->shop?->name ?? 'Unknown Store' }}</div>
                            @if($customer->shop?->city)
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $customer->shop->city }}{{ $customer->shop->state ? ', ' . $customer->shop->state : '' }}</div>
                            @endif
                        </td>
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
                        <td colspan="7" class="text-center text-muted py-4">
                            <i class="bi bi-people fs-3 d-block mb-1 opacity-50"></i>
                            No customers found for the selected filter.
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
