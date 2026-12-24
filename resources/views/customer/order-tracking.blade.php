@extends('layouts.app')

@section('title', 'Order Tracking – ' . $order->order_number)
@section('robots', 'noindex, nofollow')

@section('content')
@php
    $isCash = ($order->payment_mode ?? 'online') === 'cash';
    $jobs = $order->printJobs;
    $job = $jobs->first();
    $allJobsPrinted = $jobs->isNotEmpty() && $jobs->every(fn ($j) => in_array($j->status, ['SUBMITTED_TO_SPOOLER', 'COMPLETED'], true));
    $anyWaitingPrinter = $jobs->contains(fn ($j) => $j->status === 'QUEUED' && ($j->waiting_for_printer || $j->awaiting_confirmation));

    $statusText = 'Order Submitted';
    if ($isCash) {
        if ($order->approval_status === 'rejected' || $order->status === 'rejected') {
            $statusText = 'Rejected';
        } elseif ($order->status === 'cancelled') {
            $statusText = 'Cancelled';
        } elseif ($order->approval_status === 'pending') {
            $statusText = 'Awaiting Shopkeeper Approval (Cash Payment Pending)';
        } elseif ($allJobsPrinted) {
            $statusText = 'Printed Successfully!';
        } elseif ($anyWaitingPrinter) {
            $statusText = 'Queued — Waiting for Compatible Shop Printer';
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
        } elseif ($allJobsPrinted) {
            $statusText = 'Printed Successfully!';
        } elseif ($anyWaitingPrinter) {
            $statusText = 'Payment Confirmed — Waiting for Compatible Shop Printer';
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

        <div class="alert alert-success d-flex align-items-center gap-2 mt-3 mb-0 {{ $allJobsPrinted ? '' : 'd-none' }}" id="printedBanner">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div>
                <strong>Printed Successfully!</strong> Please collect your print from the counter.<br>
                <span class="small">Thank you for shopping at <strong>{{ $order->shop?->name ?? ($brandName ?? 'EazyPrynt') }}</strong> — Visit Again!</span>
            </div>
        </div>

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
            @php
                $isPrinted = in_array($j->status, ['SUBMITTED_TO_SPOOLER', 'COMPLETED'], true);
                $badgeClass = $isPrinted ? 'bg-success' : ($j->status === 'FAILED' ? 'bg-danger' : (($j->waiting_for_printer || $j->awaiting_confirmation) ? 'bg-warning text-dark' : 'bg-primary'));
                $badgeText = $j->awaiting_confirmation ? 'CONFIRM REQUIRED' : ($j->waiting_for_printer ? 'WAITING PRINTER' : $j->status);
            @endphp
            <div class="border rounded p-3 mb-2 d-flex justify-content-between align-items-center" data-job-uid="{{ $j->job_uid }}">
                <div>
                    <div class="fw-semibold">{{ $j->job_uid }}</div>
                    <div class="small text-muted">{{ $j->pages_count }} page(s) &times; {{ $j->copies }} cop(y/ies)</div>
                    <div class="small text-warning-emphasis job-substatus">
                        @if($j->awaiting_confirmation)
                            Printer is back online — awaiting shopkeeper Print Now confirmation
                        @elseif($j->waiting_for_printer)
                            Compatible printer offline at shop — queued safely until printer turns ON
                        @elseif($j->printer)
                            Printer: {{ $j->printer->name }}
                        @endif
                    </div>
                </div>
                <span class="badge {{ $badgeClass }} job-status-badge">{{ $badgeText }}</span>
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

function mapRealtimeStatus(d) {
    const jobs = Array.isArray(d.print_jobs) ? d.print_jobs : [];
    const job = jobs.length > 0 ? jobs[0] : null;
    if (d.approval_status === 'rejected' || d.status === 'rejected') {
        return { text: 'Order Rejected by Shopkeeper', printed: false, done: true };
    }
    if (d.status === 'cancelled') {
        return { text: 'Order Cancelled', printed: false, done: true };
    }
    if (d.payment_mode === 'cash' && d.approval_status === 'pending') {
        return { text: 'Awaiting Shopkeeper Approval (Cash Payment Pending)', printed: false, done: false };
    }
    if (jobs.length > 0) {
        const printedCount = jobs.filter(j => j.status === 'SUBMITTED_TO_SPOOLER' || j.status === 'COMPLETED').length;
        const failedCount = jobs.filter(j => j.status === 'FAILED').length;
        const cancelledCount = jobs.filter(j => j.status === 'CANCELLED').length;
        const confirmCount = jobs.filter(j => j.status === 'QUEUED' && j.awaiting_confirmation).length;
        const waitingCount = jobs.filter(j => j.status === 'QUEUED' && j.waiting_for_printer).length;

        if (printedCount === jobs.length) {
            return { text: 'Printed Successfully!', printed: true, done: true };
        }
        if (printedCount + failedCount + cancelledCount === jobs.length) {
            return { text: failedCount > 0 ? 'Some Print Jobs Failed — Please check with shopkeeper' : 'Order Updated', printed: printedCount > 0, done: true };
        }
        if (confirmCount > 0) {
            return { text: (printedCount > 0 ? `${printedCount} printed • ` : '') + 'Printer back online — waiting for shopkeeper confirmation', printed: false, done: false };
        }
        if (waitingCount > 0) {
            return { text: (printedCount > 0 ? `${printedCount} printed • ` : '') + 'Waiting for compatible shop printer to come online...', printed: false, done: false };
        }
        if (job) {
            switch (job.status) {
                case 'QUEUED': return { text: 'Approved & Queued for Printing...', printed: false, done: false };
                case 'ASSIGNED': return { text: 'Assigned to Printer...', printed: false, done: false };
                case 'DOWNLOADING': return { text: 'Downloading Document to Printer PC...', printed: false, done: false };
                case 'PRINTING': return { text: 'Printing Now...', printed: false, done: false };
                case 'SUBMITTED_TO_SPOOLER':
                case 'COMPLETED': return { text: 'Printed Successfully!', printed: true, done: true };
                case 'FAILED': return { text: 'Print Failed — Please check with shopkeeper', printed: false, done: true };
            }
        }
    }
    if (d.payment_status === 'paid') {
        return { text: 'Payment Confirmed & Preparing Print Job...', printed: false, done: false };
    }
    return { text: 'Payment Processing...', printed: false, done: false };
}

const pollTimer = setInterval(async () => {
    try {
        const res = await fetch(`${API_BASE}/orders/${orderNum}/status`);
        const json = await res.json();
        if (!json.success) return;
        const d = json.data;

        const pBadge = document.getElementById('paymentStatusBadge');
        if (pBadge && d.payment_status) {
            pBadge.textContent = d.payment_status;
            pBadge.className = 'badge text-uppercase ' + (d.payment_status === 'paid' ? 'bg-success' : (d.approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark'));
        }

        const st = mapRealtimeStatus(d);
        const humanEl = document.getElementById('humanStatusText');
        if (humanEl) {
            humanEl.textContent = st.text;
            humanEl.className = 'fw-semibold mb-0 ' + (st.printed ? 'text-success' : (d.approval_status === 'rejected' ? 'text-danger' : 'text-primary'));
        }

        const printedBanner = document.getElementById('printedBanner');
        if (printedBanner) {
            printedBanner.classList.toggle('d-none', !st.printed);
        }

        if (d.print_jobs && d.print_jobs.length > 0) {
            const firstRow = document.querySelector('[data-job-uid]');
            if (!firstRow) {
                window.location.reload();
                return;
            }
            d.print_jobs.forEach(j => {
                const row = document.querySelector(`[data-job-uid="${j.job_uid}"]`);
                if (!row) return;
                const badge = row.querySelector('.job-status-badge');
                const sub = row.querySelector('.job-substatus');
                const jPrinted = (j.status === 'SUBMITTED_TO_SPOOLER' || j.status === 'COMPLETED');
                if (badge) {
                    badge.textContent = j.awaiting_confirmation ? 'CONFIRM REQUIRED' : (j.waiting_for_printer ? 'WAITING PRINTER' : j.status);
                    badge.className = 'badge job-status-badge ' + (jPrinted ? 'bg-success' : (j.status === 'FAILED' ? 'bg-danger' : ((j.waiting_for_printer || j.awaiting_confirmation) ? 'bg-warning text-dark' : 'bg-primary')));
                }
                if (sub) {
                    if (j.awaiting_confirmation) {
                        sub.textContent = 'Printer is back online — awaiting shopkeeper Print Now confirmation';
                    } else if (j.waiting_for_printer) {
                        sub.textContent = 'Compatible printer offline at shop — queued safely until printer turns ON';
                    } else if (j.printer_name) {
                        sub.textContent = 'Printer: ' + j.printer_name;
                    } else {
                        sub.textContent = '';
                    }
                }
            });
        } else if (d.approval_status === 'rejected' && !document.querySelector('.alert-danger')) {
            window.location.reload();
            return;
        }

        if (st.done) {
            clearInterval(pollTimer);
        }
    } catch (e) {}
}, 2500);
</script>
@endpush
