@extends('layouts.shop')

@section('title', 'Reports & Analytics – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h3 class="fw-bold mb-0">Shop Reports &amp; Analytics</h3>
        <div class="d-flex gap-2">
            @if($allowAdvancedReports ?? true)
                <a href="{{ route('shop.reports.export', ['from' => $from, 'to' => $to]) }}" class="btn btn-pk-accent btn-sm">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
                </a>
            @else
                <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-warning btn-sm">
                    <i class="bi bi-lock me-1"></i> Upgrade for CSV Export
                </a>
            @endif
            <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
        </div>
    </div>

    @if(!($allowAdvancedReports ?? true))
        <div class="alert alert-info small mb-4">
            <strong>Standard Reports Mode:</strong> Showing last 7 days summary. <a href="{{ route('shop.plans.index') }}" class="fw-semibold">Upgrade to Professional</a> for custom date-range filters and CSV export.
        </div>
    @else
        <form method="GET" action="{{ route('shop.reports.index') }}" class="card card-pk p-3 mb-4">
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">From Date</label>
                    <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">To Date</label>
                    <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100">Apply Filter</button>
                </div>
            </div>
        </form>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card card-pk p-3"><div class="text-muted small">Paid Revenue</div><div class="fs-4 fw-bold text-success">₹{{ number_format((float) $paidSales, 2) }}</div></div></div>
        <div class="col-md-3"><div class="card card-pk p-3"><div class="text-muted small">Total Orders</div><div class="fs-4 fw-bold">{{ $totalOrders }}</div></div></div>
        <div class="col-md-3"><div class="card card-pk p-3"><div class="text-muted small">Total Print Jobs</div><div class="fs-4 fw-bold">{{ $totalJobs }}</div></div></div>
        <div class="col-md-3"><div class="card card-pk p-3"><div class="text-muted small">Failed Orders</div><div class="fs-4 fw-bold text-danger">{{ $failedOrders }}</div></div></div>
    </div>

    <div class="card card-pk p-4">
        <h5 class="fw-bold mb-3">Daily Revenue</h5>
        <canvas id="revenueChart" height="90"></canvas>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const rows = @json($dailyRevenue);
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: rows.map(r => r.day),
        datasets: [{
            label: 'Revenue (INR)',
            data: rows.map(r => parseFloat(r.revenue)),
            backgroundColor: '#4f46e5',
            borderRadius: 6
        }]
    }
});
</script>
@endpush
