@extends('layouts.shop')

@section('title', 'Plans & License Purchase – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-0">Plans &amp; Subscription</h3>
            <p class="text-muted small mb-0">{{ $shop->name }} &mdash; Claim your free demo or purchase a plan to generate your license code.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('shop.license.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-key me-1"></i> License &amp; Devices
            </a>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
        </div>
    </div>

    @if($license)
        <div class="card card-pk p-4 mb-4 border-start border-4 {{ $license->isValidForUse() ? 'border-success' : 'border-warning' }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <span class="badge {{ $license->isValidForUse() ? 'bg-success' : 'bg-warning text-dark' }} mb-2">
                        {{ $license->type === 'trial' ? 'DEMO / TRIAL LICENSE' : strtoupper($license->type) . ' LICENSE' }} &bull; {{ $license->status }}
                    </span>
                    <h5 class="fw-bold mb-1">{{ $license->plan?->name ?? 'Active Plan' }}</h5>
                    <div class="small text-muted">
                        License Code: <strong class="text-dark user-select-all">{{ $license->license_code }}</strong>
                        &middot; Valid Until: <strong>{{ $license->isLifetime() ? 'Lifetime (Never Expires)' : ($license->expires_at?->format('d M Y') ?? '—') }}</strong>
                    </div>
                </div>

                @if($license->isValidForUse() && $canManage)
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small fw-semibold text-muted">Activation Key:</span>
                        @if(!empty($licenseKeyPlain))
                            <code id="plansPageKey" class="fs-6 px-2 py-1 rounded bg-light border user-select-all" data-plain="{{ $licenseKeyPlain }}" data-masked="PKR-••••-••••-••••-••••">PKR-••••-••••-••••-••••</code>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="const e=document.getElementById('plansPageKey'),i=document.getElementById('plansPageEye'),h=e.textContent===e.dataset.masked;e.textContent=h?e.dataset.plain:e.dataset.masked;i.className=h?'bi bi-eye-slash':'bi bi-eye';" title="Show / Hide Activation Key">
                                <i id="plansPageEye" class="bi bi-eye"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('plansPageKey').dataset.plain)">
                                <i class="bi bi-clipboard me-1"></i>Copy
                            </button>
                        @else
                            <span class="small text-muted fst-italic">Code: <code>{{ $license->license_code }}</code></span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-info border-0 shadow-sm mb-4">
            <i class="bi bi-info-circle me-1"></i>
            <strong>No active license yet.</strong>
            @if($availableDemoPlan)
                Claim the free {{ $availableDemoPlan->demo_days }}-day demo below or purchase a paid plan to generate your license code immediately.
            @else
                Choose a subscription plan below to generate your license code and activate your Windows Print Agent.
            @endif
        </div>
    @endif

    @if($availableDemoPlan && $canManage)
        <div class="card card-pk p-4 mb-4 border-start border-4 border-success bg-success-subtle bg-opacity-25">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <span class="badge bg-success mb-2">FREE {{ (int) ($availableDemoPlan->demo_days ?? 14) }}-DAY DEMO PLAN</span>
                    <h5 class="fw-bold mb-1">{{ $availableDemoPlan->name }}</h5>
                    <p class="small text-muted mb-2">{{ $availableDemoPlan->resolvedDescription() }}</p>
                    <div class="d-flex flex-wrap gap-3 small text-dark">
                        <span><i class="bi bi-pc-display text-success me-1"></i>{{ $availableDemoPlan->max_devices }} Device(s)</span>
                        <span><i class="bi bi-printer text-success me-1"></i>{{ $availableDemoPlan->max_printers }} Printer(s)</span>
                        <span><i class="bi bi-hdd text-success me-1"></i>{{ $availableDemoPlan->max_storage_mb }} MB Storage</span>
                        <span><i class="bi bi-receipt text-success me-1"></i>{{ $availableDemoPlan->max_monthly_orders }} Orders/mo</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('shop.plans.claim-demo') }}" class="flex-shrink-0">
                    @csrf
                    <button type="submit" class="btn btn-success fw-semibold px-4 py-2">
                        <i class="bi bi-gift me-1"></i> Claim Free Demo &amp; Get License
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if(!$gatewayEnabled)
        <div class="alert alert-warning border-0 shadow-sm mb-4">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Online payment gateway is currently disabled by administrator. Contact {{ $brandName ?? "EazyPrynt" }} Support to activate a paid plan.
        </div>
    @endif

    <div id="planPurchaseError" class="alert alert-danger d-none mb-4"></div>

    @if(!empty($preselectedPlan))
        @php
            $prePrice = $preselectedPlan->priceForCycle($preselectedCycle);
            $preCycleLabel = match ($preselectedCycle) {
                'annual' => 'Yearly (365 days)',
                'lifetime' => 'Lifetime (Never Expires)',
                'quarterly' => 'Quarterly (90 days)',
                'half_yearly' => 'Half-Yearly (180 days)',
                default => 'Monthly (30 days)',
            };
        @endphp
        <div class="card card-pk p-3 mb-4 border-start border-4 border-primary bg-primary-subtle bg-opacity-10">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <span class="badge bg-primary mb-1">SELECTED PLAN READY</span>
                    <h5 class="fw-bold mb-0">{{ $preselectedPlan->name }} &mdash; {{ $preCycleLabel }} (₹{{ number_format($prePrice, 0) }})</h5>
                </div>
                @if($canManage && $gatewayEnabled)
                    <button type="button"
                            class="btn btn-pk-primary btn-sm px-4 py-2 fw-semibold"
                            onclick="document.querySelector('.purchase-plan-btn[data-plan-id=\'{{ $preselectedPlan->id }}\']')?.click()">
                        <i class="bi bi-lock-fill me-1"></i>Proceed to Pay ₹{{ number_format($prePrice, 0) }}
                    </button>
                @endif
            </div>
        </div>
    @endif

    <div class="row g-4">
        @forelse($plans as $plan)
            @php
                $isPreselectedCard = !empty($preselectedPlan) && $preselectedPlan->id === $plan->id;
                $cardCycle = $isPreselectedCard ? ($preselectedCycle ?? 'monthly') : 'monthly';
                $cardPrice = $plan->priceForCycle($cardCycle);
                $isHighlighted = !empty($preselectedPlan) ? $isPreselectedCard : ($plan->is_popular || $plan->slug === 'professional');
            @endphp
            <div class="col-md-4">
                <div class="card card-pk p-4 h-100 d-flex flex-column {{ $isHighlighted ? 'border border-2 border-primary shadow' : '' }}">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h5 class="fw-bold mb-0">{{ $plan->name }}</h5>
                        @if($isPreselectedCard)
                            <span class="badge bg-primary">SELECTED</span>
                        @elseif($plan->is_popular || $plan->slug === 'professional')
                            <span class="badge bg-primary">POPULAR</span>
                        @endif
                    </div>
                    <p class="small text-muted mb-3">{{ $plan->description }}</p>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Billing Cycle</label>
                        <select class="form-select form-select-sm plan-cycle-select" data-plan-id="{{ $plan->id }}">
                            <option value="monthly" data-price="{{ (float) $plan->price_monthly }}" @selected($cardCycle === 'monthly')>Monthly &mdash; ₹{{ number_format((float) $plan->price_monthly, 0) }}</option>
                            @if((float) $plan->price_quarterly > 0)
                                <option value="quarterly" data-price="{{ (float) $plan->price_quarterly }}" @selected($cardCycle === 'quarterly')>Quarterly (90 days) &mdash; ₹{{ number_format((float) $plan->price_quarterly, 0) }}</option>
                            @endif
                            @if((float) $plan->price_half_yearly > 0)
                                <option value="half_yearly" data-price="{{ (float) $plan->price_half_yearly }}" @selected($cardCycle === 'half_yearly')>Half-Yearly (180 days) &mdash; ₹{{ number_format((float) $plan->price_half_yearly, 0) }}</option>
                            @endif
                            @if((float) $plan->price_annual > 0)
                                <option value="annual" data-price="{{ (float) $plan->price_annual }}" @selected($cardCycle === 'annual')>Annual (365 days) &mdash; ₹{{ number_format((float) $plan->price_annual, 0) }}</option>
                            @endif
                            @if((float) ($plan->price_lifetime ?? 0) > 0)
                                <option value="lifetime" data-price="{{ (float) $plan->price_lifetime }}" @selected($cardCycle === 'lifetime')>Lifetime (Never Expires) &mdash; ₹{{ number_format((float) $plan->price_lifetime, 0) }}</option>
                            @endif
                        </select>
                    </div>

                    <div class="fs-3 fw-bold mb-3">
                        ₹<span id="planPrice-{{ $plan->id }}">{{ number_format($cardPrice, 0) }}</span>
                    </div>

                    <ul class="list-unstyled small d-grid gap-2 mb-4">
                        <li><i class="bi bi-check2 text-success me-1"></i> {{ $plan->max_devices }} Windows Print Agent(s)</li>
                        <li><i class="bi bi-check2 text-success me-1"></i> Up to {{ $plan->max_printers }} Printer(s)</li>
                        <li><i class="bi bi-check2 text-success me-1"></i> {{ $plan->max_storage_mb }} MB Document Storage</li>
                        <li><i class="bi bi-check2 text-success me-1"></i> {{ number_format($plan->max_monthly_orders) }} Monthly Orders</li>
                        @foreach($plan->features ?? [] as $feat)
                            <li><i class="bi bi-check2 text-success me-1"></i> {{ $feat }}</li>
                        @endforeach
                    </ul>

                    @if($canManage)
                        <button type="button"
                                class="btn {{ $plan->slug === 'professional' ? 'btn-pk-primary' : 'btn-outline-primary' }} mt-auto w-100 purchase-plan-btn"
                                data-plan-id="{{ $plan->id }}"
                                @disabled(!$gatewayEnabled)>
                            <i class="bi bi-bag-check me-1"></i>
                            {{ $license ? 'Upgrade / Renew with ' . $plan->name : 'Purchase ' . $plan->name }}
                        </button>
                    @else
                        <span class="small text-muted mt-auto">Only Shop Owner / Manager can purchase plans.</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card card-pk p-4 text-center text-muted">No paid plans are currently active.</div>
            </div>
        @endforelse
    </div>
