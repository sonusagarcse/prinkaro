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
                            <option value="A4">A4</option>
                            <option value="A3">A3</option>
                            <option value="Legal">Legal</option>
                            <option value="Letter">Letter</option>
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
                                <th>Rate / Side</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rules as $rule)
                                <tr>
                                    <td class="fw-semibold">{{ $rule->paper_size }}</td>
                                    <td class="text-uppercase">{{ $rule->print_mode }}</td>
                                    <td class="text-capitalize">{{ $rule->print_side }}</td>
                                    <td>₹{{ number_format((float) $rule->price_per_side, 2) }}</td>
                                    <td><span class="badge bg-success">Active</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
