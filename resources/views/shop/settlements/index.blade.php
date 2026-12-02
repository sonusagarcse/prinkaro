@extends('layouts.shop')

@section('title', 'Settlements & Payouts – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Payments, Transfers &amp; Settlements</h4>
        <p class="text-muted small mb-0">Customer printing revenue &amp; Razorpay Route payouts (separate from SaaS billing)</p>
    </div>
    <a href="{{ route('shop.settlements.export') }}" class="btn btn-pk-primary btn-sm">
        <i class="bi bi-download me-1"></i> Export Transfers CSV
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="md-card p-3"><div class="text-muted small">Gross Printing Revenue</div><div class="fs-5 fw-bold text-success">₹{{ number_format($grossPaise / 100, 2) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="md-card p-3"><div class="text-muted small">Today's Collection</div><div class="fs-5 fw-bold">₹{{ number_format($todayPaise / 100, 2) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="md-card p-3"><div class="text-muted small">Gateway Fees / Tax</div><div class="fs-5 fw-bold">₹{{ number_format(($feesPaise + $taxPaise) / 100, 2) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="md-card p-3"><div class="text-muted small">Net Settled (Reconciled)</div><div class="fs-5 fw-bold text-primary">₹{{ number_format($settledPaise / 100, 2) }}</div></div></div>
</div>

<div class="md-card p-4 mb-4">
    <h5 class="fw-bold mb-3">Route Transfers</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead><tr><th>Transfer ID</th><th>Payment ID</th><th>Gross</th><th>Commission</th><th>Net Transfer</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($transfers as $t)
                    <tr>
                        <td><code>{{ $t->provider_transfer_id ?? 'TRF-' . $t->id }}</code></td>
                        <td><code>{{ $t->provider_payment_id }}</code></td>
                        <td>₹{{ number_format($t->amount_paise / 100, 2) }}</td>
                        <td>₹{{ number_format($t->commission_paise / 100, 2) }}</td>
                        <td class="fw-semibold">₹{{ number_format($t->net_amount_paise / 100, 2) }}</td>
                        <td><span class="badge bg-info text-dark">{{ $t->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No transfers recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="md-card p-4">
    <h5 class="fw-bold mb-3">Bank Settlements</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead><tr><th>Settlement ID</th><th>UTR</th><th>Gross</th><th>Fees + Tax</th><th>Net Credited</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($settlements as $s)
                    <tr>
                        <td><code>{{ $s->provider_settlement_id }}</code></td>
                        <td><code>{{ $s->utr ?? 'Pending UTR' }}</code></td>
                        <td>₹{{ number_format($s->amount_paise / 100, 2) }}</td>
                        <td>₹{{ number_format(($s->fees_paise + $s->tax_paise) / 100, 2) }}</td>
                        <td class="fw-semibold text-success">₹{{ number_format($s->net_amount_paise / 100, 2) }}</td>
                        <td><span class="badge {{ $s->status === 'settlement_reconciled' ? 'bg-success' : 'bg-warning text-dark' }}">{{ $s->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No bank settlements reconciled yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
