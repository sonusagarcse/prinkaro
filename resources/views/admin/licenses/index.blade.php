@extends('layouts.admin')

@section('title', 'License Management – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">License Management</h3>
            <p class="text-muted small mb-0">Issue, renew, suspend, revoke licenses and manage registered devices</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Admin</a>
    </div>

    @if(session('issued_license_key'))
        <div class="alert alert-warning border-warning">
            <strong>New License Key (copy now — shown once):</strong>
            <code class="fs-5 ms-2">{{ session('issued_license_key') }}</code>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Issue New License</h5>
                <form method="POST" action="{{ route('admin.licenses.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Shop</label>
                        <select class="form-select" name="shop_id" required>
                            @foreach($shops as $shop)
                                <option value="{{ $shop->id }}">{{ $shop->name }} ({{ $shop->city }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Plan</label>
                        <select class="form-select" name="plan_id" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->max_devices }} Dev / {{ $plan->max_printers }} Prt)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Billing Cycle</label>
                        <select class="form-select" name="billing_cycle" id="issueBillingCycle" required>
                            <option value="trial">Free Trial (14 Days)</option>
                            <option value="monthly" selected>Monthly (30 Days)</option>
                            <option value="quarterly">Quarterly (90 Days)</option>
                            <option value="half_yearly">Half-Yearly (180 Days)</option>
                            <option value="annual">Annual (365 Days)</option>
                            <option value="custom">Custom Days</option>
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="issueCustomDaysGroup">
                        <label class="form-label fw-semibold">Custom Days</label>
                        <input type="number" class="form-control" name="custom_days" id="issueCustomDaysInput" min="1" max="3650" placeholder="e.g. 15">
                    </div>
                    <button type="submit" class="btn btn-pk-primary w-100 fw-semibold">Generate License Key</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Issued Licenses</h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Shop</th>
                                <th>Plan</th>
                                <th>Devices</th>
                                <th>Expires</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($licenses as $license)
                                <tr>
                                    <td class="fw-semibold">{{ $license->license_code }}</td>
                                    <td>{{ $license->shop?->name }}</td>
                                    <td>{{ $license->plan?->name }}</td>
                                    <td>{{ $license->devices->where('status', 'active')->count() }} / {{ $license->max_devices }}</td>
                                    <td>{{ $license->expires_at?->format('d M Y') }}</td>
                                    <td>
                                        <span class="badge {{ $license->status === 'ACTIVE' ? 'bg-success' : ($license->status === 'PENDING_ACTIVATION' ? 'bg-info' : 'bg-danger') }}">
                                            {{ $license->status }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button"
                                                class="btn btn-outline-primary btn-sm js-extend-license-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#renewLicenseModal"
                                                data-action="{{ route('admin.licenses.renew', $license) }}"
                                                data-code="{{ $license->license_code }}"
                                                data-shop="{{ $license->shop?->name }}"
                                                data-plan-id="{{ $license->plan_id }}"
                                                data-plan-name="{{ $license->plan?->name }}"
                                                data-expires="{{ $license->expires_at?->format('d M Y') ?? 'N/A' }}">
                                                Extend / Renew
                                            </button>
                                            <form method="POST" action="{{ route('admin.licenses.status', $license) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="{{ $license->status === 'SUSPENDED' ? 'ACTIVE' : 'SUSPENDED' }}">
                                                <button type="submit" class="btn btn-outline-warning btn-sm">
                                                    {{ $license->status === 'SUSPENDED' ? 'Reactivate' : 'Suspend' }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No licenses issued yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $licenses->links() }}</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="renewLicenseModal" tabindex="-1" aria-labelledby="renewLicenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="renewLicenseForm" action="">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="renewLicenseModalLabel">Extend / Renew License</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-3">
                        <div><strong>Shop:</strong> <span id="renewModalShop">-</span></div>
                        <div><strong>License:</strong> <code id="renewModalCode">-</code></div>
                        <div><strong>Current Expiry:</strong> <span id="renewModalExpires">-</span></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Plan</label>
                        <select class="form-select" name="plan_id" id="renewModalPlanId" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->max_devices }} Dev / {{ $plan->max_printers }} Prt)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Extension / Billing Cycle</label>
                        <select class="form-select" name="billing_cycle" id="renewModalCycle" required>
                            <option value="custom" selected>Custom Days (e.g. +15 Days)</option>
                            <option value="trial">Trial (14 Days)</option>
                            <option value="monthly">Monthly (30 Days)</option>
                            <option value="quarterly">Quarterly (90 Days)</option>
                            <option value="half_yearly">Half-Yearly (180 Days)</option>
                            <option value="annual">Annual (365 Days)</option>
                        </select>
                    </div>
                    <div class="mb-2" id="renewCustomDaysGroup">
                        <label class="form-label fw-semibold">Days to Add</label>
                        <input type="number" class="form-control" name="custom_days" id="renewCustomDaysInput" min="1" max="3650" value="15" required>
                        <div class="form-text">Active license me current expiry ke baad days judenge; expired hone par aaj se add honge.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pk-primary fw-semibold">Extend / Renew License</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const issueCycle = document.getElementById('issueBillingCycle');
    const issueGroup = document.getElementById('issueCustomDaysGroup');
    const issueInput = document.getElementById('issueCustomDaysInput');
    if (issueCycle && issueGroup && issueInput) {
        const syncIssueCustom = () => {
            const isCustom = issueCycle.value === 'custom';
            issueGroup.classList.toggle('d-none', !isCustom);
            issueInput.required = isCustom;
            if (!isCustom) issueInput.value = '';
        };
        issueCycle.addEventListener('change', syncIssueCustom);
        syncIssueCustom();
    }

    const renewForm = document.getElementById('renewLicenseForm');
    const renewShop = document.getElementById('renewModalShop');
    const renewCode = document.getElementById('renewModalCode');
    const renewExpires = document.getElementById('renewModalExpires');
    const renewPlanSelect = document.getElementById('renewModalPlanId');
    const renewCycle = document.getElementById('renewModalCycle');
    const renewCustomGroup = document.getElementById('renewCustomDaysGroup');
    const renewCustomInput = document.getElementById('renewCustomDaysInput');

    const syncRenewCustom = () => {
        if (!renewCycle || !renewCustomGroup || !renewCustomInput) return;
        const isCustom = renewCycle.value === 'custom';
        renewCustomGroup.classList.toggle('d-none', !isCustom);
        renewCustomInput.required = isCustom;
        if (isCustom && !renewCustomInput.value) renewCustomInput.value = '15';
        if (!isCustom) renewCustomInput.value = '';
    };

    if (renewCycle) {
        renewCycle.addEventListener('change', syncRenewCustom);
        syncRenewCustom();
    }

    document.querySelectorAll('.js-extend-license-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            renewForm.action = btn.dataset.action || '';
            renewShop.textContent = btn.dataset.shop || '-';
            renewCode.textContent = btn.dataset.code || '-';
            renewExpires.textContent = btn.dataset.expires || 'N/A';

            const planId = btn.dataset.planId;
            if (planId && renewPlanSelect) {
                let opt = Array.from(renewPlanSelect.options).find((o) => o.value === planId);
                if (!opt && btn.dataset.planName) {
                    opt = new Option(btn.dataset.planName, planId);
                    renewPlanSelect.add(opt);
                }
                if (opt) renewPlanSelect.value = planId;
            }
            if (renewCycle) {
                renewCycle.value = 'custom';
                if (renewCustomInput) renewCustomInput.value = '15';
                syncRenewCustom();
            }
        });
    });
});
</script>
@endsection
