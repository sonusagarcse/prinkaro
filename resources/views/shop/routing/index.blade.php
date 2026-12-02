@extends('layouts.shop')

@section('title', 'Smart Printer Routing – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Smart Printer Routing &amp; Load Balancing</h4>
        <p class="text-muted small mb-0">Intelligent job scoring, priority order, round-robin, and automatic failover</p>
    </div>
</div>

<div class="md-card p-3 mb-4">
    <div class="small fw-bold text-uppercase text-muted mb-2">Automated Routing Pipeline</div>
    <div class="d-flex flex-wrap align-items-center gap-2 small">
        <span class="badge bg-primary-subtle text-primary p-2">Paid Order</span>
        <i class="bi bi-arrow-right text-muted"></i>
        <span class="badge bg-light text-dark border p-2">Capability Filter</span>
        <i class="bi bi-arrow-right text-muted"></i>
        <span class="badge bg-light text-dark border p-2">Agent &amp; Status Check</span>
        <i class="bi bi-arrow-right text-muted"></i>
        <span class="badge bg-indigo text-white p-2" style="background:#3f51b5;">{{ strtoupper($settings->routing_mode) }} Strategy</span>
        <i class="bi bi-arrow-right text-muted"></i>
        <span class="badge bg-success-subtle text-success p-2">Atomic Assignment &amp; Print Agent</span>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('shop.routing.settings') }}" class="md-card p-4 h-100">
            @csrf
            @method('PUT')
            <h5 class="fw-bold mb-3">Printer Routing Strategy</h5>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Default Routing Mode</label>
                <select name="routing_mode" class="form-select form-select-sm">
                    <option value="hybrid" @selected($settings->routing_mode === 'hybrid')>Hybrid Smart Routing (Recommended)</option>
                    <option value="load_balance" @selected($settings->routing_mode === 'load_balance')>Load Balancing (Lowest Workload)</option>
                    <option value="priority" @selected($settings->routing_mode === 'priority')>Priority-Based Routing</option>
                    <option value="round_robin" @selected($settings->routing_mode === 'round_robin')>Round Robin Rotation</option>
                    <option value="manual" @selected($settings->routing_mode === 'manual')>Manual Assignment</option>
                </select>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Max Queue Length</label>
                    <input type="number" name="max_queue_length" class="form-control form-control-sm" value="{{ $settings->max_queue_length }}" min="1" max="500">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Max Wait Time (sec)</label>
                    <input type="number" name="max_waiting_time" class="form-control form-control-sm" value="{{ $settings->max_waiting_time }}" min="60" max="86400">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Busy Printer Handling</label>
                    <select name="busy_printer_handling" class="form-select form-select-sm">
                        <option value="fallback" @selected($settings->busy_printer_handling === 'fallback')>Auto Fallback</option>
                        <option value="queue" @selected($settings->busy_printer_handling === 'queue')>Queue Anyway</option>
                        <option value="reject" @selected($settings->busy_printer_handling === 'reject')>Hold / Reject</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Offline Printer Handling</label>
                    <select name="offline_printer_handling" class="form-select form-select-sm">
                        <option value="fallback" @selected($settings->offline_printer_handling === 'fallback')>Auto Fallback</option>
                        <option value="queue" @selected($settings->offline_printer_handling === 'queue')>Queue</option>
                        <option value="reject" @selected($settings->offline_printer_handling === 'reject')>Reject</option>
                    </select>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="load_balancing_enabled" value="1" @checked($settings->load_balancing_enabled)><label class="form-check-label small">Load Balancing</label></div></div>
                <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="round_robin_enabled" value="1" @checked($settings->round_robin_enabled)><label class="form-check-label small">Round Robin</label></div></div>
                <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="priority_routing_enabled" value="1" @checked($settings->priority_routing_enabled)><label class="form-check-label small">Priority Routing</label></div></div>
                <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="fallback_enabled" value="1" @checked($settings->fallback_enabled)><label class="form-check-label small">Automatic Fallback</label></div></div>
            </div>

            <button type="submit" class="btn btn-pk-primary btn-sm">Save Routing Strategy</button>
        </form>
    </div>

    <div class="col-lg-6">
        <div class="md-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Printer Priority (Drag to Reorder)</h5>
                <form method="GET" action="{{ route('shop.routing.index') }}">
                    <select name="service_type" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="all" @selected($serviceType === 'all')>All Services</option>
                        <option value="bw" @selected($serviceType === 'bw')>B&amp;W Printing</option>
                        <option value="color" @selected($serviceType === 'color')>Color Printing</option>
                        <option value="duplex" @selected($serviceType === 'duplex')>Double-Sided</option>
                    </select>
                </form>
            </div>
            <form method="POST" action="{{ route('shop.routing.priorities') }}" id="priorityForm">
                @csrf
                <input type="hidden" name="service_type" value="{{ $serviceType }}">
                <ul class="list-group mb-3" id="priorityList">
                    @forelse($orderedPrinters as $idx => $printer)
                        <li class="list-group-item d-flex justify-content-between align-items-center" draggable="true" data-id="{{ $printer->id }}" style="cursor: grab;">
                            <div>
                                <i class="bi bi-grip-vertical text-muted me-2"></i>
                                <strong>#{{ $idx + 1 }}</strong> {{ $printer->name }}
                                <span class="badge bg-light text-dark border ms-1">{{ $printer->capabilities?->supports_color ? 'Color' : 'B&W' }}</span>
                            </div>
                            <span class="badge {{ $printer->status === 'online' ? 'bg-success' : 'bg-secondary' }}">{{ $printer->status }}</span>
                            <input type="hidden" name="printer_ids[]" value="{{ $printer->id }}">
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">No printers configured yet.</li>
                    @endforelse
                </ul>
                @if($orderedPrinters->isNotEmpty())
                    <button type="submit" class="btn btn-outline-primary btn-sm">Save Priority Order</button>
                @endif
            </form>
        </div>
    </div>