</div>

@if($canManage && $gatewayEnabled)
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
document.querySelectorAll('.plan-cycle-select').forEach(sel => {
    sel.addEventListener('change', () => {
        const opt = sel.options[sel.selectedIndex];
        const priceEl = document.getElementById('planPrice-' + sel.dataset.planId);
        if (priceEl && opt) {
            priceEl.textContent = Number(opt.dataset.price || 0).toLocaleString('en-IN');
        }
    });
});

document.querySelectorAll('.purchase-plan-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
        const planId = btn.dataset.planId;
        const cycleSel = document.querySelector(`.plan-cycle-select[data-plan-id="${planId}"]`);
        const billingCycle = cycleSel ? cycleSel.value : 'monthly';
        const errBox = document.getElementById('planPurchaseError');
        errBox.classList.add('d-none');

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating Order...';

        try {
            const resp = await fetch('{{ route('shop.plans.order') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ plan_id: planId, billing_cycle: billingCycle })
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.message || 'Could not initiate plan purchase.');
            }

            const d = data.data;
            if (d.gateway === 'cashfree') {
                const cashfree = Cashfree({ mode: d.cashfree_mode || 'sandbox' });
                cashfree.checkout({
                    paymentSessionId: d.cashfree_payment_session_id,
                    redirectTarget: '_modal'
                }).then(async (result) => {
                    if (result.error) {
                        errBox.textContent = result.error.message || 'Cashfree checkout cancelled or failed.';
                        errBox.classList.remove('d-none');
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                        return;
                    }
                    const vResp = await fetch('{{ route('shop.plans.verify') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            gateway: 'cashfree',
                            cashfree_order_id: d.cashfree_order_id
                        })
                    });
                    const vData = await vResp.json();
                    if (!vResp.ok || !vData.success) {
                        errBox.textContent = vData.message || 'Payment verification failed.';
                        errBox.classList.remove('d-none');
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                        return;
                    }
                    window.location.href = vData.data.redirect_url;
                });
                return;
            }

            const rzp = new Razorpay({
                key: d.razorpay_key_id,
                amount: d.amount_paise,
                currency: 'INR',
                name: @json($brandName ?? 'EazyPrynt'),
                description: `${d.plan_name} (${d.billing_cycle})`,
                order_id: d.razorpay_order_id,
                prefill: {
                    name: d.shop_name,
                    email: d.email,
                    contact: d.phone
                },
                handler: async function (response) {
                    try {
                        const vResp = await fetch('{{ route('shop.plans.verify') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                razorpay_order_id: response.razorpay_order_id,
                                razorpay_payment_id: response.razorpay_payment_id,
                                razorpay_signature: response.razorpay_signature
                            })
                        });
                        const vData = await vResp.json();
                        if (!vResp.ok || !vData.success) {
                            throw new Error(vData.message || 'Payment verification failed.');
                        }
                        window.location.href = vData.data.redirect_url;
                    } catch (verErr) {
                        errBox.textContent = verErr.message;
                        errBox.classList.remove('d-none');
                    }
                },
                modal: {
                    ondismiss: function () {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                }
            });
            rzp.open();
        } catch (err) {
            errBox.textContent = err.message || 'Unexpected error.';
            errBox.classList.remove('d-none');
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    });
});
</script>
@endif

