@extends('layouts.app')

@section('title', 'Order Tracking – ' . $order->order_number)

@section('content')
<div class="container py-4" style="max-width: 680px;">
    <div class="card card-pk p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <span class="text-muted small">Order Number</span>
                <h4 class="fw-bold mb-0">{{ $order->order_number }}</h4>
            </div>
            <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }} text-uppercase">
                {{ $order->payment_status }}
            </span>
        </div>
        <p class="text-muted small mb-0">{{ $order->shop?->name }} &middot; Total: <strong>₹{{ number_format((float) $order->total_amount, 2) }}</strong></p>
        @if($order->invoice)
            <p class="text-muted small mb-0 mt-1">Receipt / Invoice: <code>{{ $order->invoice->invoice_number }}</code></p>
        @endif
    </div>

    <div class="card card-pk p-4">
        <h5 class="fw-bold mb-3">Print Job Status</h5>
        @forelse($order->printJobs as $job)
            <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center">
                <div>
                    <div class="fw-semibold">{{ $job->job_uid }}</div>
                    <div class="small text-muted">{{ $job->pages_count }} page(s) &times; {{ $job->copies }} cop(y/ies)</div>
                </div>
                <span class="badge bg-primary" id="jobStatusBadge">{{ $job->status }}</span>
            </div>
        @empty
            <p class="text-muted small mb-0">Print job will be queued once payment is verified.</p>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
<script>
const orderNum = @json($order->order_number);
const API_BASE = @json(url('/api/v1'));
setInterval(async () => {
    try {
        const res = await fetch(`${API_BASE}/orders/${orderNum}/status`);
        const json = await res.json();
        if (json.success && json.data.print_jobs.length > 0) {
            const badge = document.getElementById('jobStatusBadge');
            if (badge) badge.textContent = json.data.print_jobs[0].status;
        }
    } catch (e) {}
}, 5000);
</script>
@endpush
