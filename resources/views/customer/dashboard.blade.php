@extends('layouts.app')

@section('title', 'Customer Portal – ' . ($brandName ?? 'EazyPrynt') . '')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-1">Customer Printing Portal</h3>
            <p class="text-muted mb-0">Welcome, {{ auth()->user()->name }} &middot; Role: <span class="badge bg-success">{{ auth()->user()->role?->name }}</span></p>
        </div>
    </div>
    <div class="card card-pk p-4">
        <p class="mb-0 text-muted">Phase 1 Foundation active. Scan a shop's QR code to upload documents, preview pages, pay online, and track print jobs.</p>
    </div>
</div>
@endsection
