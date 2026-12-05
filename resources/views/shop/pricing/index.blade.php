@extends('layouts.shop')

@section('title', 'Pricing Management – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Pricing, Services &amp; Coupons</h3>
            <p class="text-muted small mb-0">{{ $shop->name }}</p>
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4 mb-4">
                <h5 class="fw-bold mb-3">Set Print Rate</h5>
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
                        <label class="form-label small fw-semibold">Print Mode</label>
                        <select name="print_mode" class="form-select form-select-sm">
                            <option value="bw">Black &amp; White</option>
                            <option value="grayscale">Grayscale</option>
                            <option value="color">Color</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Print Side</label>
                        <select name="print_side" class="form-select form-select-sm">
                            <option value="single">Single Side</option>
                            <option value="double">Double Side</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Price per Printed Side (₹)</label>
                        <input type="number" step="0.01" name="price_per_side" class="form-control form-control-sm" value="2.00" required>
                    </div>
                    <button type="submit" class="btn btn-pk-primary btn-sm w-100">Save Rate</button>
                </form>
            </div>

            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Add Coupon</h5>
                <form method="POST" action="{{ route('shop.pricing.coupon') }}">
                    @csrf
                    <div class="mb-2">
                        <input type="text" name="code" class="form-control form-control-sm" placeholder="Code e.g. SAVE10" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <select name="discount_type" class="form-select form-select-sm">
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed (₹)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input type="number" step="0.01" name="discount_value" class="form-control form-control-sm" placeholder="Value" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm w-100">Save Coupon</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Active Pricing Rules</h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 small">
                        <thead>
                            <tr>
                                <th>Paper</th>
                                <th>Mode</th>
                                <th>Sides</th>
                                <th>Rate / Side (₹)</th>
                                <th>Status</th>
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
                                        <select name="paper_size" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 110px;">
                                            @foreach(\App\Models\PricingRule::PAPER_SIZES as $sizeKey => $sizeLabel)
                                                <option value="{{ $sizeKey }}" @selected($rule->paper_size === $sizeKey)>{{ $sizeLabel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="print_mode" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 105px;">
                                            <option value="bw" @selected($rule->print_mode === 'bw')>B&amp;W</option>
                                            <option value="grayscale" @selected($rule->print_mode === 'grayscale')>Grayscale</option>
                                            <option value="color" @selected($rule->print_mode === 'color')>Color</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="print_side" form="ruleEditForm{{ $rule->id }}" class="form-select form-select-sm" style="min-width: 95px;">
                                            <option value="single" @selected($rule->print_side === 'single')>Single</option>
                                            <option value="double" @selected($rule->print_side === 'double')>Double</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="1000" name="price_per_side" form="ruleEditForm{{ $rule->id }}" class="form-control form-control-sm" style="width: 85px;" value="{{ number_format((float) $rule->price_per_side, 2, '.', '') }}" required>
                                    </td>
                                    <td>
                                        <input type="hidden" name="is_active" value="0" form="ruleEditForm{{ $rule->id }}">
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="is_active" value="1" form="ruleEditForm{{ $rule->id }}" @checked($rule->is_active)>
                                            <span class="badge {{ $rule->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $rule->is_active ? 'Active' : 'Off' }}</span>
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
</div>
@endsection
