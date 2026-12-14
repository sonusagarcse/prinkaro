@extends('layouts.shop')

@section('title', 'Payments & Refunds – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Payments &amp; Receipts</h3>
            <p class="text-muted small mb-0">{{ $shop->name }} &bull; Successful Paid Online Payments Only</p>
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>

    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Gateway Payment ID</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Paid At</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr>
                            <td class="fw-semibold">{{ $payment->order?->order_number }}</td>
                            <td><code>{{ $payment->gateway_payment_id ?? '-' }}</code></td>
                            <td>₹{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>
                                <span class="badge {{ $payment->status === 'success' ? 'bg-success' : ($payment->status === 'refunded' ? 'bg-info' : 'bg-warning text-dark') }}">
                                    {{ strtoupper($payment->status) }}
                                </span>
                            </td>
                            <td>{{ $payment->paid_at?->format('d M Y H:i') ?? '-' }}</td>
                            <td class="text-end">
                                @if($payment->status === 'success')
                                    <button type="button"
                                            class="btn btn-outline-danger btn-sm"
                                            onclick="openRefundOtpModal(@js($payment->order?->order_number ?? ('#' . $payment->order_id)), @js($payment->gateway_payment_id ?? ('#' . $payment->id)), {{ (float) $payment->amount }}, @js(route('shop.payments.refund.send-otp', $payment)), @js(route('shop.payments.refund', $payment)))">
                                        Refund
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $payments->links() }}</div>
    </div>
</div>

<!-- Email OTP Refund Verification Modal -->
<div class="modal fade" id="refundOtpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-shield-check me-2"></i>Verify Refund via Email OTP
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="refundOtpForm" action="">
                @csrf
                <div class="modal-body">
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Order #</div>
                                <div class="fw-bold small" id="refundOrderNo">-</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Refund Amount</div>
                                <div class="fw-bold text-danger" id="refundAmountText">₹0.00</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Refund Reason</label>
                        <input type="text" name="reason" class="form-control form-control-sm" value="Shop initiated refund" maxlength="255">
                    </div>

                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="small">
                                <strong>Step 1:</strong> Send OTP to Shop Email<br>
                                <code>{{ $shopEmail ?: 'Not configured' }}</code>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="sendRefundOtpBtn" onclick="sendShopRefundOtp()" @disabled(empty($shopEmail))>
                                <i class="bi bi-envelope-check me-1"></i>Send OTP
                            </button>
                        </div>
                        <div id="refundOtpStatusMsg" class="small mt-2 d-none"></div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Step 2: Enter 6-Digit Email OTP</label>
                        <input type="text" name="otp" id="refundOtpInput" class="form-control form-control-sm" maxlength="6" pattern="\d{6}" placeholder="Enter 6-digit OTP from shop email" required>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Verify OTP &amp; Process Refund
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let currentRefundSendOtpUrl = '';

    function openRefundOtpModal(orderNo, paymentId, amount, sendOtpUrl, confirmUrl) {
        currentRefundSendOtpUrl = sendOtpUrl;
        document.getElementById('refundOrderNo').textContent = orderNo;
        document.getElementById('refundAmountText').textContent = '₹' + Number(amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('refundOtpForm').setAttribute('action', confirmUrl);
        document.getElementById('refundOtpInput').value = '';
        const msgEl = document.getElementById('refundOtpStatusMsg');
        msgEl.className = 'small mt-2 d-none';
        msgEl.textContent = '';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('refundOtpModal')).show();
    }

    async function sendShopRefundOtp() {
        if (!currentRefundSendOtpUrl) return;
        const btn = document.getElementById('sendRefundOtpBtn');
        const msgEl = document.getElementById('refundOtpStatusMsg');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';
        msgEl.className = 'small mt-2 d-none';

        try {
            const res = await fetch(currentRefundSendOtpUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            if (res.ok && data.success) {
                msgEl.className = 'small mt-2 text-success fw-semibold';
                msgEl.textContent = data.message;
                document.getElementById('refundOtpInput').focus();
            } else {
                msgEl.className = 'small mt-2 text-danger fw-semibold';
                msgEl.textContent = data.message || 'Could not send refund OTP.';
            }
        } catch (err) {
            msgEl.className = 'small mt-2 text-danger fw-semibold';
            msgEl.textContent = 'Network error while sending OTP.';
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-envelope-check me-1"></i>Resend OTP';
        }
    }
</script>
@endsection