</div>

<div class="md-card p-4 mb-4">
    <h5 class="fw-bold mb-1">Real-Time Queue Monitoring &amp; Analytics</h5>
    <p class="text-muted small mb-3">Estimated waiting times are approximate estimates based on pending pages and recent job durations.</p>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Printer</th>
                    <th>Status</th>
                    <th>Pending / Active</th>
                    <th>Est. Wait (Estimate)</th>
                    <th>Completed / Failed Today</th>
                    <th>Total Jobs / Failure Rate</th>
                </tr>
            </thead>
            <tbody>
                @forelse($printers as $p)
                    @php $m = $p->queueMetric; $a = $analytics[$p->id] ?? ['total_jobs' => 0, 'failure_rate' => 0]; @endphp
                    <tr>
                        <td class="fw-semibold">{{ $p->name }}</td>
                        <td><span class="badge {{ $p->status === 'online' ? 'bg-success' : ($p->status === 'offline' ? 'bg-danger' : 'bg-secondary') }}">{{ $p->status }}</span></td>
                        <td>{{ $m?->pending_jobs ?? 0 }} / {{ $m?->active_jobs ?? 0 }}</td>
                        <td>~{{ ceil(($m?->estimated_wait_seconds ?? 0) / 60) }} min</td>
                        <td>{{ $m?->completed_today ?? 0 }} / <span class="text-danger">{{ $m?->failed_today ?? 0 }}</span></td>
                        <td>{{ $a['total_jobs'] }} jobs ({{ $a['failure_rate'] }}% fail)</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No printers found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="md-card p-4">
    <h5 class="fw-bold mb-3">Recent Routing Decisions</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr><th>Job</th><th>Selected Printer</th><th>Mode</th><th>Score</th><th>Fallback</th><th>Reason</th><th>Time</th></tr>
            </thead>
            <tbody>
                @forelse($history as $h)
                    <tr>
                        <td><code>{{ $h->printJob?->job_uid }}</code></td>
                        <td class="fw-semibold">{{ $h->selectedPrinter?->name ?? 'None' }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $h->routing_mode }}</span></td>
                        <td>{{ $h->routing_score ?? '-' }}</td>
                        <td>{!! $h->fallback_used ? '<span class="badge bg-warning text-dark">Yes</span>' : 'No' !!}</td>
                        <td>{{ $h->routing_reason }}</td>
                        <td>{{ $h->created_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">No routing decisions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
const list = document.getElementById('priorityList');
let dragged = null;
if (list) {
    list.addEventListener('dragstart', e => { dragged = e.target.closest('li'); });
    list.addEventListener('dragover', e => {
        e.preventDefault();
        const target = e.target.closest('li');
        if (target && target !== dragged) {
            const rect = target.getBoundingClientRect();
            const after = (e.clientY - rect.top) > rect.height / 2;
            list.insertBefore(dragged, after ? target.nextSibling : target);
        }
    });
}
</script>
@endpush
