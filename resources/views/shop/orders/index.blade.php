@extends('layouts.shop')

@section('title', 'Orders – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Shop Orders</h3>
            @if(!($allowCustomerHistory ?? true))
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mt-1">Showing Last 7 Days (Upgrade to Professional for Full Customer History)</span>
            @endif
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Source</th>
                        <th>Customer</th>
                        <th>Document</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td class="fw-semibold">{{ $order->order_number }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $order->source }}</span></td>
                            <td>{{ $order->customer?->name ?? 'Guest' }}</td>
                            <td>{{ $order->items->first()?->document?->original_name ?? '-' }}</td>
                            <td>₹{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td>
                                @php
                                    $isCash = strtolower((string) ($order->payment_method ?: $order->payment_mode)) === 'cash';
                                @endphp
                                <span class="badge {{ $isCash ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }} me-1">
                                    {{ $isCash ? 'Cash' : 'Online' }}
                                </span>
                                <span class="badge bg-success">Paid</span>
                            </td>
                            <td>{{ $order->status }}</td>
                            <td>{{ $order->created_at?->format('d M H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $orders->links() }}</div>
    </div>
</div>
@endsection
