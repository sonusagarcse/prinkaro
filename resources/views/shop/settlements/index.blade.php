@extends('layouts.shop')

@section('title', 'Settlements & Payouts – ' . $shop->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Online Settlements &amp; Payout History</h4>
        <p class="text-muted small mb-0">Unsettled online print earnings awaiting bank payout, plus settlements already paid by Admin (cash &amp; SaaS excluded)</p>
    </div>
    <a href="{{ route('shop.settlements.export') }}" class="btn btn-pk-primary btn-sm">
        <i class="bi bi-download me-1"></i> Export CSV
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="text-muted small">Unsettled Online Balance</div>
            <div class="fs-5 fw-bold text-warning-emphasis mt-1">₹{{ number_format($unpaidTotals['net_paise'] / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.75rem;">
                {{ $unpaidTotals['orders_count'] }} order(s)
                @if($unpaidTotals['refunds_count'] > 0)
                    &bull; {{ $unpaidTotals['refunds_count'] }} refund(s)
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="text-muted small">Today's Online Earnings</div>
            <div class="fs-5 fw-bold text-dark mt-1">₹{{ number_format($todayOnlinePaise / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.75rem;">Paid online orders today</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="text-muted small">Total Net Online Revenue</div>
            <div class="fs-5 fw-bold text-success mt-1">₹{{ number_format($allTimeOnlineNetPaise / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.75rem;">After online refunds</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="md-card p-3 h-100">
            <div class="text-muted small">Settled to Your Bank</div>
            <div class="fs-5 fw-bold text-primary mt-1">₹{{ number_format($settledPaise / 100, 2) }}</div>
            <div class="text-muted" style="font-size: 0.75rem;">{{ $settledCount }} completed payout(s)</div>
        </div>
    </div>
</div>

{{-- Merchant Bank Payout Destination --}}
<div class="md-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2 small">
    @if($merchant)
        <div>
            <span class="fw-semibold text-dark"><i class="bi bi-bank2 text-primary me-1"></i>Payout Bank Account:</span>
            <span>{{ $merchant->beneficiary_name ?: $merchant->business_name }}</span>
            &bull; <code>{{ $merchant->bank_account_last4 ? '****' . $merchant->bank_account_last4 : 'Not set' }}</code>
            &bull; IFSC: <code>{{ $merchant->ifsc_code ?: '-' }}</code>
        </div>
        <span class="badge {{ $merchant->kyc_status === 'active' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">
            KYC: {{ strtoupper($merchant->kyc_status) }}
        </span>
    @else
        <div class="text-danger">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>Bank &amp; KYC details not submitted yet. Complete onboarding to receive settlements.
        </div>
        <a href="{{ route('shop.merchant.onboarding') }}" class="btn btn-outline-primary btn-sm">Complete Merchant KYC</a>
    @endif
</div>

{{-- Unsettled Online Payments Breakdown --}}
<div class="md-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0">Unsettled Online Payments (Pending Settlement)</h5>
            <div class="text-muted small">Online orders &amp; refunds not yet transferred to your bank account</div>
        </div>
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2">
            Pending: ₹{{ number_format($unpaidTotals['net_paise'] / 100, 2) }}
        </span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Type</th>
                    <th>Date &amp; Time</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($unpaidEntries as $entry)
                    @php
                        $amountPaise = (int) round(((float) $entry->amount) * 100);
                        $isNegative = $amountPaise < 0 || $entry->revenue_event === \App\Models\ShopRevenueEntry::EVENT_REFUND;
                    @endphp
                    <tr>
                        <td class="fw-semibold">{{ $entry->order?->order_number ?? 'Ledger #' . $entry->id }}</td>
                        <td>{{ $entry->order?->customer?->name ?? 'Customer' }}</td>
                        <td>
                            @if($isNegative)
                                <span class="badge bg-danger-subtle text-danger">Online Refund Deducted</span>
                            @else
                                <span class="badge bg-success-subtle text-success">Online Paid Order</span>
                            @endif
                        </td>
                        <td class="text-muted">{{ ($entry->recognized_at ?? $entry->created_at)?->format('d M Y, h:i A') }}</td>
                        <td class="text-end fw-semibold {{ $isNegative ? 'text-danger' : 'text-dark' }}">
                            {{ $isNegative ? '-' : '' }}₹{{ number_format(abs($amountPaise) / 100, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            <i class="bi bi-check2-circle fs-5 text-success me-1"></i>No unsettled online payments pending — all online earnings are settled!
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if($unpaidEntries->isNotEmpty())
                <tfoot class="table-light">
                    <tr>
                        <td colspan="4" class="fw-bold text-end">
                            Total Unsettled Online Payable (Gross ₹{{ number_format($unpaidTotals['gross_paise'] / 100, 2) }} &minus; Refunds ₹{{ number_format($unpaidTotals['refund_paise'] / 100, 2) }})
                        </td>
                        <td class="text-end fw-bold text-warning-emphasis fs-6">₹{{ number_format($unpaidTotals['net_paise'] / 100, 2) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

{{-- Completed Settlements Paid by Admin --}}
<div class="md-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0">Settled Payouts (Admin Bank Transfers)</h5>
            <div class="text-muted small">Verified bank transfers settled into your account with UTR references &amp; order counts</div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Settlement ID</th>
                    <th>Mode &amp; Bank UTR</th>
                    <th class="text-center">Orders</th>
                    <th class="text-end">Gross</th>
                    <th class="text-end">Refunds / Fees</th>
                    <th class="text-end">Net Settled</th>
                    <th>Settled At</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($settlements as $s)
                    <tr>
                        <td>
                            <code>{{ $s->provider_settlement_id }}</code>
                            @if($s->notes)
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $s->notes }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border text-uppercase">{{ $s->payout_mode ?: $s->provider ?: 'MANUAL' }}</span>
                            <div class="mt-1"><code>{{ $s->utr ?? 'Pending UTR' }}</code></div>
                        </td>
                        <td class="text-center">
                            @php
                                $orderNums = $s->revenueEntries->pluck('order.order_number')->filter()->unique()->values();
                                $orderCountDisplay = $s->orders_count ?: $orderNums->count();
                            @endphp
                            <span class="badge bg-secondary-subtle text-dark">{{ $orderCountDisplay }}</span>
                            @if($orderNums->isNotEmpty())
                                <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                    {{ $orderNums->take(3)->implode(', ') }}@if($orderNums->count() > 3) +{{ $orderNums->count() - 3 }} more @endif
                                </div>
                            @endif
                        </td>
                        <td class="text-end">₹{{ number_format($s->amount_paise / 100, 2) }}</td>
                        <td class="text-end text-danger">
                            @if(($s->fees_paise + $s->tax_paise) > 0)
                                -₹{{ number_format(($s->fees_paise + $s->tax_paise) / 100, 2) }}
                            @else
                                ₹0.00
                            @endif
                        </td>
                        <td class="text-end fw-bold text-success">₹{{ number_format($s->net_amount_paise / 100, 2) }}</td>
                        <td class="text-muted">{{ ($s->settled_at ?? $s->created_at)?->format('d M Y, h:i A') ?? '-' }}</td>
                        <td>
                            <span class="badge {{ $s->status === 'settlement_reconciled' ? 'bg-success' : 'bg-warning text-dark' }}">
                                {{ $s->status === 'settlement_reconciled' ? 'SETTLED' : $s->status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No settlements paid by Admin yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($transfers->isNotEmpty())
    <div class="md-card p-4">
        <h5 class="fw-bold mb-3">Gateway Route Transfers</h5>
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead><tr><th>Transfer ID</th><th>Payment ID</th><th>Gross</th><th>Commission</th><th>Net Transfer</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($transfers as $t)
                        <tr>
                            <td><code>{{ $t->provider_transfer_id ?? 'TRF-' . $t->id }}</code></td>
                            <td><code>{{ $t->provider_payment_id }}</code></td>
                            <td>₹{{ number_format($t->amount_paise / 100, 2) }}</td>
                            <td>₹{{ number_format($t->commission_paise / 100, 2) }}</td>
                            <td class="fw-semibold">₹{{ number_format($t->net_amount_paise / 100, 2) }}</td>
                            <td><span class="badge bg-info text-dark">{{ $t->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
