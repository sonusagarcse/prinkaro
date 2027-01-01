@extends('layouts.shop')

@section('title', 'Live Print Queue – ' . $shop->name)

@push('styles')
<style>
    .queue-glass-card {
        background: rgba(255, 255, 255, 0.84);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border: 1px solid rgba(25, 118, 255, 0.14);
        border-radius: 16px;
        box-shadow: 0 8px 24px rgba(11, 59, 140, 0.06);
        overflow: hidden;
    }
    .queue-order-multi {
        border: 1.5px solid rgba(25, 118, 255, 0.38);
        border-left: 5px solid #1976FF;
        box-shadow: 0 10px 28px rgba(25, 118, 255, 0.10);
    }
    .queue-order-header {
        background: linear-gradient(135deg, rgba(25, 118, 255, 0.07) 0%, rgba(255, 106, 0, 0.05) 100%);
        border-bottom: 1px solid rgba(15, 23, 42, 0.07);
        padding: 12px 18px;
    }
    .queue-order-header.is-single {
        background: rgba(248, 250, 255, 0.9);
    }
    .multi-print-pill {
        background: linear-gradient(135deg, #0B3B8C, #1976FF);
        color: #fff;
        font-weight: 700;
        font-size: 0.72rem;
        padding: 4px 10px;
        border-radius: 999px;
        box-shadow: 0 3px 10px rgba(25, 118, 255, 0.25);
    }
</style>
@endpush

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h3 class="fw-bold mb-1">Live Print Queue</h3>
            <p class="text-muted small mb-0">Print jobs are grouped by customer order so multi-print orders stay highlighted together.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @php $activeStatus = $statusFilter ?? 'ATTENTION'; @endphp
            <a href="{{ route('shop.queue.index', ['status' => 'ATTENTION']) }}" class="btn btn-sm rounded-pill {{ $activeStatus === 'ATTENTION' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-warning text-dark' }}">
                Needs Attention @if(($attentionCount ?? 0) > 0)({{ $attentionCount }})@endif
            </a>
            <a href="{{ route('shop.queue.index', ['status' => 'ACTIVE']) }}" class="btn btn-sm rounded-pill {{ $activeStatus === 'ACTIVE' ? 'btn-primary' : 'btn-outline-secondary' }}">Active Queue</a>
            <a href="{{ route('shop.queue.index', ['status' => 'ALL']) }}" class="btn btn-sm rounded-pill {{ $activeStatus === 'ALL' ? 'btn-dark' : 'btn-outline-secondary' }}">All</a>
        </div>
    </div>

    @if(($pendingConfirmCount ?? 0) > 0)
        <div class="alert alert-warning border-warning-subtle shadow-sm d-flex align-items-center gap-2 mb-3">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div class="small">
                <strong>{{ $pendingConfirmCount }} older waiting job(s) (&gt; 5 min)</strong> need confirmation before printing so old customer orders do not auto-print accidentally. Choose <strong>Print Now</strong>, <strong>Print Here</strong>, or <strong>Mark Done</strong>.
            </div>
        </div>
    @endif

    @forelse($orderGroups as $groupJobs)
        @php
            $order = $groupJobs->first()->order;
            $orderAllJobs = $order?->printJobs ?? $groupJobs;
            $totalPrintsInOrder = max($orderAllJobs->count(), $groupJobs->count());
            $isMultiPrintOrder = $totalPrintsInOrder > 1;
            $donePrintsInOrder = $orderAllJobs->whereIn('status', ['COMPLETED', 'SUBMITTED_TO_SPOOLER'])->count();
            $waitingPrintsInOrder = $orderAllJobs->where('status', 'QUEUED')->filter(fn ($oj) => $oj->waiting_for_printer || $oj->awaiting_confirmation)->count();
            $customerLabel = $order?->customer?->name
                ?: ($order?->customer?->mobile ? 'Customer (' . $order->customer->mobile . ')' : 'Walk-in Customer');
            $payMode = strtoupper((string) ($order?->payment_mode ?: 'online'));
        @endphp

        <div class="queue-glass-card {{ $isMultiPrintOrder ? 'queue-order-multi' : '' }} mb-3">
            <div class="queue-order-header {{ $isMultiPrintOrder ? '' : 'is-single' }} d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-bold text-dark">
                        <i class="bi bi-person-circle me-1 text-primary"></i>{{ $customerLabel }}
                    </span>
                    @if($order)
                        <span class="badge bg-light text-dark border fw-semibold">{{ $order->order_number }}</span>
                        <span class="badge {{ $payMode === 'CASH' ? 'bg-success-subtle text-success' : 'bg-info-subtle text-info-emphasis' }}" style="font-size: 0.68rem;">
                            {{ $payMode }} &middot; ₹{{ number_format((float) $order->total_amount, 2) }}
                        </span>
                    @endif
                    @if($isMultiPrintOrder)
                        <span class="multi-print-pill">
                            <i class="bi bi-layers-fill me-1"></i>{{ $totalPrintsInOrder }} Prints in 1 Order
                        </span>
                    @endif
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 small">
                    @if($isMultiPrintOrder)
                        <span class="badge bg-white text-dark border">
                            {{ $donePrintsInOrder }}/{{ $totalPrintsInOrder }} Done
                            @if($waitingPrintsInOrder > 0)
                                &bull; <span class="text-warning-emphasis fw-bold">{{ $waitingPrintsInOrder }} Waiting</span>
                            @endif
                        </span>
                    @endif
                    @if($order?->created_at)
                        <span class="text-muted">{{ $order->created_at->timezone('Asia/Kolkata')->format('h:i A, d M') }}</span>
                    @endif
                </div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Job UID</th>
                            <th>Mode / Side</th>
                            <th>Document</th>
                            <th>Printer</th>
                            <th>Pages &times; Copies</th>
                            <th>Status</th>
                            <th class="text-end">Smart Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($groupJobs as $job)
                            @php
                                $cfgMode = strtoupper((string) ($job->configuration['print_mode'] ?? 'bw'));
                                $cfgSide = ($job->configuration['print_side'] ?? 'single') === 'double' ? 'Double' : 'Single';
                                $isTerminal = in_array($job->status, ['COMPLETED', 'CANCELLED'], true);
                            @endphp
                            <tr>
                                <td class="fw-semibold"><code>{{ $job->job_uid }}</code></td>
                                <td>
                                    <span class="badge {{ $cfgMode === 'COLOR' ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-dark' }}" style="font-size: 0.68rem;">
                                        {{ $cfgMode === 'COLOR' ? 'Color' : 'B&W' }}
                                    </span>
                                    <span class="text-muted ms-1">{{ $cfgSide }}</span>
                                </td>
                                <td class="text-truncate" style="max-width: 200px;" title="{{ $job->document?->original_name }}">{{ $job->document?->original_name }}</td>
                                <td>
                                    @if($job->printer)
                                        <span class="fw-semibold">{{ $job->printer->name }}</span>
                                        @if($job->printer->status === 'offline')
                                            <span class="badge bg-danger-subtle text-danger ms-1">Offline</span>
                                        @endif
                                    @elseif($job->waiting_for_printer || $job->awaiting_confirmation)
                                        <span class="text-warning-emphasis fw-semibold">Waiting Compatible Printer</span>
                                    @else
                                        <span class="text-muted">Auto / Default</span>
                                    @endif
                                </td>
                                <td>{{ $job->pages_count }} &times; {{ $job->copies }}</td>
                                <td>
                                    @if($job->awaiting_confirmation && $job->status === 'QUEUED')
                                        @if((($job->configuration['print_category'] ?? 'pdf') === 'passport_photo') && empty($job->configuration['passport_paper_confirmed']))
                                            <span class="badge bg-warning text-dark"><i class="bi bi-image me-1"></i>LOAD GLOSSY PAPER</span>
                                        @else
                                            <span class="badge bg-warning text-dark">CONFIRM (&gt;5m WAIT)</span>
                                        @endif
                                    @elseif($job->waiting_for_printer && $job->status === 'QUEUED')
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">WAITING FOR PRINTER</span>
                                    @else
                                        <span class="badge {{ $job->status === 'COMPLETED' ? 'bg-success' : ($job->status === 'FAILED' ? 'bg-danger' : ($job->status === 'CANCELLED' ? 'bg-secondary' : 'bg-primary')) }}">
                                            {{ $job->status }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end align-items-center gap-1">
                                        @if($job->awaiting_confirmation && $job->status === 'QUEUED')
                                            <form method="POST" action="{{ route('shop.jobs.confirm', $job) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm" data-loading-text="Sending...">
                                                    <i class="bi bi-printer me-1"></i>Print Now
                                                </button>
                                            </form>
                                        @endif

                                        @if($job->status !== 'COMPLETED' && isset($onlinePrinters) && $onlinePrinters->isNotEmpty())
                                            <form method="POST" action="{{ route('shop.jobs.reroute', $job) }}" class="d-inline-flex align-items-center gap-1">
                                                @csrf
                                                <select name="printer_id" class="form-select form-select-sm" style="max-width: 175px;" required aria-label="Print on another printer">
                                                    @foreach($onlinePrinters as $op)
                                                        <option value="{{ $op->id }}" @selected((int) $job->printer_id === (int) $op->id)>
                                                            {{ \Illuminate\Support\Str::limit($op->name, 22) }} ({{ $op->capabilities?->supports_color ? 'Color' : 'B&W' }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-outline-primary btn-sm text-nowrap" data-loading-text="Routing...">
                                                    Print Here
                                                </button>
                                            </form>
                                        @endif

                                        @if(in_array($job->status, ['FAILED', 'CANCELLED']))
                                            <form method="POST" action="{{ route('shop.jobs.retry', $job) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-primary btn-sm">Retry</button>
                                            </form>
                                        @endif

                                        @if(!$isTerminal)
                                            <form method="POST" action="{{ route('shop.jobs.mark-completed', $job) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-success btn-sm text-nowrap" title="Mark already printed manually">
                                                    <i class="bi bi-check2-all me-1"></i>Mark Done
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('shop.jobs.cancel', $job) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Cancel</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="queue-glass-card p-5 text-center text-muted">
            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
            Print queue is empty.
        </div>
    @endforelse

    <div class="mt-3">{{ $jobs->links() }}</div>
</div>
@endsection
