@extends('layouts.shop')

@section('title', 'Customers – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Shop Customers</h3>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr><th>Name</th><th>Mobile</th><th>Total Orders</th><th>Total Spending</th></tr>
                </thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr>
                            <td class="fw-semibold">{{ $customer->name ?? 'Guest' }}</td>
                            <td>{{ $customer->mobile ?? '-' }}</td>
                            <td>{{ $customer->total_orders }}</td>
                            <td>₹{{ number_format((float) $customer->total_spent, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No customers recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $customers->links() }}</div>
    </div>
</div>
@endsection
