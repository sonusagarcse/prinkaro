@extends('layouts.shop')

@section('title', 'Payments & Refunds – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Payments &amp; Receipts</h3>
            <p class="text-muted small mb-0">{{ $shop->name }} &bull; Successful Paid Online Payments Only</p>
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>

    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Gateway Payment ID</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Paid At</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr>
                            <td class="fw-semibold">{{ $payment->order?->order_number }}</td>
                            <td><code>{{ $payment->gateway_payment_id ?? '-' }}</code></td>
                            <td>₹{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>
                                <span class="badge {{ $payment->status === 'success' ? 'bg-success' : ($payment->status === 'refunded' ? 'bg-info' : 'bg-warning text-dark') }}">
                                    {{ strtoupper($payment->status) }}
                                </span>
                            </td>
                            <td>{{ $payment->paid_at?->format('d M Y H:i') ?? '-' }}</td>
                            <td class="text-end">
                                @if($payment->status === 'success')
                                    <form method="POST" action="{{ route('shop.payments.refund', $payment) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Issue full Razorpay refund?')">Refund</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $payments->links() }}</div>
    </div>
</div>
@endsection
