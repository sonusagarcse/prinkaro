@extends('layouts.shop')

@section('title', 'Printer & Duplex Configuration – ' . $shop->name)

@section('content')
@php
    $s = $shop->settings;
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Printer &amp; Duplex Configuration</h4>
        <p class="text-muted small mb-0">Configure default printer, duplex flip direction, customer options, and Passport Photo sheet layout.</p>
    </div>
    <form method="POST" action="{{ route('shop.print-settings.test-duplex') }}">
        @csrf
        <button type="submit" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-printer me-1"></i> Send Test Duplex Print
        </button>
    </form>
</div>

<form method="POST" action="{{ route('shop.print-settings.update') }}" class="row g-4">
    @csrf
    @method('PUT')

    <div class="col-lg-6">
        <div class="md-card p-4 h-100">
            <h6 class="fw-bold mb-3"><i class="bi bi-printer-fill text-primary me-2"></i>Default Printer &amp; Duplex Defaults</h6>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Default Printer</label>
                <select name="default_printer_id" class="form-select form-select-sm">
                    <option value="">Auto-Select via Smart Routing</option>
                    @foreach($printers as $p)
                        <option value="{{ $p->id }}" @selected((int) ($s?->default_printer_id) === (int) $p->id)>
                            {{ $p->name }} ({{ strtoupper($p->status) }} • {{ $p->capabilities?->supports_duplex ? 'Auto Duplex' : 'Simplex' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Portrait Documents Default</label>
                    <select name="portrait_duplex_edge" class="form-select form-select-sm">
                        <option value="long_edge" @selected(($s?->portrait_duplex_edge ?? 'long_edge') === 'long_edge')>Long Edge (Book Style)</option>
                        <option value="short_edge" @selected(($s?->portrait_duplex_edge ?? 'long_edge') === 'short_edge')>Short Edge (Calendar)</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Landscape Documents Default</label>
                    <select name="landscape_duplex_edge" class="form-select form-select-sm">
                        <option value="short_edge" @selected(($s?->landscape_duplex_edge ?? 'short_edge') === 'short_edge')>Short Edge (Recommended)</option>
                        <option value="long_edge" @selected(($s?->landscape_duplex_edge ?? 'short_edge') === 'long_edge')>Long Edge</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Default Customer Color Mode</label>
                <select name="default_print_mode" class="form-select form-select-sm">
                    <option value="bw" @selected(($s?->default_print_mode ?? 'bw') === 'bw')>Black &amp; White</option>
                    <option value="color" @selected(($s?->default_print_mode ?? 'bw') === 'color')>Color</option>
                </select>
            </div>

            <div class="d-grid gap-2 small">
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="allow_single_side" value="1" @checked($s?->allow_single_side ?? true)>
                    <span class="form-check-label">Enable Single Side (Simplex)</span>
                </label>
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="allow_double_side" value="1" @checked($s?->allow_double_side ?? true)>
                    <span class="form-check-label">Enable Double Side (Duplex)</span>
                </label>
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="allow_customer_duplex_override" value="1" @checked($s?->allow_customer_duplex_override ?? true)>
                    <span class="form-check-label">Allow Customer Flip Direction Override in Advanced Settings</span>
                </label>
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="hide_unsupported_options" value="1" @checked($s?->hide_unsupported_options ?? true)>
                    <span class="form-check-label">Hide / Disable Unsupported Printer Options</span>
                </label>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="md-card p-4 h-100">
            <div id="passport-photo-section" class="d-flex justify-content-between align-items-center mb-1">
                <h6 class="fw-bold mb-0"><i class="bi bi-person-square text-success me-2"></i>Passport Photo Sheet Configuration</h6>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" name="passport_photo_enabled" value="1" @checked($s?->passport_photo_enabled ?? true)>
                    <label class="form-check-label small fw-semibold">Show to Customers</label>
                </div>
            </div>
            <p class="text-muted small mb-3">Turn ON to show a separate <strong>Passport Photo</strong> mode to customers. Only the counts &amp; sizes configured below will appear on your customer portal.</p>

            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">A4 Photo Counts (comma-separated)</label>
                    <input type="text" name="passport_a4_counts" class="form-control form-control-sm" value="{{ implode(',', $passportConfig['counts_by_size']['A4'] ?? [2,4,6,9]) }}">
                    <div class="form-text" style="font-size: 0.72rem;">Photo-count buttons shown to customers for A4 (e.g. 2,4,6,9).</div>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">A3 Photo Counts</label>
                    <input type="text" name="passport_a3_counts" class="form-control form-control-sm" value="{{ implode(',', $passportConfig['counts_by_size']['A3'] ?? [8]) }}">
                    <div class="form-text" style="font-size: 0.72rem;">Photo-count buttons shown for A3 (leave blank to hide A3).</div>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Photo Width (mm)</label>
                    <input type="number" step="0.5" name="photo_width_mm" class="form-control form-control-sm" value="{{ $passportConfig['photo_width_mm'] ?? 35 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Width of each passport photo (standard: 35 mm).</div>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Photo Height (mm)</label>
                    <input type="number" step="0.5" name="photo_height_mm" class="form-control form-control-sm" value="{{ $passportConfig['photo_height_mm'] ?? 45 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Height of each passport photo (standard: 45 mm).</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">Spacing (mm)</label>
                    <input type="number" step="0.5" name="spacing_mm" class="form-control form-control-sm" value="{{ $passportConfig['spacing_mm'] ?? 4 }}">
                    <div class="form-text" style="font-size: 0.72rem;">White gap between photos.</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">Margin (mm)</label>
                    <input type="number" step="0.5" name="margin_mm" class="form-control form-control-sm" value="{{ $passportConfig['margin_mm'] ?? 10 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Safe outer border on paper.</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">Cut Gap (mm)</label>
                    <input type="number" step="0.5" name="cutting_gap_mm" class="form-control form-control-sm" value="{{ $passportConfig['cutting_gap_mm'] ?? 2 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Extra scissor/cutter trim space.</div>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Photos Per Row (0 = Auto-Fit)</label>
                    <input type="number" min="0" max="20" name="photos_per_row" class="form-control form-control-sm" value="{{ $passportConfig['photos_per_row'] ?? 0 }}">
                    <div class="form-text" style="font-size: 0.72rem;">How many passport photos to place in 1 horizontal row (set 0 for automatic fit).</div>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Passport Pricing Mode</label>
                    <select name="passport_pricing_mode" class="form-select form-select-sm">
                        <option value="per_sheet" @selected(($passportConfig['pricing_mode'] ?? 'per_sheet') === 'per_sheet')>Charge Per Sheet (Fixed A4/A3 Sheet Price)</option>
                        <option value="per_photo" @selected(($passportConfig['pricing_mode'] ?? 'per_sheet') === 'per_photo')>Charge Per Photo (Price × Photo Count)</option>
                    </select>
                    <div class="form-text" style="font-size: 0.72rem;">Choose whether to charge a fixed price per sheet or per individual passport photo.</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">A4 Sheet Price (₹)</label>
                    <input type="number" step="0.01" name="price_per_sheet_a4" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['A4'] ?? 30 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Used when charging Per Sheet.</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">A3 Sheet Price (₹)</label>
                    <input type="number" step="0.01" name="price_per_sheet_a3" class="form-control form-control-sm" value="{{ $passportConfig['price_per_sheet']['A3'] ?? 60 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Used when charging Per Sheet.</div>
                </div>
                <div class="col-4">
                    <label class="form-label small fw-semibold">Per Photo Price (₹)</label>
                    <input type="number" step="0.01" name="price_per_photo" class="form-control form-control-sm" value="{{ $passportConfig['price_per_photo'] ?? 5 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Used when charging Per Photo.</div>
                </div>
                <div class="col-12 mt-2">
                    <label class="form-label small fw-semibold">Aadhar / PAN Card (Front + Back A4 Sheet) Price (₹)</label>
                    <input type="number" step="0.01" name="id_card_price" class="form-control form-control-sm" value="{{ $passportConfig['id_card_price'] ?? 20 }}">
                    <div class="form-text" style="font-size: 0.72rem;">Fixed price per A4 sheet for Aadhar/PAN Front + Back horizontal print.</div>
                </div>
            </div>

            <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i> Save Print &amp; Duplex Configuration
            </button>
        </div>
    </div>
</form>
@endsection
