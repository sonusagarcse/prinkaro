@extends('layouts.admin')

@section('title', 'Subscription Plans – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Subscription Plans</h3>
            <p class="text-muted small mb-0">Manage Monthly, Yearly &amp; Lifetime pricing, Yearly Save % badge, and plan limits.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>

    <form method="POST" action="{{ route('admin.plans.display.update') }}" class="card card-pk p-4 mb-4">
        @csrf
        @method('PUT')
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h6 class="fw-bold mb-1"><i class="bi bi-sliders text-primary me-2"></i>Billing Cycle Tabs &amp; Yearly Discount Badge</h6>
                <p class="text-muted small mb-0">Control which billing cycles appear on the homepage pricing section and set the <strong>Save X%</strong> badge on Yearly.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <input type="hidden" name="plan_show_monthly" value="0">
                <label class="form-check-label small fw-semibold">
                    <input type="checkbox" name="plan_show_monthly" value="1" class="form-check-input me-1" {{ ($planDisplay['plan_show_monthly'] ?? '1') === '1' ? 'checked' : '' }}> Monthly
                </label>

                <input type="hidden" name="plan_show_yearly" value="0">
                <label class="form-check-label small fw-semibold">
                    <input type="checkbox" name="plan_show_yearly" value="1" class="form-check-input me-1" {{ ($planDisplay['plan_show_yearly'] ?? '1') === '1' ? 'checked' : '' }}> Yearly
                </label>

                <input type="hidden" name="plan_show_lifetime" value="0">
                <label class="form-check-label small fw-semibold">
                    <input type="checkbox" name="plan_show_lifetime" value="1" class="form-check-input me-1" {{ ($planDisplay['plan_show_lifetime'] ?? '1') === '1' ? 'checked' : '' }}> Lifetime
                </label>

                <div class="input-group input-group-sm" style="width: 175px;">
                    <span class="input-group-text">Save %</span>
                    <input type="number" min="0" max="90" name="plan_yearly_save_percent" class="form-control" value="{{ $planDisplay['plan_yearly_save_percent'] ?? '17' }}" required>
                </div>

                <button type="submit" class="btn btn-pk-primary btn-sm px-3 fw-semibold">Save Options</button>
            </div>
        </div>
    </form>

    <div class="row g-4">
        @foreach($plans as $plan)
            <div class="col-md-4">
                <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="card card-pk p-4">
                    @csrf
                    @method('PUT')
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h5 class="fw-bold mb-0">{{ $plan->name }}</h5>
                        <div>
                            @if($plan->is_demo)
                                <span class="badge bg-info text-dark">DEMO ({{ (int) ($plan->demo_days ?? 14) }}D)</span>
                            @endif
                            <span class="badge {{ $plan->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">{{ $plan->resolvedDescription() }}</p>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-1">Monthly (₹)</label>
                            <input type="number" step="0.01" min="0" name="price_monthly" class="form-control form-control-sm" value="{{ $plan->price_monthly }}">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">Yearly (₹)</label>
                            <input type="number" step="0.01" min="0" name="price_annual" class="form-control form-control-sm" value="{{ $plan->price_annual }}">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">Lifetime (₹)</label>
                            <input type="number" step="0.01" min="0" name="price_lifetime" class="form-control form-control-sm" value="{{ $plan->price_lifetime ?? 0 }}">
                        </div>
                    </div>
                    <div class="mb-2"><label class="form-label small">Max Devices</label><input type="number" name="max_devices" class="form-control form-control-sm" value="{{ $plan->max_devices }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Printers</label><input type="number" name="max_printers" class="form-control form-control-sm" value="{{ $plan->max_printers }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Storage (MB)</label><input type="number" name="max_storage_mb" class="form-control form-control-sm" value="{{ $plan->max_storage_mb }}"></div>
                    <div class="mb-2"><label class="form-label small">Max Monthly Orders</label><input type="number" name="max_monthly_orders" class="form-control form-control-sm" value="{{ $plan->max_monthly_orders }}"></div>
                    <div class="mb-2"><label class="form-label small">Demo Duration (Days)</label><input type="number" min="1" max="365" name="demo_days" class="form-control form-control-sm" value="{{ $plan->demo_days ?? 14 }}"></div>
                    @php
                        $ent = $plan->effectiveEntitlements();
                        $rawEnt = is_array($plan->entitlements) ? $plan->entitlements : [];
                        $includedLines = implode("\n", is_array($plan->features) ? $plan->features : []);
                        if (array_key_exists('excluded_features', $rawEnt)) {
                            $excludedLines = implode("\n", is_array($rawEnt['excluded_features']) ? $rawEnt['excluded_features'] : []);
                        } else {
                            $defaultExcluded = [];
                            if (((int) ($ent['max_staff'] ?? 0)) <= 0) $defaultExcluded[] = 'Staff Accounts';
                            if (((int) ($ent['max_branches'] ?? 1)) <= 1) $defaultExcluded[] = 'Multi-Branch Support';
                            if (empty($ent['allow_advanced_reports'])) $defaultExcluded[] = 'Advanced CSV & Revenue Reports';
                            if (empty($ent['allow_customer_history'])) $defaultExcluded[] = 'Customer Order History';
                            if (empty($ent['priority_support'])) $defaultExcluded[] = 'Priority WhatsApp & Remote Support';
                            $excludedLines = implode("\n", $defaultExcluded);
                        }
                    @endphp
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1 text-success"><i class="bi bi-check2-circle me-1"></i>Included Features (&#10003; one per line)</label>
                        <textarea name="features_included_text" rows="4" class="form-control form-control-sm" placeholder="Auto Print Software&#10;Desktop Agent&#10;Personalized Shop QR">{{ $includedLines }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1 text-danger"><i class="bi bi-x-circle me-1"></i>Not Included Features (&times; one per line)</label>
                        <textarea name="features_excluded_text" rows="3" class="form-control form-control-sm" placeholder="Priority Support&#10;Multi-Branch Support">{{ $excludedLines }}</textarea>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small">Max Staff</label>
                            <input type="number" min="0" max="100" name="max_staff" class="form-control form-control-sm" value="{{ $ent['max_staff'] ?? 0 }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Max Branches</label>
                            <input type="number" min="1" max="50" name="max_branches" class="form-control form-control-sm" value="{{ $ent['max_branches'] ?? 1 }}">
                        </div>
                    </div>
                    <div class="d-grid gap-1 mb-3 small">
                        <input type="hidden" name="allow_advanced_reports" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="allow_advanced_reports" value="1" class="form-check-input me-1" {{ !empty($ent['allow_advanced_reports']) ? 'checked' : '' }}> Advanced Reports &amp; CSV
                        </label>
                        <input type="hidden" name="allow_customer_history" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="allow_customer_history" value="1" class="form-check-input me-1" {{ !empty($ent['allow_customer_history']) ? 'checked' : '' }}> Customer History
                        </label>
                        <input type="hidden" name="priority_support" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="priority_support" value="1" class="form-check-input me-1" {{ !empty($ent['priority_support']) ? 'checked' : '' }}> Priority Support
                        </label>
                    </div>
                    <div class="d-flex flex-wrap gap-3 mb-3 small">
                        <input type="hidden" name="is_active" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="is_active" value="1" class="form-check-input me-1" {{ $plan->is_active ? 'checked' : '' }}> Active
                        </label>
                        <input type="hidden" name="is_demo" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="is_demo" value="1" class="form-check-input me-1" {{ $plan->is_demo ? 'checked' : '' }}> Demo Plan
                        </label>
                        <input type="hidden" name="is_popular" value="0">
                        <label class="form-check-label">
                            <input type="checkbox" name="is_popular" value="1" class="form-check-input me-1" {{ $plan->is_popular ? 'checked' : '' }}> Most Popular
                        </label>
                    </div>
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100">Update Plan</button>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
