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

    <!-- 2. Standard Document & PDF / Macro Print Rates (Grouped Normal + Unlimited Bulk Slabs) -->
    <div class="row g-4 mb-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4 h-100" id="docRateFormCard">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <h5 class="fw-bold mb-0" id="docRateFormTitle">Add / Edit Document Rate</h5>
                    <button type="button" id="resetDocRateFormBtn" class="btn btn-link btn-sm p-0 text-decoration-none d-none">Reset</button>
                </div>
                <p class="small text-muted mb-3">Set your normal rate and optional bulk slabs (e.g. 10+ → ₹2, 20+ → ₹1).</p>
                <form method="POST" action="{{ route('shop.pricing.rule') }}" id="docRateMainForm">
                    @csrf
                    <input type="hidden" name="min_pages" value="1">
                    <input type="hidden" name="sync_bulk_tiers" value="1">

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Paper Size</label>
                        <select name="paper_size" id="formPaperSize" class="form-select form-select-sm">
                            @foreach(\App\Models\PricingRule::PAPER_SIZES as $sizeKey => $sizeLabel)
                                <option value="{{ $sizeKey }}">{{ $sizeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Color / B&amp;W</label>
                            <select name="print_mode" id="formPrintMode" class="form-select form-select-sm">
                                <option value="bw">Black &amp; White</option>
                                <option value="color">Color</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Side</label>
                            <select name="print_side" id="formPrintSide" class="form-select form-select-sm">
                                <option value="single">Single Side</option>
                                <option value="double">Double Side</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Normal Rate per Side (₹)</label>
                        <input type="number" step="0.01" min="0" max="1000" name="price_per_side" id="formNormalRate" class="form-control form-control-sm" value="3.00" required>
                        <div class="form-text small">Used when printed sides are below your first bulk slab.</div>
                    </div>

                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-primary"><i class="bi bi-layers-half me-1"></i>Bulk Slabs (Optional)</span>
                            <button type="button" id="addBulkTierRowBtn" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.72rem;">
                                <i class="bi bi-plus-lg me-1"></i>Add Bulk Slab
                            </button>
                        </div>
                        <div id="bulkTiersContainer" class="d-flex flex-column gap-2"></div>
                        <div class="text-muted mt-2" style="font-size: 0.71rem;">
                            Example: <strong>10+</strong> sides → <strong>₹2</strong>, <strong>20+</strong> sides → <strong>₹1</strong>.
                            If no higher slab is set, the ₹2 rate applies for 10, 15, 50+ sides too.
                        </div>
                    </div>

                    <button type="submit" class="btn btn-pk-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i>Save Rate &amp; Bulk Slabs
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4 h-100">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0">Document Print Rates</h5>
                        <small class="text-muted">One clean row per paper, color &amp; side — click <strong>Edit Slabs</strong> to add/change bulk offers</small>
                    </div>
                    <span class="badge bg-light text-dark border">{{ $groupedRules->count() }} Groups</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Paper / Mode / Side</th>
                                <th>Normal Rate (₹)</th>
                                <th>Bulk Slabs (Min Sides → ₹/Side)</th>
                                <th>Active</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($groupedRules as $group)
                                @php
                                    $rule = $group['base'];
                                    $slabs = $group['slabs'];
                                    $slabPayload = $slabs->map(fn ($s) => [
                                        'min_pages' => (int) $s->min_pages,
                                        'price_per_side' => number_format((float) $s->price_per_side, 2, '.', ''),
                                    ])->values()->all();
                                @endphp
                                <tr>
                                    <form method="POST" action="{{ route('shop.pricing.rule.update', $rule) }}" id="ruleEditForm{{ $rule->id }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="paper_size" value="{{ $rule->paper_size }}">
                                        <input type="hidden" name="print_mode" value="{{ $rule->print_mode }}">
                                        <input type="hidden" name="print_side" value="{{ $rule->print_side }}">
                                        <input type="hidden" name="min_pages" value="{{ max(1, (int) ($rule->min_pages ?? 1)) }}">
                                    </form>
                                    <td>
                                        <div class="fw-bold text-dark">{{ \App\Models\PricingRule::PAPER_SIZES[$rule->paper_size] ?? $rule->paper_size }}</div>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <span class="badge bg-light text-dark border">{{ strtoupper($rule->print_mode) }}</span>
                                            <span class="badge bg-light text-muted border">{{ ucfirst($rule->print_side) }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="input-group input-group-sm" style="width: 112px;">
                                            <span class="input-group-text">₹</span>
                                            <input type="number" step="0.01" min="0" max="1000" name="price_per_side" form="ruleEditForm{{ $rule->id }}" class="form-control form-control-sm" value="{{ number_format((float) $rule->price_per_side, 2, '.', '') }}" required>
                                        </div>
                                    </td>
                                    <td>
                                        @if($slabs->isNotEmpty())
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($slabs as $slab)
                                                    <span class="badge bg-info-subtle text-primary border d-inline-flex align-items-center gap-1 py-1 px-2" style="font-size: 0.72rem;">
                                                        <strong>{{ (int) $slab->min_pages }}+</strong> &rarr; ₹{{ number_format((float) $slab->price_per_side, 2) }}
                                                        <form method="POST" action="{{ route('shop.pricing.rule.destroy', $slab) }}" class="d-inline m-0" onsubmit="return confirm('Remove bulk slab {{ (int) $slab->min_pages }}+ sides?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn-close" style="font-size: 0.5rem;" title="Remove slab" aria-label="Remove slab"></button>
                                                        </form>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted" style="font-size: 0.74rem;">No bulk slab (flat rate)</span>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="hidden" name="is_active" value="0" form="ruleEditForm{{ $rule->id }}">
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="is_active" value="1" form="ruleEditForm{{ $rule->id }}" @checked($rule->is_active)>
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="submit" form="ruleEditForm{{ $rule->id }}" class="btn btn-outline-primary btn-sm" title="Save Normal Rate & Active Status">
                                            <i class="bi bi-check2"></i> Save
                                        </button>
                                        <button type="button"
                                                class="btn btn-outline-secondary btn-sm edit-slabs-btn"
                                                data-paper="{{ $rule->paper_size }}"
                                                data-mode="{{ $rule->print_mode }}"
                                                data-side="{{ $rule->print_side }}"
                                                data-rate="{{ number_format((float) $rule->price_per_side, 2, '.', '') }}"
                                                data-slabs='@json($slabPayload)'>
                                            <i class="bi bi-layers me-1"></i>Edit Slabs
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
                                <tr><td colspan="5" class="text-center text-muted py-3">No pricing rules configured yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const container = document.getElementById('bulkTiersContainer');
        const addBtn = document.getElementById('addBulkTierRowBtn');
        const resetBtn = document.getElementById('resetDocRateFormBtn');
        const titleEl = document.getElementById('docRateFormTitle');
        const paperEl = document.getElementById('formPaperSize');
        const modeEl = document.getElementById('formPrintMode');
        const sideEl = document.getElementById('formPrintSide');
        const rateEl = document.getElementById('formNormalRate');
        if (!container || !addBtn) return;

        let idx = 0;
        function addTierRow(minVal = '', priceVal = '') {
            const row = document.createElement('div');
            row.className = 'row g-1 align-items-center bulk-tier-row';
            row.innerHTML = `
                <div class="col-5">
                    <div class="input-group input-group-sm">
                        <input type="number" step="1" min="2" max="10000" name="bulk_tiers[${idx}][min_pages]" class="form-control form-control-sm" placeholder="10" value="${minVal}">
                        <span class="input-group-text">+</span>
                    </div>
                </div>
                <div class="col-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">₹</span>
                        <input type="number" step="0.01" min="0" max="1000" name="bulk_tiers[${idx}][price_per_side]" class="form-control form-control-sm" placeholder="2.00" value="${priceVal}">
                    </div>
                </div>
                <div class="col-2 text-end">
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 remove-tier-btn" title="Remove slab">&times;</button>
                </div>
            `;
            row.querySelector('.remove-tier-btn').addEventListener('click', () => row.remove());
            container.appendChild(row);
            idx++;
        }

        addBtn.addEventListener('click', () => addTierRow('', ''));

        document.querySelectorAll('.edit-slabs-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (paperEl) paperEl.value = btn.dataset.paper;
                if (modeEl) modeEl.value = btn.dataset.mode;
                if (sideEl) sideEl.value = btn.dataset.side;
                if (rateEl) rateEl.value = btn.dataset.rate;
                container.innerHTML = '';
                idx = 0;
                let slabs = [];
                try { slabs = JSON.parse(btn.dataset.slabs || '[]'); } catch (_) {}
                if (slabs.length) {
                    slabs.forEach((s) => addTierRow(s.min_pages, s.price_per_side));
                } else {
                    addTierRow('', '');
                }
                if (titleEl) titleEl.textContent = `Edit ${btn.dataset.paper} • ${String(btn.dataset.mode).toUpperCase()} (${btn.dataset.side})`;
                resetBtn?.classList.remove('d-none');
                document.getElementById('docRateFormCard')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });

        resetBtn?.addEventListener('click', () => {
            if (paperEl) paperEl.value = 'A4';
            if (modeEl) modeEl.value = 'bw';
            if (sideEl) sideEl.value = 'single';
            if (rateEl) rateEl.value = '3.00';
            container.innerHTML = '';
            idx = 0;
            if (titleEl) titleEl.textContent = 'Add / Edit Document Rate';
            resetBtn.classList.add('d-none');
        });
    })();
    </script>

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