@if($activatedPopup = session('plan_activated_popup'))
<div class="modal fade" id="planActivatedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #0B3B8C 0%, #1976FF 100%);">
                <div class="mx-auto mb-2 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px; background: rgba(255, 106, 0, 0.22); border: 2px solid #FF6A00; color: #FF8A3D;">
                    <i class="bi bi-check-lg fs-2"></i>
                </div>
                <h4 class="fw-bold mb-1">Congratulations, {{ $activatedPopup['shop_name'] }}!</h4>
                <p class="mb-0 small text-white-50">
                    Your <strong class="text-white">{{ $activatedPopup['plan_name'] }}</strong> plan is now activated.
                </p>
            </div>
            <div class="modal-body p-4 text-center">
                @php
                    $popupKey = $activatedPopup['activation_key'] ?? $activatedPopup['license_code'] ?? '';
                @endphp
                @if(!empty($popupKey))
                    <div class="small text-muted mb-1">{{ !empty($activatedPopup['activation_key']) ? 'Agent Activation Key' : 'License Code' }}</div>
                    <div class="p-2 px-3 rounded-3 d-inline-flex align-items-center gap-2 mb-2" style="background: #F8FAFF; border: 1px dashed #93b4eb;">
                        <code class="fw-bold fs-6 user-select-all" style="color: #0B3B8C;">{{ $popupKey }}</code>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-copy-key="{{ $popupKey }}" onclick="navigator.clipboard?.writeText(this.dataset.copyKey)">Copy</button>
                    </div>
                    @if(!empty($activatedPopup['license_code']))
                        <div class="small text-muted mb-3">License ID: <code>{{ $activatedPopup['license_code'] }}</code></div>
                    @endif
                @endif
                <div class="d-flex gap-2 justify-content-center mt-2">
                    <a href="{{ route('shop.dashboard') }}" class="btn fw-semibold px-4 text-white" style="background: #FF6A00; border-radius: 10px;">
                        Go to Dashboard
                    </a>
                    <button type="button" class="btn btn-outline-secondary px-3" style="border-radius: 10px;" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('planActivatedModal');
        if (el && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(el).show();
        }
    });
</script>
@endif
@endsection
