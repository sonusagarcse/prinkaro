@extends('layouts.admin')

@section('title', 'Settlement Receipt ' . $settlement->provider_settlement_id)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <a href="{{ route('admin.settlements.index') }}" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left me-1"></i>Back to Manual Settlements
        </a>
        <h4 class="fw-bold mt-1 mb-0">Settlement Receipt &mdash; <code>{{ $settlement->provider_settlement_id }}</code></h4>
    </div>
    <div class="d-flex gap-2">
        @if($settlement->shop)
            <a href="{{ route('admin.settlements.shop', $settlement->shop) }}" class="btn btn-outline-secondary btn-sm">
                Shop Payout Page
            </a>
        @endif
        <button type="button" onclick="window.print()" class="btn btn-pk-primary btn-sm">
            <i class="bi bi-printer me-1"></i>Print Receipt
        </button>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="glass-card p-4 h-100 small">
            <h6 class="fw-bold text-uppercase text-muted mb-3">Payout Details</h6>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Status</div>
                <div class="col-7"><span class="badge bg-success">SETTLED ({{ $settlement->status }})</span></div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Transfer Mode</div>
                <div class="col-7 fw-semibold text-uppercase">{{ $settlement->payout_mode ?: 'N/A' }}</div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Bank UTR / Ref</div>
                <div class="col-7"><code class="fs-6 fw-bold">{{ $settlement->utr ?: '-' }}</code></div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Settled At</div>
                <div class="col-7">{{ ($settlement->settled_at ?? $settlement->created_at)?->format('d M Y, h:i A') }}</div>
            </div>
            <div class="row py-2">
                <div class="col-5 text-muted">Processed By</div>
                <div class="col-7 fw-semibold">{{ $settlement->settledBy?->name ?? 'System' }}</div>
            </div>
            @if($settlement->notes)
                <div class="mt-3 p-2 rounded bg-light border">
                    <div class="text-muted fw-semibold">Admin Notes</div>
                    <div>{{ $settlement->notes }}</div>
                </div>
            @endif
        </div>
    </div>

    <div class="col-md-6">
        <div class="glass-card p-4 h-100 small">
            <h6 class="fw-bold text-uppercase text-muted mb-3">Merchant &amp; Amount Summary</h6>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Merchant Shop</div>
                <div class="col-7 fw-semibold">{{ $settlement->shop?->name ?? 'Shop #' . $settlement->shop_id }}</div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Beneficiary / Bank</div>
                <div class="col-7">
                    {{ $settlement->merchantAccount?->beneficiary_name ?? $settlement->shop?->owner?->name ?? '-' }}
                    @if($settlement->merchantAccount?->bank_account_last4)
                        <div class="text-muted">A/C ****{{ $settlement->merchantAccount->bank_account_last4 }} &bull; {{ $settlement->merchantAccount->ifsc_code }}</div>
                    @endif
                </div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Gross Online Orders ({{ $settlement->orders_count ?? 0 }})</div>
                <div class="col-7 fw-semibold">₹{{ number_format($settlement->amount_paise / 100, 2) }}</div>
            </div>
            <div class="row py-2 border-bottom">
                <div class="col-5 text-muted">Online Refunds Deducted</div>
                <div class="col-7 fw-semibold text-danger">-₹{{ number_format($settlement->fees_paise / 100, 2) }}</div>
            </div>
            <div class="row py-2">
                <div class="col-5 fw-bold text-dark">Net Amount Settled</div>
                <div class="col-7 fs-5 fw-bold text-success">₹{{ number_format($settlement->net_amount_paise / 100, 2) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="glass-card p-4">
    <h5 class="fw-bold mb-3">Included Online Orders &amp; Refunds</h5>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Ledger #</th>
                    <th>Order Number</th>
                    <th>Customer</th>
                    <th>Event</th>
                    <th>Recognized At</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($settlement->revenueEntries as $entry)
                    @php
                        $amountPaise = (int) round(((float) $entry->amount) * 100);
                        $isNegative = $amountPaise < 0 || $entry->revenue_event === \App\Models\ShopRevenueEntry::EVENT_REFUND;
                    @endphp
                    <tr>
                        <td><code>#{{ $entry->id }}</code></td>
                        <td class="fw-semibold">{{ $entry->order?->order_number ?? '-' }}</td>
                        <td>{{ $entry->order?->customer?->name ?? '-' }}</td>
                        <td>
                            @if($isNegative)
                                <span class="badge bg-danger-subtle text-danger">Online Refund</span>
                            @else
                                <span class="badge bg-success-subtle text-success">Online Print Paid</span>
                            @endif
                        </td>
                        <td class="text-muted">{{ ($entry->recognized_at ?? $entry->created_at)?->format('d M Y, h:i A') }}</td>
                        <td class="text-end fw-semibold {{ $isNegative ? 'text-danger' : '' }}">
                            {{ $isNegative ? '-' : '' }}₹{{ number_format(abs($amountPaise) / 100, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-3 text-muted">No individual ledger entries linked to this settlement.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
