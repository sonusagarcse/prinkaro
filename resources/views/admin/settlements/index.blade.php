@extends('layouts.admin')

@section('title', 'Manual Merchant Settlements – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-cash-coin text-primary me-2"></i>Manual Merchant Settlements</h4>
        <p class="text-muted small mb-0">
            Online print order payouts only (after refunds). Cash orders and SaaS subscriptions are automatically excluded.
        </p>
    </div>
    <form method="GET" action="{{ route('admin.settlements.index') }}" class="d-flex gap-2">
        <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" style="min-width: 240px;" placeholder="Search shop, beneficiary, IFSC, or UTR...">
        <button type="submit" class="btn btn-pk-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Search</button>
        @if($search !== '')
            <a href="{{ route('admin.settlements.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
        @endif
    </form>
</div>

@if($errors->any())
    <div class="alert alert-danger border-0 glass-card mb-4">
        <ul class="mb-0 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Pending Online Payout</div>
            <div class="fs-4 fw-bold text-warning-emphasis mt-1">₹{{ number_format($totalUnpaidPaise / 100, 2) }}</div>
            <div class="text-muted small">{{ $pendingShopsCount }} merchant(s) &bull; {{ $totalUnpaidOrders }} order(s)</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Settled Today</div>
            <div class="fs-4 fw-bold text-success mt-1">₹{{ number_format($settledTodayPaise / 100, 2) }}</div>
            <div class="text-muted small">{{ now()->format('d M Y') }}</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">All-Time Settled</div>
            <div class="fs-4 fw-bold text-primary mt-1">₹{{ number_format($totalSettledAllTimePaise / 100, 2) }}</div>
            <div class="text-muted small">Reconciled merchant payouts</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Ledger Guard</div>
            <div class="fw-semibold text-dark mt-1"><i class="bi bi-shield-lock-fill text-success me-1"></i>Online Only</div>
            <div class="text-muted small">Atomic entry lock &bull; UTR unique</div>
        </div>
    </div>
</div>

<div class="glass-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0">Unpaid Online Merchant Balances</h5>
            <div class="text-muted small">Review each merchant's order breakdown and verified bank details before transferring funds</div>
        </div>
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2">
            {{ $pendingMerchants->count() }} Pending
        </span>
    </div>

    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Merchant / Shop</th>
                    <th>Bank &amp; KYC Details</th>
                    <th class="text-center">Online Orders</th>
                    <th class="text-end">Gross Online</th>
                    <th class="text-end">Refunds</th>
                    <th class="text-end">Net Payable</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendingMerchants as $row)
                    @php
                        $shop = $row['shop'];
                        $account = $row['account'];
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold text-dark">{{ $shop->name }}</div>
                            <div class="text-muted">Owner: {{ $shop->owner?->name ?? 'N/A' }} &bull; {{ $shop->owner?->phone ?? '-' }}</div>
                            @if($row['oldest_at'])
                                <div class="text-muted" style="font-size: 0.72rem;">
                                    Orders: {{ $row['oldest_at']->format('d M h:i A') }} – {{ $row['latest_at']?->format('d M h:i A') }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($account)
                                <div class="fw-medium">{{ $account->beneficiary_name ?: $account->business_name }}</div>
                                <div class="text-muted">
                                    A/C: <code>{{ $account->bank_account_last4 ? '****' . $account->bank_account_last4 : 'Not set' }}</code>
                                    &bull; IFSC: <code>{{ $account->ifsc_code ?: 'Not set' }}</code>
                                </div>
                                <span class="badge {{ $account->kyc_status === 'active' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">
                                    KYC: {{ $account->kyc_status }}
                                </span>
                            @else
                                <span class="badge bg-danger-subtle text-danger">No KYC / Bank Account Submitted</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span class="badge bg-primary-subtle text-primary">{{ $row['orders_count'] }} Paid</span>
                            @if($row['refunds_count'] > 0)
                                <span class="badge bg-danger-subtle text-danger ms-1">{{ $row['refunds_count'] }} Refund</span>
                            @endif
                        </td>
                        <td class="text-end">₹{{ number_format($row['gross_paise'] / 100, 2) }}</td>
                        <td class="text-end text-danger">
                            @if($row['refund_paise'] > 0)
                                -₹{{ number_format($row['refund_paise'] / 100, 2) }}
                            @else
                                ₹0.00
                            @endif
                        </td>
                        <td class="text-end fw-bold fs-6 text-success">₹{{ number_format($row['net_paise'] / 100, 2) }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.settlements.shop', $shop) }}" class="btn btn-pk-primary btn-sm px-3">
                                Review &amp; Settle <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            <i class="bi bi-check2-circle fs-4 text-success d-block mb-1"></i>
                            All online merchant earnings are currently settled.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="glass-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0">Recent Settled Payout History</h5>
            <div class="text-muted small">Completed bank transfers with UTR references and included order breakdowns</div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Settlement Ref</th>
                    <th>Merchant / Shop</th>
                    <th>Mode &amp; Bank UTR</th>
                    <th class="text-center">Orders</th>
                    <th class="text-end">Net Settled</th>
                    <th>Settled By / Time</th>
                    <th class="text-end">Receipt</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentSettlements as $settlement)
                    <tr>
                        <td>
                            <div class="fw-semibold"><code>{{ $settlement->provider_settlement_id }}</code></div>
                            <span class="badge bg-success-subtle text-success">{{ strtoupper($settlement->provider ?? 'manual') }} &bull; Settled</span>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $settlement->shop?->name ?? 'Shop #' . $settlement->shop_id }}</div>
                            <div class="text-muted">{{ $settlement->merchantAccount?->beneficiary_name ?? $settlement->shop?->owner?->name ?? '-' }}</div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border text-uppercase">{{ $settlement->payout_mode ?: 'N/A' }}</span>
                            <div class="mt-1"><code>{{ $settlement->utr ?: '-' }}</code></div>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-secondary-subtle text-dark">{{ $settlement->orders_count ?? 0 }}</span>
                        </td>
                        <td class="text-end">
                            <div class="fw-bold text-success">₹{{ number_format($settlement->net_amount_paise / 100, 2) }}</div>
                            @if($settlement->fees_paise > 0)
                                <div class="text-muted" style="font-size: 0.72rem;">Gross ₹{{ number_format($settlement->amount_paise / 100, 2) }} (-₹{{ number_format($settlement->fees_paise / 100, 2) }})</div>
                            @endif
                        </td>
                        <td>
                            <div>{{ $settlement->settledBy?->name ?? 'System' }}</div>
                            <div class="text-muted">{{ ($settlement->settled_at ?? $settlement->created_at)?->format('d M Y, h:i A') }}</div>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.settlements.receipt', $settlement) }}" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-receipt me-1"></i>Breakdown
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">No settled payouts recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $recentSettlements->links() }}</div>
</div>
@endsection
