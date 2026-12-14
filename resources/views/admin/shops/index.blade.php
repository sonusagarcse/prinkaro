@extends('layouts.admin')

@section('title', 'Manage Shops – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Registered Shops</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr><th>ID / Shop</th><th>Owner &amp; Contact</th><th>City</th><th>Orders</th><th>Printers</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    @foreach($shops as $shop)
                        <tr>
                            <td class="fw-semibold">
                                <span class="text-muted">#{{ $shop->id }}</span> {{ $shop->name }}
                                <div class="text-muted">{{ $shop->slug }}</div>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $shop->owner?->name }}</div>
                                <div class="text-muted">{{ $shop->email ?? $shop->owner?->email }} &bull; {{ $shop->mobile }}</div>
                            </td>
                            <td>{{ $shop->city }}, {{ $shop->state }}</td>
                            <td>{{ $shop->orders_count }}</td>
                            <td>{{ $shop->printers_count }}</td>
                            <td><span class="badge {{ $shop->status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ $shop->status }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.shops.show', $shop) }}" class="btn btn-outline-primary btn-sm me-1">
                                    <i class="bi bi-eye me-1"></i>View
                                </a>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm me-1"
                                        onclick="openResetOnlineModal({{ $shop->id }}, @js($shop->name), {{ (int) ($shop->online_orders_count ?? 0) }}, {{ (float) ($onlineRevenueMap[$shop->id] ?? 0) }}, @js(route('admin.shops.reset-online.send-otp', $shop)), @js(route('admin.shops.reset-online.confirm', $shop)))">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Online
                                </button>
                                <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-warning btn-sm">{{ $shop->status === 'suspended' ? 'Activate' : 'Suspend' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $shops->links() }}</div>
    </div>
</div>

<!-- Reset Online Transactions Modal with Email OTP -->
<div class="modal fade" id="resetOnlineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-shield-exclamation me-2"></i>Reset Online Transactions
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="resetOnlineForm" action="">
                @csrf
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Clear online demo orders, payments, online revenue entries, and settlements for <strong id="resetShopName"></strong>.
                        <span class="text-success fw-semibold">Cash orders, printers, agent license, KYC, and pricing remain safe.</span>
                    </p>

                    <div class="row g-2 mb-3 text-center">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Online Orders</div>
                                <div class="fw-bold fs-6" id="resetOnlineOrdersCount">0</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light border">
                                <div class="small text-muted">Online Revenue</div>
                                <div class="fw-bold fs-6 text-primary" id="resetOnlineRevenueAmt">₹0.00</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason</label>
                        <input type="text" name="reset_reason" class="form-control form-control-sm" value="Onboarding live demo cleanup" required>
                    </div>

                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="small">
                                <strong>Step 1:</strong> Send 6-digit OTP to<br>
                                <code>sonusagarpoly@gmail.com</code>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="sendResetOtpBtn" onclick="sendShopResetOtp()">
                                <i class="bi bi-envelope-check me-1"></i>Send OTP
                            </button>
                        </div>
                        <div id="resetOtpStatusMsg" class="small mt-2 d-none"></div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Step 2: Enter 6-Digit Email OTP</label>
                        <input type="text" name="otp" id="resetOtpInput" class="form-control form-control-sm" maxlength="6" pattern="\d{6}" placeholder="Enter 6-digit OTP from sonusagarpoly@gmail.com" required>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold" id="confirmResetSubmitBtn">
                        <i class="bi bi-trash3 me-1"></i>Verify OTP &amp; Reset Online Records
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let currentSendOtpUrl = '';

    function openResetOnlineModal(shopId, shopName, onlineOrders, onlineRevenue, sendOtpUrl, confirmUrl) {
        currentSendOtpUrl = sendOtpUrl;
        document.getElementById('resetShopName').textContent = shopName;
        document.getElementById('resetOnlineOrdersCount').textContent = String(onlineOrders);
        document.getElementById('resetOnlineRevenueAmt').textContent = '₹' + Number(onlineRevenue || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('resetOnlineForm').setAttribute('action', confirmUrl);
        document.getElementById('resetOtpInput').value = '';
        const msgEl = document.getElementById('resetOtpStatusMsg');
        msgEl.className = 'small mt-2 d-none';
        msgEl.textContent = '';

        const modalEl = document.getElementById('resetOnlineModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    async function sendShopResetOtp() {
        if (!currentSendOtpUrl) return;
        const btn = document.getElementById('sendResetOtpBtn');
        const msgEl = document.getElementById('resetOtpStatusMsg');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';
        msgEl.className = 'small mt-2 d-none';

        try {
            const res = await fetch(currentSendOtpUrl, {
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
                document.getElementById('resetOtpInput').focus();
            } else {
                msgEl.className = 'small mt-2 text-danger fw-semibold';
                msgEl.textContent = data.message || 'Could not send OTP.';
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
