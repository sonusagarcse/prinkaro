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
            <input type="hidden" name="passport_size_fields" value="1">
            @php
                $passportEnabled = (bool) ($shop->settings?->passport_photo_enabled ?? true);
                $enabledSizesArr = $passportConfig['enabled_sizes'] ?? ['A4'];
                $hasA4 = in_array('A4', $enabledSizesArr, true) && !empty($passportConfig['counts_by_size']['A4']);
                $has4x6 = in_array('4x6', $enabledSizesArr, true) && !empty($passportConfig['counts_by_size']['4x6']);
                $currentPaperMode = !$passportEnabled ? 'off' : (($hasA4 && $has4x6) ? 'both' : ($has4x6 ? '4x6' : 'a4'));
                $a4CountsVal = implode(',', $passportConfig['counts_by_size']['A4'] ?? [6, 12, 18, 24, 30, 36, 42]);
                $c4x6Val = implode(',', $passportConfig['counts_by_size']['4x6'] ?? []);
                $activeSizeBadges = [];
                if ($passportEnabled && $hasA4 && $a4CountsVal !== '') $activeSizeBadges[] = "A4 ({$a4CountsVal})";
                if ($passportEnabled && $has4x6 && $c4x6Val !== '') $activeSizeBadges[] = "4x6 ({$c4x6Val})";
            @endphp
            <div class="row g-3 align-items-end">
                @php
                    $billingMode = $passportConfig['pricing_mode'] ?? 'per_sheet';
                    $idCardRateVal = (isset($passportConfig['id_card_price']) && (float) $passportConfig['id_card_price'] > 0)
                        ? $passportConfig['id_card_price']
                        : '';
                @endphp
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Passport Billing Type</label>
                    <select name="passport_pricing_mode" id="passportBillingMode" class="form-select form-select-sm">
                        <option value="per_sheet" @selected($billingMode === 'per_sheet')>Per Sheet (Fixed A4 / 4x6)</option>
                        <option value="per_photo" @selected($billingMode === 'per_photo')>Per Photo (Rate × Count)</option>
                    </select>
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small fw-semibold">Passport Print Paper</label>
                    <select name="passport_paper_mode" id="passportPaperMode" class="form-select form-select-sm">
                        <option value="a4" @selected($currentPaperMode === 'a4')>A4 Paper (6/row)</option>
                        <option value="4x6" @selected($currentPaperMode === '4x6')>4x6 Photo Paper (4/row)</option>
                        <option value="both" @selected($currentPaperMode === 'both')>Both (A4 &amp; 4x6)</option>
                        <option value="off" @selected($currentPaperMode === 'off')>Disabled (Off)</option>
                    </select>
                </div>
                <div class="col-md-2 col-6 passport-sheet-rate-field {{ $billingMode === 'per_photo' ? 'd-none' : '' }}">
                    <label class="form-label small fw-semibold">A4 Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_sheet_a4" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['A4'] ?? 30 }}">
                </div>
                <div class="col-md-2 col-6 passport-sheet-rate-field {{ $billingMode === 'per_photo' ? 'd-none' : '' }}">
                    <label class="form-label small fw-semibold">4x6 Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_sheet_4x6" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['4x6'] ?? 20 }}">
                </div>
                <div class="col-md-2 col-6 passport-per-photo-rate-field {{ $billingMode === 'per_sheet' ? 'd-none' : '' }}">
                    <label class="form-label small fw-semibold">Per Photo (₹)</label>
                    <input type="number" step="0.01" min="0" name="price_per_photo" class="form-control form-control-sm" value="{{ $passportConfig['price_per_photo'] ?? 5 }}">
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small fw-semibold">ID Sheet (₹)</label>
                    <input type="number" step="0.01" min="0" name="id_card_price" class="form-control form-control-sm" value="{{ $idCardRateVal }}" placeholder="Normal B/W or Color" title="Leave blank to apply normal A4 B/W or Color price">
                </div>
            </div>

            <div class="mt-3 p-3 rounded-3 bg-light border">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small">
                        <span class="fw-semibold text-dark"><i class="bi bi-sliders me-1 text-primary"></i>Sheet Counts &amp; Layout:</span>
                        <span class="badge {{ $passportEnabled ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} ms-1" id="passportPaperStatusBadge">
                            {{ $passportEnabled ? 'Passport Enabled' : 'Passport Off' }}
                        </span>
                        @if(!empty($activeSizeBadges))
                            <span class="text-muted ms-1">{{ implode(' • ', $activeSizeBadges) }}</span>
                        @endif
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-bs-toggle="collapse" data-bs-target="#passportSizesCollapse">
                        Customize Counts &amp; Layout (Optional)
                    </button>
                </div>
                <div class="collapse mt-3" id="passportSizesCollapse">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-semibold mb-1">A4 Photo Counts</label>
                            <input type="text" name="passport_a4_counts" id="passportA4CountsInput" class="form-control form-control-sm" value="{{ $a4CountsVal }}" placeholder="6,12,18,24,30,36,42">
                        </div>
                        <div class="col-md-6 col-12">
                            <label class="form-label small fw-semibold mb-1">4x6 Photo Counts</label>
                            <input type="text" name="passport_4x6_counts" id="passport4x6CountsInput" class="form-control form-control-sm" value="{{ $c4x6Val }}" placeholder="4,8">
                        </div>

                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Width (mm)</label>
                            <input type="number" step="0.5" min="20" max="100" name="photo_width_mm" class="form-control form-control-sm" value="{{ $passportConfig['photo_width_mm'] ?? 35 }}">
                        </div>
                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Height (mm)</label>
                            <input type="number" step="0.5" min="20" max="120" name="photo_height_mm" class="form-control form-control-sm" value="{{ $passportConfig['photo_height_mm'] ?? 45 }}">
                        </div>
                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Photos / Row</label>
                            <input type="number" min="0" max="20" name="photos_per_row" id="passportPhotosPerRowInput" class="form-control form-control-sm" value="{{ $passportConfig['photos_per_row'] ?? ($currentPaperMode === '4x6' ? 4 : 6) }}" title="6 for A4, 4 for 4x6, 0 = Auto-Fit">
                        </div>
                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Spacing (mm)</label>
                            <input type="number" step="0.5" min="0" max="20" name="spacing_mm" class="form-control form-control-sm" value="{{ $passportConfig['spacing_mm'] ?? 2 }}">
                        </div>
                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Margin (mm)</label>
                            <input type="number" step="0.5" min="1" max="30" name="margin_mm" class="form-control form-control-sm" value="{{ $passportConfig['margin_mm'] ?? 3 }}">
                        </div>
                        <div class="col-md-2 col-4 mt-2">
                            <label class="form-label small fw-semibold mb-1">Cut Gap (mm)</label>
                            <input type="number" step="0.5" min="0" max="10" name="cutting_gap_mm" class="form-control form-control-sm" value="{{ $passportConfig['cutting_gap_mm'] ?? 2 }}">
                        </div>
                    </div>
                    <div class="small text-muted mt-2">
                        Selecting <strong>A4 Paper</strong> auto-sets <code>6,12,18,24,30,36,42</code> (6 per row). Selecting <strong>4x6 Photo Paper</strong> auto-sets <code>4,8</code> (4 per row).
                    </div>
                </div>
            </div>

            <div class="mt-3 p-3 rounded-3 border bg-light" id="passportBulkSlabsBox">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="small fw-bold text-primary"><i class="bi bi-layers-half me-1"></i>Passport Photo Bulk Slabs (Optional)</span>
                    <button type="button" id="addPassportBulkTierBtn" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.72rem;">
                        <i class="bi bi-plus-lg me-1"></i>Add Bulk Slab
                    </button>
                </div>
                <div id="passportBulkTiersContainer" class="row g-2"></div>
                <div class="text-muted mt-2" id="passportBulkHint" style="font-size: 0.72rem;">
                    Bulk slabs apply on total photo count: e.g. <strong>12+</strong> photos → <strong>₹4</strong>/photo, <strong>24+</strong> photos → <strong>₹3</strong>/photo.
                </div>
            </div>

            <script>
                (function () {
                    const pBulkContainer = document.getElementById('passportBulkTiersContainer');
                    const pBulkAddBtn = document.getElementById('addPassportBulkTierBtn');
                    const pBulkHint = document.getElementById('passportBulkHint');
                    let pBulkIdx = 0;

                    function addPassportBulkRow(minVal = '', priceVal = '') {
                        if (!pBulkContainer) return;
                        const col = document.createElement('div');
                        col.className = 'col-md-4 col-sm-6 passport-bulk-row';
                        col.innerHTML = `
                            <div class="row g-1 align-items-center">
                                <div class="col-5">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="1" min="2" max="10000" name="passport_bulk_tiers[${pBulkIdx}][min_qty]" class="form-control form-control-sm" placeholder="12" value="${minVal}">
                                        <span class="input-group-text">+</span>
                                    </div>
                                </div>
                                <div class="col-5">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">₹</span>
                                        <input type="number" step="0.01" min="0" max="2000" name="passport_bulk_tiers[${pBulkIdx}][price]" class="form-control form-control-sm" placeholder="4.00" value="${priceVal}">
                                    </div>
                                </div>
                                <div class="col-2 text-end">
                                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 remove-p-tier-btn" title="Remove slab">&times;</button>
                                </div>
                            </div>
                        `;
                        col.querySelector('.remove-p-tier-btn').addEventListener('click', () => col.remove());
                        pBulkContainer.appendChild(col);
                        pBulkIdx++;
                    }

                    const existingPassportBulk = @json($passportConfig['bulk_tiers'] ?? []);
                    if (Array.isArray(existingPassportBulk) && existingPassportBulk.length > 0) {
                        existingPassportBulk.forEach(t => addPassportBulkRow(t.min_qty ?? '', t.price ?? ''));
                    }
                    pBulkAddBtn?.addEventListener('click', () => addPassportBulkRow('', ''));

                    function syncPassportBillingFields() {
                        const mode = document.getElementById('passportBillingMode')?.value || 'per_sheet';
                        document.querySelectorAll('.passport-sheet-rate-field').forEach(el => el.classList.toggle('d-none', mode === 'per_photo'));
                        document.querySelectorAll('.passport-per-photo-rate-field').forEach(el => el.classList.toggle('d-none', mode !== 'per_photo'));
                        if (pBulkHint) {
                            pBulkHint.innerHTML = mode === 'per_photo'
                                ? 'Bulk slabs apply on total photo count: e.g. <strong>12+</strong> photos → <strong>₹4</strong>/photo, <strong>24+</strong> photos → <strong>₹3</strong>/photo.'
                                : 'Bulk slabs apply on total photo count: e.g. <strong>12+</strong> photos → <strong>₹25</strong>/sheet, <strong>24+</strong> photos → <strong>₹20</strong>/sheet.';
                        }
                    }
                    syncPassportBillingFields();
                    document.getElementById('passportBillingMode')?.addEventListener('change', syncPassportBillingFields);
                })();

                document.getElementById('passportPaperMode')?.addEventListener('change', function () {
                    const a4El = document.getElementById('passportA4CountsInput');
                    const p4x6El = document.getElementById('passport4x6CountsInput');
                    const rowEl = document.getElementById('passportPhotosPerRowInput');
                    if (this.value === 'a4') {
                        if (a4El && !a4El.value.trim()) a4El.value = '6,12,18,24,30,36,42';
                        if (p4x6El) p4x6El.value = '';
                        if (rowEl) rowEl.value = '6';
                    } else if (this.value === '4x6') {
                        if (a4El) a4El.value = '';
                        if (p4x6El && !p4x6El.value.trim()) p4x6El.value = '4,8';
                        if (rowEl) rowEl.value = '4';
                    } else if (this.value === 'both') {
                        if (a4El && !a4El.value.trim()) a4El.value = '6,12,18,24,30,36,42';
                        if (p4x6El && !p4x6El.value.trim()) p4x6El.value = '4,8';
                        if (rowEl) rowEl.value = '6';
                    }
                });
            </script>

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
