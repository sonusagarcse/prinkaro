@extends('layouts.shop')

@section('title', 'Printer & Duplex Configuration – ' . $shop->name)

@section('content')
@php
    $s = $shop->settings;
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Printer &amp; Duplex Configuration</h4>
        <p class="text-muted small mb-0">Configure default printer, duplex flip direction, and customer print options.</p>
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

    <div class="col-lg-8">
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
            <button type="submit" class="btn btn-pk-primary btn-sm px-4 py-2 fw-semibold mt-2">
                <i class="bi bi-check2-circle me-1"></i> Save Print &amp; Duplex Configuration
            </button>
        </div>
    </div>
</form>
@endsection
