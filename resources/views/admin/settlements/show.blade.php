@extends('layouts.admin')

@section('title', 'Settle ' . $shop->name . ' – Manual Settlement')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <a href="{{ route('admin.settlements.index') }}" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left me-1"></i>Back to Manual Settlements
        </a>
        <h4 class="fw-bold mt-1 mb-0">{{ $shop->name }} &mdash; Online Payout Review</h4>
        <div class="text-muted small">Verify merchant bank details and per-order online earnings before making the bank transfer</div>
    </div>
    @if($account)
        <a href="{{ route('admin.kyc.show', $account) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-person-vcard me-1"></i>Open Full KYC Record
        </a>
    @endif
</div>

@if($errors->any())
    <div class="alert alert-danger border-0 glass-card mb-4">
        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Settlement could not be completed:</div>
        <ul class="mb-0 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-5">
        <div class="glass-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-bank me-2 text-primary"></i>Merchant Bank Details</h5>
                @if($account)
                    <span class="badge {{ $account->kyc_status === 'active' ? 'bg-success' : 'bg-warning text-dark' }}">
                        KYC: {{ strtoupper($account->kyc_status) }}
                    </span>
                @endif
            </div>

            <div class="small">
                <div class="row py-2 border-bottom">
                    <div class="col-5 text-muted">Shop / Slug</div>
                    <div class="col-7 fw-semibold">{{ $shop->name }} <span class="text-muted">({{ $shop->slug }})</span></div>
                </div>
                <div class="row py-2 border-bottom">
                    <div class="col-5 text-muted">Shop Owner</div>
                    <div class="col-7">
                        <div class="fw-semibold">{{ $shop->owner?->name ?? '-' }}</div>
                        <div class="text-muted">{{ $shop->owner?->phone ?? '-' }} &bull; {{ $shop->owner?->email ?? '-' }}</div>
                    </div>
                </div>

                @if($account)
                    <div class="row py-2 border-bottom">
                        <div class="col-5 text-muted">Beneficiary Name</div>
                        <div class="col-7 fw-semibold">{{ $account->beneficiary_name ?: $account->business_name }}</div>
                    </div>
                    <div class="row py-2 border-bottom">
                        <div class="col-5 text-muted">Bank Account No.</div>
                        <div class="col-7">
                            @if($revealBank && $revealedBank['account_number'])
                                <code class="fs-6 fw-bold text-primary">{{ $revealedBank['account_number'] }}</code>
                                <div class="text-success" style="font-size: 0.72rem;"><i class="bi bi-shield-check me-1"></i>Decrypted &amp; logged in audit trail</div>
                            @else
                                <code class="fs-6">{{ $account->bank_account_last4 ? 'XXXXXXXX' . $account->bank_account_last4 : 'Not Provided' }}</code>
                            @endif
                        </div>
                    </div>
                    <div class="row py-2 border-bottom">
                        <div class="col-5 text-muted">IFSC Code</div>
                        <div class="col-7"><code class="fs-6 fw-semibold">{{ $account->ifsc_code ?: 'Not Provided' }}</code></div>
                    </div>
                    <div class="row py-2 border-bottom">
                        <div class="col-5 text-muted">PAN</div>
                        <div class="col-7">
                            <code>{{ ($revealBank && $revealedBank['pan']) ? $revealedBank['pan'] : ($account->pan_masked ?: 'Not Provided') }}</code>
                        </div>
                    </div>
                    <div class="row py-2">
                        <div class="col-5 text-muted">Contact</div>
                        <div class="col-7">{{ $account->mobile ?: '-' }} &bull; {{ $account->email ?: '-' }}</div>
                    </div>

                    <div class="mt-3">
                        @if($revealBank)
                            <a href="{{ route('admin.settlements.shop', $shop) }}" class="btn btn-outline-secondary btn-sm w-100">
                                <i class="bi bi-eye-slash me-1"></i>Mask Bank Account Number
                            </a>
                        @else
                            <a href="{{ route('admin.settlements.shop', ['shop' => $shop, 'reveal' => 1]) }}" class="btn btn-outline-primary btn-sm w-100">
                                <i class="bi bi-eye me-1"></i>Reveal Full Bank A/C &amp; PAN (Audited)
                            </a>
                        @endif
                    </div>

                    @if($account->kyc_status !== 'active')
                        <div class="alert alert-warning small mt-3 mb-0">
                            <i class="bi bi-exclamation-circle me-1"></i>Merchant KYC status is <strong>{{ $account->kyc_status }}</strong>. Confirm identity before sending funds.
                        </div>
                    @endif
                @else
                    <div class="alert alert-danger small mt-3 mb-0">
                        This merchant has not submitted KYC or bank details yet. Contact the owner before paying out.
                    </div>
                @endif
            </div>
        </div>

        <div class="glass-card p-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-check2-square me-2 text-success"></i>Record Bank Payout &amp; Settle</h5>

            @if($totals['net_paise'] > 0 && $totals['max_entry_id'] > 0)
                <div class="p-3 rounded-3 bg-light border mb-3 small">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Gross Online Orders ({{ $totals['orders_count'] }})</span>
                        <span class="fw-semibold">₹{{ number_format($totals['gross_paise'] / 100, 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Online Refunds Deducted ({{ $totals['refunds_count'] }})</span>
                        <span class="fw-semibold text-danger">-₹{{ number_format($totals['refund_paise'] / 100, 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between pt-2 border-top">
                        <span class="fw-bold text-dark">Exact Net Amount to Pay</span>
                        <span class="fs-5 fw-bold text-success">₹{{ number_format($totals['net_paise'] / 100, 2) }}</span>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.settlements.settle', $shop) }}">
                    @csrf
                    <input type="hidden" name="max_entry_id" value="{{ $totals['max_entry_id'] }}">
                    <input type="hidden" name="expected_net_paise" value="{{ $totals['net_paise'] }}">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Transfer Mode <span class="text-danger">*</span></label>
                        <select name="payout_mode" class="form-select form-select-sm" required>
                            <option value="imps" @selected(old('payout_mode', 'imps') === 'imps')>IMPS</option>
                            <option value="upi" @selected(old('payout_mode') === 'upi')>UPI</option>
                            <option value="neft" @selected(old('payout_mode') === 'neft')>NEFT</option>
                            <option value="rtgs" @selected(old('payout_mode') === 'rtgs')>RTGS</option>
                            <option value="bank_transfer" @selected(old('payout_mode') === 'bank_transfer')>Bank Transfer (Other)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Bank UTR / Transaction Reference <span class="text-danger">*</span></label>
                        <input type="text" name="utr" value="{{ old('utr') }}" class="form-control form-control-sm" placeholder="e.g. UTR432198765432" required minlength="4" maxlength="100">
                        <div class="form-text">Must be unique. Prevents duplicate payouts.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Admin Notes (Optional)</label>
                        <textarea name="notes" rows="2" class="form-control form-control-sm" maxlength="500" placeholder="End-of-day bank payout note...">{{ old('notes') }}</textarea>
                    </div>

                    <div class="form-check mb-3 small">
                        <input class="form-check-input" type="checkbox" value="1" id="confirmBankVerified" name="confirm_bank_verified" required>
                        <label class="form-check-label fw-medium" for="confirmBankVerified">
                            I verified the merchant bank details and transferred exact <strong>₹{{ number_format($totals['net_paise'] / 100, 2) }}</strong>.
                        </label>
                    </div>

                    <button type="submit" class="btn btn-pk-primary w-100 fw-semibold">
                        <i class="bi bi-check-circle me-1"></i>Mark ₹{{ number_format($totals['net_paise'] / 100, 2) }} as Settled
                    </button>
                </form>
            @else
                <div class="alert alert-success small mb-0">
                    <i class="bi bi-check-circle-fill me-1"></i>
                    There is currently <strong>₹0.00</strong> unpaid online balance pending for this shop.
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-7">
        <div class="glass-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Unpaid Online Orders Breakdown</h5>
                    <div class="text-muted small">Strictly online authorized orders minus online refunds awaiting payout</div>
                </div>
                <span class="badge bg-primary-subtle text-primary">{{ $entries->count() }} Ledger Entries</span>
            </div>

            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Ledger #</th>
                            <th>Order &amp; Customer</th>
                            <th>Event</th>
                            <th>Date / Time</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($entries as $entry)
                            @php
                                $amountPaise = (int) round(((float) $entry->amount) * 100);
                                $isNegative = $amountPaise < 0 || $entry->revenue_event === \App\Models\ShopRevenueEntry::EVENT_REFUND;
                            @endphp
                            <tr>
                                <td><code>#{{ $entry->id }}</code></td>
                                <td>
                                    @if($entry->order)
                                        <div class="fw-semibold">{{ $entry->order->order_number }}</div>
                                        <div class="text-muted">{{ $entry->order->customer?->name ?? 'Customer' }} &bull; {{ $entry->order->customer?->phone ?? '-' }}</div>
                                    @else
                                        <span class="text-muted">Manual / Adjustment</span>
                                    @endif
                                </td>
                                <td>
                                    @if($isNegative)
                                        <span class="badge bg-danger-subtle text-danger">Online Refund</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success">Online Print Paid</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ ($entry->recognized_at ?? $entry->created_at)?->format('d M Y, h:i A') }}</td>
                                <td class="text-end fw-semibold {{ $isNegative ? 'text-danger' : 'text-dark' }}">
                                    {{ $isNegative ? '-' : '' }}₹{{ number_format(abs($amountPaise) / 100, 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">No unpaid online entries pending for this shop.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($entries->isNotEmpty())
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="4" class="fw-bold text-end">Net Payable Amount (Gross ₹{{ number_format($totals['gross_paise'] / 100, 2) }} &minus; Refunds ₹{{ number_format($totals['refund_paise'] / 100, 2) }})</td>
                                <td class="text-end fw-bold fs-6 text-success">₹{{ number_format($totals['net_paise'] / 100, 2) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        <div class="glass-card p-4">
            <h5 class="fw-bold mb-3">Recent Settlement History for {{ $shop->name }}</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Settlement ID</th>
                            <th>Mode &amp; UTR</th>
                            <th class="text-center">Orders</th>
                            <th class="text-end">Net Settled</th>
                            <th>Settled At</th>
                            <th class="text-end">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($shopSettlements as $settlement)
                            <tr>
                                <td><code>{{ $settlement->provider_settlement_id }}</code></td>
                                <td>
                                    <span class="badge bg-light text-dark border text-uppercase">{{ $settlement->payout_mode ?: 'N/A' }}</span>
                                    <code>{{ $settlement->utr ?: '-' }}</code>
                                </td>
                                <td class="text-center">{{ $settlement->orders_count ?? 0 }}</td>
                                <td class="text-end fw-semibold text-success">₹{{ number_format($settlement->net_amount_paise / 100, 2) }}</td>
                                <td class="text-muted">
                                    {{ ($settlement->settled_at ?? $settlement->created_at)?->format('d M Y, h:i A') }}
                                    <div style="font-size: 0.72rem;">by {{ $settlement->settledBy?->name ?? 'System' }}</div>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.settlements.receipt', $settlement) }}" class="btn btn-outline-primary btn-sm">View</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-3 text-muted">No prior settlements for this shop.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
