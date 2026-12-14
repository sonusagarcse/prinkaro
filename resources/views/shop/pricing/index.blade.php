@extends('layouts.shop')

@section('title', 'Pricing Management – ' . $shop->name)
@section('page_title', 'Pricing & Rates')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-0">Simple Pricing Setup</h3>
            <p class="text-muted small mb-0">{{ $shop->name }} &bull; Manage Passport Photo, Aadhar/PAN, Document Rates &amp; Coupons in one place</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('shop.print-settings.edit') }}" class="btn btn-outline-primary btn-sm">Photo Size &amp; Layout Settings</a>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
        </div>
    </div>

    <!-- 1. Passport Photo & Aadhar/PAN Rates -->
    <div class="card card-pk p-4 mb-4 border-start border-4 border-primary">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="bi bi-person-badge text-primary me-2"></i>Passport Photo &amp; Aadhar / PAN Rates</h5>
                <small class="text-muted">Fixed sheet or per-photo pricing synced directly with Customer Portal</small>
            </div>
        </div>
        <form method="POST" action="{{ route('shop.pricing.special-rates') }}">
            @csrf
            @method('PUT')
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Passport Billing Type</label>
                    <select name="passport_pricing_mode" id="passportBillingMode" class="form-select form-select-sm">
                        <option value="per_sheet" @selected(($passportConfig['pricing_mode'] ?? 'per_sheet') === 'per_sheet')>Per Sheet (Fixed A4/A3)</option>
                        <option value="per_photo" @selected(($passportConfig['pricing_mode'] ?? 'per_sheet') === 'per_photo')>Per Photo (Rate × Count)</option>
                    </select>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Passport A4 Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_sheet_a4" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['A4'] ?? 30 }}" required>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Passport A3 Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_sheet_a3" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['A3'] ?? 60 }}" required>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Passport 4x6 Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_sheet_4x6" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['4x6'] ?? 20 }}">
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Per Photo Rate (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_photo" class="form-control form-control-sm" value="{{ $passportConfig['price_per_photo'] ?? 5 }}" required>
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">Aadhar / PAN Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="id_card_price" class="form-control form-control-sm" value="{{ $passportConfig['id_card_price'] ?? 20 }}" required>
                </div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-2">
                <small class="text-muted">Tip: Choose <strong>Per Sheet</strong> for a fixed sheet rate, or <strong>Per Photo</strong> to multiply rate by selected photo count. Aadhar/PAN always prints Front + Back on 1 A4 sheet.</small>
                <button type="submit" class="btn btn-pk-primary btn-sm px-3 fw-semibold">Save Passport &amp; ID Rates</button>
            </div>
        </form>
    </div>

    <!-- 2. Standard Document & PDF / Macro Print Rates -->
    <div class="row g-4 mb-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4 h-100">
                <h5 class="fw-bold mb-1">Add / Update Document Rate</h5>
                <p class="small text-muted mb-3">Used for PDFs, Images &amp; Macro Print pages.</p>
                <form method="POST" action="{{ route('shop.pricing.rule') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Paper Size</label>
                        <select name="paper_size" class="form-select form-select-sm">
                            @foreach(\App\Models\PricingRule::PAPER_SIZES as $sizeKey => $sizeLabel)
                                <option value="{{ $sizeKey }}">{{ $sizeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Color / B&amp;W</label>
                        <select name="print_mode" class="form-select form-select-sm">
                            <option value="bw">Black &amp; White</option>
                            <option value="grayscale">Grayscale</option>
                            <option value="color">Color</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Single / Double Side</label>
                        <select name="print_side" class="form-select form-select-sm">
                            <option value="single">Single Side (1 side / page)</option>
                            <option value="double">Double Side (back-to-back)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Rate per Printed Side (₹)</label>
                        <input type="number" step="0.01" min="0" name="price_per_side" class="form-control form-control-sm" value="2.00" required>
                        <div class="form-text small">Example: ₹2/side on 10 pages = ₹20 total.</div>
                    </div>
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100 fw-semibold">Save Document Rate</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="fw-bold mb-0">Document Print Rates</h5>
                        <small class="text-muted">Edit any rate inline and click Update</small>
                    </div>
                    <span class="badge bg-light text-dark border">{{ $rules->count() }} Rules</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Paper</th>
                                <th>Color / B&amp;W</th>
                                <th>Side</th>
                                <th>Rate / Side (₹)</th>
                                <th>Active</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rules as $rule)
                                <tr>
                                    <form method="POST" action="{{ route('shop.pricing.rule.update', $rule) }}" id="ruleEditForm{{ $rule->id }}">
                                        @csrf
                                        @method('PUT')
                                    </form>
                                    <td>
                                        <select name="paper_size" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 105px;">
                                            @foreach(\App\Models\PricingRule::PAPER_SIZES as $sizeKey => $sizeLabel)
                                                <option value="{{ $sizeKey }}" @selected($rule->paper_size === $sizeKey)>{{ $sizeLabel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="print_mode" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 100px;">
                                            <option value="bw" @selected($rule->print_mode === 'bw')>B&amp;W</option>
                                            <option value="grayscale" @selected($rule->print_mode === 'grayscale')>Grayscale</option>
                                            <option value="color" @selected($rule->print_mode === 'color')>Color</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="print_side" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 90px;">
                                            <option value="single" @selected($rule->print_side === 'single')>Single</option>
                                            <option value="double" @selected($rule->print_side === 'double')>Double</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="1000" name="price_per_side" form="ruleEditForm{{ $rule->id }}" class="form-control form-control-sm" style="width: 82px;" value="{{ number_format((float) $rule->price_per_side, 2, '.', '') }}" required>
                                    </td>
                                    <td>
                                        <input type="hidden" name="is_active" value="0" form="ruleEditForm{{ $rule->id }}">
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="is_active" value="1" form="ruleEditForm{{ $rule->id }}" @checked($rule->is_active)>
                                            <span class="badge {{ $rule->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $rule->is_active ? 'On' : 'Off' }}</span>
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="submit" form="ruleEditForm{{ $rule->id }}" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-check2"></i> Update
                                        </button>
                                        <form method="POST" action="{{ route('shop.pricing.rule.destroy', $rule) }}" class="d-inline" onsubmit="return confirm('Delete this pricing rule ({{ $rule->paper_size }} / {{ strtoupper($rule->print_mode) }} / {{ $rule->print_side }})?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Rule">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">No pricing rules configured yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Discount Coupons -->
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4 h-100">
                <h5 class="fw-bold mb-1">Add Discount Coupon</h5>
                <p class="small text-muted mb-3">Optional promo codes for regular customers.</p>
                <form method="POST" action="{{ route('shop.pricing.coupon') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Coupon Code</label>
                        <input type="text" name="code" class="form-control form-control-sm" placeholder="e.g. SAVE10" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Discount Type</label>
                            <select name="discount_type" class="form-select form-select-sm">
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed (₹)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Value</label>
                            <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control form-control-sm" placeholder="10" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-semibold">Save Coupon</button>
                </form>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card card-pk p-4 h-100">
                <h5 class="fw-bold mb-3">Saved Coupons</h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Discount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($coupons as $coupon)
                                <tr>
                                    <td class="fw-bold"><code>{{ $coupon->code }}</code></td>
                                    <td>
                                        {{ $coupon->discount_type === 'percent' ? number_format((float) $coupon->discount_value, 0) . '%' : '₹' . number_format((float) $coupon->discount_value, 2) }}
                                    </td>
                                    <td>
                                        <span class="badge {{ $coupon->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $coupon->is_active ? 'Active' : 'Off' }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-3">No coupons added yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
