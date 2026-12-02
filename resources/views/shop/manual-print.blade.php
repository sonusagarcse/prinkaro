@extends('layouts.shop')

@section('title', 'Manual Print – ' . $shop->name)

@section('content')
<div class="container py-4" style="max-width: 680px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Manual Print Order</h3>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger small">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('shop.manual-print.store') }}" enctype="multipart/form-data" class="card card-pk p-4">
        @csrf
        <div class="mb-3">
            <label class="form-label fw-semibold">Document (PDF, JPG, PNG)</label>
            <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Printer</label>
                <select name="printer_id" class="form-select">
                    <option value="">Default Shop Printer</option>
                    @foreach($printers as $printer)
                        <option value="{{ $printer->id }}">{{ $printer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Paper Size</label>
                <select name="paper_size" class="form-select">
                    <option value="A4">A4</option>
                    <option value="A3">A3</option>
                    <option value="Legal">Legal</option>
                    <option value="Letter">Letter</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Mode</label>
                <select name="print_mode" class="form-select">
                    <option value="bw">Black &amp; White</option>
                    <option value="grayscale">Grayscale</option>
                    <option value="color">Color</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Sides</label>
                <select name="print_side" class="form-select">
                    <option value="single">Single Side</option>
                    <option value="double">Double Side</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Copies</label>
                <input type="number" name="copies" class="form-control" value="1" min="1" max="200" required>
            </div>
        </div>
        <button type="submit" class="btn btn-pk-primary w-100 fw-semibold">Queue Manual Print Job</button>
    </form>
</div>
@endsection
