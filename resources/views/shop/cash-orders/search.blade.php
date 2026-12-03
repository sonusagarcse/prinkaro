@extends('layouts.shop')

@section('title', 'Search Print Code – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">Search Print Code</h4>
        <p class="text-muted small mb-0">Ask the customer for their Print Code to review their document, collect cash, and approve printing.</p>
    </div>
    <a href="{{ route('shop.cash-orders.pending') }}" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-list-ul me-1"></i> Pending Cash Orders
    </a>
</div>

<div class="md-card p-4 mb-4">
    <form method="POST" action="{{ route('shop.cash-orders.search.submit') }}" class="row g-2 align-items-center">
        @csrf
        <div class="col-md-8">
            <div class="input-group input-group-lg">
                <span class="input-group-text bg-light"><i class="bi bi-upc-scan"></i></span>
                <input type="text" name="code" id="printCodeInput" value="{{ $code }}" class="form-control fw-bold text-uppercase" placeholder="Enter Customer Print Code (e.g. PK-729184)" autofocus required>
            </div>
        </div>
        <div class="col-6 col-md-2 d-grid">
            <button type="submit" class="btn btn-pk-primary btn-lg">
                <i class="bi bi-search me-1"></i> Search
            </button>
        </div>
        <div class="col-6 col-md-2 d-grid">
            <a href="{{ route('shop.cash-orders.search') }}" class="btn btn-outline-secondary btn-lg">Clear</a>
        </div>
    </form>
</div>

@if($searchResult !== null)
    @php
        $order = $searchResult['order'];
        $statusKey = $searchResult['status_key'];
        $alertClass = match ($statusKey) {
            'pending' => 'alert-success',
            'approved', 'printing', 'completed' => 'alert-info',
            'rejected', 'cancelled', 'invalid', 'not_cash' => 'alert-warning',
            default => 'alert-secondary',
        };
    @endphp
    <div class="alert {{ $alertClass }} border-0 shadow-sm p-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h5 class="fw-bold mb-1">{{ $searchResult['message'] }}</h5>
                @if($order)
                    <div class="small">
                        Print Code: <strong>{{ $order->print_code }}</strong> &middot;
                        Order: <strong>{{ $order->order_number }}</strong> &middot;
                        Amount: <strong>₹{{ number_format((float) $order->total_amount, 2) }}</strong>
                    </div>
                @endif
            </div>
            @if($order && $statusKey !== 'not_cash')
                <a href="{{ route('shop.cash-orders.show', $order) }}" class="btn btn-dark px-4">
                    <i class="bi bi-eye me-1"></i> Open Order Review
                </a>
            @endif
        </div>
    </div>
@endif
@endsection
