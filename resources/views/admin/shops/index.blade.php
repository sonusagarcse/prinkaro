@extends('layouts.admin')

@section('title', 'Manage Shops – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Registered Shops</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr><th>ID / Shop</th><th>Owner &amp; Contact</th><th>City</th><th>Orders</th><th>Printers</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    @foreach($shops as $shop)
                        <tr>
                            <td class="fw-semibold">
                                <span class="text-muted">#{{ $shop->id }}</span> {{ $shop->name }}
                                <div class="text-muted">{{ $shop->slug }}</div>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $shop->owner?->name }}</div>
                                <div class="text-muted">{{ $shop->email ?? $shop->owner?->email }} &bull; {{ $shop->mobile }}</div>
                            </td>
                            <td>{{ $shop->city }}, {{ $shop->state }}</td>
                            <td>{{ $shop->orders_count }}</td>
                            <td>{{ $shop->printers_count }}</td>
                            <td><span class="badge {{ $shop->status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ $shop->status }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.shops.show', $shop) }}" class="btn btn-outline-primary btn-sm me-1">
                                    <i class="bi bi-eye me-1"></i>View
                                </a>
                                <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-warning btn-sm">{{ $shop->status === 'suspended' ? 'Activate' : 'Suspend' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $shops->links() }}</div>
    </div>
</div>
@endsection
