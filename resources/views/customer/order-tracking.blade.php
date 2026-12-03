@extends('layouts.app')

@section('title', 'Order Tracking – ' . $order->order_number)

@section('content')
@php
    $isCash = ($order->payment_mode ?? 'online') === 'cash';
    $job = $order->printJobs->first();

    $statusText = 'Order Submitted';
    if ($isCash) {
        if ($order->approval_status === 'rejected' || $order->status === 'rejected') {
            $statusText = 'Rejected';
        } elseif ($order->status === 'cancelled') {
            $statusText = 'Cancelled';
        } elseif ($order->approval_status === 'pending') {
            $statusText = 'Awaiting Shopkeeper Approval (Cash Payment Pending)';
        } elseif ($job) {
            $statusText = match ($job->status) {
                'QUEUED' => 'Payment Confirmed & Approved for Printing',
                'ASSIGNED', 'DOWNLOADING', 'PRINTING' => 'Printing',
                'SUBMITTED_TO_SPOOLER', 'COMPLETED' => 'Completed',
                'FAILED' => 'Print Failed',
                default => 'Approved for Printing',
            };
        } else {
            $statusText = 'Payment Confirmed';
        }
    } else {
        if ($order->payment_status === 'pending') {
            $statusText = 'Payment Processing';
        } elseif ($order->payment_status === 'failed') {
            $statusText = 'Payment Failed';
        } elseif ($job) {
            $statusText = match ($job->status) {
                'QUEUED' => 'Payment Confirmed & Approved for Printing',
                'ASSIGNED', 'DOWNLOADING', 'PRINTING' => 'Printing',
                'SUBMITTED_TO_SPOOLER', 'COMPLETED' => 'Completed',
                'FAILED' => 'Print Failed',
                default => 'Approved for Printing',
            };
        } else {
            $statusText = 'Payment Confirmed';
        }
    }
@endphp

<div class="container py-4" style="max-width: 680px;">
    @if($isCash && $order->print_code)
        <div class="card card-pk p-4 mb-4 text-center border border-2 border-dark">
            <div class="small text-uppercase text-muted fw-bold">Your Cash Print Code</div>
            <div class="display-5 fw-bold text-dark my-1 user-select-all" id="trackPrintCode">{{ $order->print_code }}</div>
            <div>
                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill" onclick="navigator.clipboard?.writeText(document.getElementById('trackPrintCode').textContent)">
                    <i class="bi bi-clipboard me-1"></i> Copy Print Code
                </button>
            </div>
        </div>
    @endif

    <div class="card card-pk p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <span class="text-muted small">Order Number</span>
                <h4 class="fw-bold mb-0">{{ $order->order_number }}</h4>
            </div>
            <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }} text-uppercase" id="paymentStatusBadge">
                {{ $order->payment_status }}
            </span>
        </div>
        <p class="text-muted small mb-1">{{ $order->shop?->name }} &middot; Mode: <strong class="text-uppercase">{{ $order->payment_mode ?: 'online' }}</strong> &middot; Total: <strong>₹{{ number_format((float) $order->total_amount, 2) }}</strong></p>
        <p class="fw-semibold text-primary mb-0" id="humanStatusText">{{ $statusText }}</p>

        @if($order->approval_status === 'rejected' && $order->rejection_reason)
            <div class="alert alert-danger small mt-3 mb-0">
                <strong>Rejection Reason:</strong> {{ $order->rejection_reason }}
            </div>
        @endif

        @if($order->invoice)
            <p class="text-muted small mb-0 mt-2">Receipt / Invoice: <code>{{ $order->invoice->invoice_number }}</code></p>
        @endif
    </div>

    <div class="card card-pk p-4">
        <h5 class="fw-bold mb-3">Print Job Status</h5>
        @forelse($order->printJobs as $j)
            <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center">
                <div>
                    <div class="fw-semibold">{{ $j->job_uid }}</div>
                    <div class="small text-muted">{{ $j->pages_count }} page(s) &times; {{ $j->copies }} cop(y/ies)</div>
                </div>
                <span class="badge bg-primary" id="jobStatusBadge">{{ $j->status }}</span>
            </div>
        @empty
            <p class="text-muted small mb-0" id="noJobNotice">
                @if($isCash && $order->approval_status === 'pending')
                    Your document has been submitted. Show Print Code <strong>{{ $order->print_code }}</strong> to the shopkeeper and pay ₹{{ number_format((float) $order->total_amount, 2) }} at the counter. Printing will start after shopkeeper approval.
                @elseif($order->approval_status === 'rejected')
                    This order was rejected and will not be printed.
                @else
                    Print job will be queued once payment is verified.
                @endif
            </p>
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
        if (!json.success) return;
        const d = json.data;
        const pBadge = document.getElementById('paymentStatusBadge');
        if (pBadge && d.payment_status) pBadge.textContent = d.payment_status;
        if (d.print_jobs && d.print_jobs.length > 0) {
            const badge = document.getElementById('jobStatusBadge');
            if (badge) {
                badge.textContent = d.print_jobs[0].status;
            } else {
                window.location.reload();
            }
        }
    } catch (e) {}
}, 5000);
</script>
@endpush
