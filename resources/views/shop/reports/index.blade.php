@extends('layouts.shop')

@section('title', 'Reports & Analytics – ' . $shop->name)

@push('styles')
<style>
    .shop-content {
        background:
            radial-gradient(circle at 12% 10%, rgba(99, 102, 241, 0.14), transparent 36%),
            radial-gradient(circle at 88% 12%, rgba(0, 191, 165, 0.13), transparent 34%),
            radial-gradient(circle at 50% 90%, rgba(59, 130, 246, 0.08), transparent 42%),
            #eef2f9 !important;
    }
    .glass-surface {
        background: rgba(255, 255, 255, 0.74);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1px solid rgba(255, 255, 255, 0.88);
        border-radius: 20px;
        box-shadow: 0 8px 30px rgba(15, 23, 42, 0.06);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .glass-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 34px rgba(15, 23, 42, 0.09);
    }
    .glass-subtile {
        background: rgba(255, 255, 255, 0.62);
        border: 1px solid rgba(148, 163, 184, 0.22);
        border-radius: 14px;
    }
    .glass-icon {
        width: 44px;
        height: 44px;
        border-radius: 13px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    .glass-table thead th {
        background: rgba(248, 250, 252, 0.65);
        border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        font-weight: 600;
        color: #475569;
        font-size: 0.76rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .glass-table tbody td {
        border-bottom-color: rgba(148, 163, 184, 0.14);
        padding-top: 0.65rem;
        padding-bottom: 0.65rem;
    }
    .glass-surface .form-control {
        background-color: rgba(255, 255, 255, 0.88);
        border-color: rgba(148, 163, 184, 0.35);
        border-radius: 10px;
    }
</style>
@endpush

@section('content')
@php
    $todayStr = now()->toDateString();
    $days7Str = now()->subDays(7)->toDateString();
    $days30Str = now()->subDays(30)->toDateString();
    $monthStartStr = now()->startOfMonth()->toDateString();
    $totalSides = max(1, $bwSides + $colorSides);
    $bwPct = round(($bwSides / $totalSides) * 100);
    $colorPct = 100 - $bwPct;
@endphp

<div class="container py-2" style="max-width: 1180px;">
    <!-- Top Glass Header & Export Actions -->
    <div class="glass-surface p-4 mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h4 class="fw-bold mb-1 text-dark">Shop Reports &amp; Analytics</h4>
                <div class="text-muted small">
                    Showing insights from <strong>{{ \Carbon\Carbon::parse($from)->format('d M Y') }}</strong> to <strong>{{ \Carbon\Carbon::parse($to)->format('d M Y') }}</strong>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if($allowAdvancedReports ?? true)
                    <a href="{{ route('shop.reports.export', ['from' => $from, 'to' => $to]) }}" class="btn btn-pk-accent rounded-pill btn-sm px-3 fw-semibold">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
                    </a>
                @else
                    <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-warning rounded-pill btn-sm px-3 fw-semibold">
                        <i class="bi bi-lock me-1"></i> Upgrade for CSV Export
                    </a>
                @endif
                <a href="{{ route('shop.dashboard') }}" class="btn btn-light border rounded-pill btn-sm px-3">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        @if(!($allowAdvancedReports ?? true))
            <div class="alert alert-info border-0 rounded-4 small mt-3 mb-0">
                <strong>Standard Reports Mode:</strong> Showing last 7 days summary. <a href="{{ route('shop.plans.index') }}" class="fw-semibold">Upgrade to Professional</a> for custom date-range filters and CSV export.
            </div>
        @else
            <form method="GET" action="{{ route('shop.reports.index') }}" class="mt-3 pt-3 border-top border-light">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-lg-5 d-flex flex-wrap gap-1 align-items-center">
                        <span class="small text-muted me-1">Quick:</span>
                        <a href="{{ route('shop.reports.index', ['from' => $todayStr, 'to' => $todayStr]) }}" class="btn btn-sm rounded-pill {{ $from === $todayStr && $to === $todayStr ? 'btn-primary' : 'btn-light border' }}">Today</a>
                        <a href="{{ route('shop.reports.index', ['from' => $days7Str, 'to' => $todayStr]) }}" class="btn btn-sm rounded-pill {{ $from === $days7Str && $to === $todayStr ? 'btn-primary' : 'btn-light border' }}">7 Days</a>
                        <a href="{{ route('shop.reports.index', ['from' => $days30Str, 'to' => $todayStr]) }}" class="btn btn-sm rounded-pill {{ $from === $days30Str && $to === $todayStr ? 'btn-primary' : 'btn-light border' }}">30 Days</a>
                        <a href="{{ route('shop.reports.index', ['from' => $monthStartStr, 'to' => $todayStr]) }}" class="btn btn-sm rounded-pill {{ $from === $monthStartStr && $to === $todayStr ? 'btn-primary' : 'btn-light border' }}">This Month</a>
                    </div>
                    <div class="col-6 col-sm-4 col-lg-3">
                        <label class="form-label small fw-semibold mb-1">From Date</label>
                        <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}">
                    </div>
                    <div class="col-6 col-sm-4 col-lg-3">
                        <label class="form-label small fw-semibold mb-1">To Date</label>
                        <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}">
                    </div>
                    <div class="col-12 col-sm-4 col-lg-1">
                        <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill w-100 fw-semibold">Apply</button>
                    </div>
                </div>
            </form>
        @endif
    </div>

    <!-- 4 Insightful Glass KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="glass-surface glass-kpi p-4 h-100 border-start border-4 border-success">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Paid Revenue</div>
                        <div class="fs-3 fw-bold text-success mt-1">₹{{ number_format((float) $paidSales, 2) }}</div>
                        <div class="small text-muted mt-1">Avg Order: <strong class="text-dark">₹{{ number_format((float) $avgOrderValue, 2) }}</strong></div>
                    </div>
                    <div class="glass-icon bg-success-subtle text-success"><i class="bi bi-currency-rupee"></i></div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="glass-surface glass-kpi p-4 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Online vs Cash</div>
                        <div class="small mt-2">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="text-primary fw-semibold">Online ({{ $onlineOrdersCount }})</span>
                                <span class="fw-bold">₹{{ number_format((float) $onlineSales, 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between gap-2 mt-1">
                                <span class="text-success fw-semibold">Cash ({{ $cashOrdersCount }})</span>
                                <span class="fw-bold">₹{{ number_format((float) $cashSales, 2) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="glass-icon bg-primary-subtle text-primary"><i class="bi bi-wallet2"></i></div>
                </div>
            </div>
        </div>

        <div class="col-6 col-sm-6 col-xl-3">
            <div class="glass-surface glass-kpi p-4 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Pages Printed</div>
                        <div class="fs-3 fw-bold text-dark mt-1">{{ number_format($totalSheetsPrinted) }} <span class="fs-6 fw-normal text-muted">sheets</span></div>
                        <div class="small text-muted mt-1">{{ number_format($totalSidesPrinted) }} sides &bull; {{ $totalOrders }} orders</div>
                    </div>
                    <div class="glass-icon bg-info-subtle text-info"><i class="bi bi-file-earmark-text"></i></div>
                </div>
            </div>
        </div>

        <div class="col-6 col-sm-6 col-xl-3">
            <div class="glass-surface glass-kpi p-4 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Print Reliability</div>
                        <div class="fs-3 fw-bold text-dark mt-1">{{ $printSuccessRate }}%</div>
                        <div class="small text-muted mt-1">
                            <span class="text-success fw-semibold">{{ $completedJobs }}</span> / {{ $totalJobs }} jobs &bull;
                            <span class="text-danger fw-semibold">{{ $failedOrders }}</span> failed
                        </div>
                    </div>
                    <div class="glass-icon bg-warning-subtle text-warning"><i class="bi bi-printer"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="glass-surface p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0">Daily Revenue Trend (Online vs Cash)</h6>
                        <div class="small text-muted">Hover any day to inspect Online, Cash &amp; order count.</div>
                    </div>
                </div>
                <canvas id="revenueChart" height="115"></canvas>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="glass-surface p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <h6 class="fw-bold mb-1">Payment Mode Share</h6>
                    <div class="small text-muted mb-3">Online UPI vs Cash at counter</div>
                    <div style="max-height: 190px;" class="d-flex justify-content-center">
                        <canvas id="paymentSplitChart"></canvas>
                    </div>
                </div>

                <div class="glass-subtile p-3 mt-3">
                    <div class="d-flex justify-content-between small fw-semibold mb-1">
                        <span>B&amp;W vs Color Volume</span>
                        <span class="text-muted">{{ number_format($bwSides + $colorSides) }} sides</span>
                    </div>
                    <div class="progress rounded-pill" style="height: 10px;">
                        <div class="progress-bar bg-dark" style="width: {{ $bwPct }}%;" title="B&W: {{ $bwSides }}"></div>
                        <div class="progress-bar bg-primary" style="width: {{ $colorPct }}%;" title="Color: {{ $colorSides }}"></div>
                    </div>
                    <div class="d-flex justify-content-between small text-muted mt-2">
                        <span><i class="bi bi-circle-fill text-dark me-1" style="font-size:0.5rem;"></i>B&amp;W: <strong>{{ number_format($bwSides) }}</strong> ({{ $bwPct }}%)</span>
                        <span><i class="bi bi-circle-fill text-primary me-1" style="font-size:0.5rem;"></i>Color: <strong>{{ number_format($colorSides) }}</strong> ({{ $colorPct }}%)</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Breakdown Row: Service Categories, Paper Sizes & Daily Table -->
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="glass-surface p-4 mb-3">
                <h6 class="fw-bold mb-3"><i class="bi bi-layers text-primary me-2"></i>Revenue by Print Category</h6>
                @forelse($categoryBreakdown as $cat)
                    @php
                        $catLabel = match ($cat->category) {
                            'passport_photo' => 'Passport Photos',
                            'id_card' => 'Aadhaar / PAN Cards',
                            default => 'PDF & Documents',
                        };
                    @endphp
                    <div class="glass-subtile p-3 mb-2 d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-semibold small">{{ $catLabel }}</div>
                            <div class="text-muted" style="font-size: 0.76rem;">{{ (int) $cat->items_count }} item(s) &bull; {{ (int) $cat->sheets }} sheet(s)</div>
                        </div>
                        <div class="fw-bold text-dark">₹{{ number_format((float) $cat->revenue, 2) }}</div>
                    </div>
                @empty
                    <div class="text-muted small py-2">No paid print items in this date range.</div>
                @endforelse
            </div>

            <div class="glass-surface p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-aspect-ratio text-info me-2"></i>Top Paper Sizes</h6>
                <div class="d-flex flex-wrap gap-2">
                    @forelse($paperSizeBreakdown as $ps)
                        <div class="glass-subtile px-3 py-2 flex-fill" style="min-width: 130px;">
                            <div class="fw-bold text-dark">{{ strtoupper((string) $ps->paper_size) }}</div>
                            <div class="small text-muted">{{ (int) $ps->sheets }} sheets &bull; ₹{{ number_format((float) $ps->revenue, 0) }}</div>
                        </div>
                    @empty
                        <div class="text-muted small">No paper usage recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="glass-surface p-4 h-100">
                <h6 class="fw-bold mb-3"><i class="bi bi-calendar3 text-success me-2"></i>Day-by-Day Revenue Breakdown</h6>
                <div class="table-responsive">
                    <table class="table glass-table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Orders</th>
                                <th>Online</th>
                                <th>Cash</th>
                                <th class="text-end">Total Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($dailyRevenue->sortByDesc('day') as $dayRow)
                                <tr>
                                    <td class="fw-semibold">{{ \Carbon\Carbon::parse($dayRow->day)->format('d M Y') }}</td>
                                    <td>{{ (int) $dayRow->orders_count }}</td>
                                    <td class="text-primary">₹{{ number_format((float) $dayRow->online_revenue, 2) }}</td>
                                    <td class="text-success">₹{{ number_format((float) $dayRow->cash_revenue, 2) }}</td>
                                    <td class="text-end fw-bold">₹{{ number_format((float) $dayRow->revenue, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No paid orders in this selected period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const rows = @json($dailyRevenue);
const onlineTotal = {{ (float) $onlineSales }};
const cashTotal = {{ (float) $cashSales }};

new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: rows.map(r => r.day),
        datasets: [
            {
                label: 'Online (INR)',
                data: rows.map(r => parseFloat(r.online_revenue || 0)),
                backgroundColor: 'rgba(63, 81, 181, 0.85)',
                borderRadius: 6
            },
            {
                label: 'Cash (INR)',
                data: rows.map(r => parseFloat(r.cash_revenue || 0)),
                backgroundColor: 'rgba(0, 191, 165, 0.85)',
                borderRadius: 6
            }
        ]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'top' }
        },
        scales: {
            x: { stacked: true, grid: { display: false } },
            y: { stacked: true, beginAtZero: true }
        }
    }
});

new Chart(document.getElementById('paymentSplitChart'), {
    type: 'doughnut',
    data: {
        labels: ['Online', 'Cash'],
        datasets: [{
            data: (onlineTotal + cashTotal) > 0 ? [onlineTotal, cashTotal] : [1, 0],
            backgroundColor: (onlineTotal + cashTotal) > 0
                ? ['rgba(63, 81, 181, 0.88)', 'rgba(0, 191, 165, 0.88)']
                : ['rgba(203, 213, 225, 0.6)', 'rgba(203, 213, 225, 0.3)'],
            borderWidth: 0
        }]
    },
    options: {
        cutout: '68%',
        plugins: {
            legend: { position: 'bottom' }
        }
    }
});
</script>
@endpush
