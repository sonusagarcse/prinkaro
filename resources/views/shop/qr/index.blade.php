@extends('layouts.shop')

@section('title', 'Shop QR Code – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Shop QR Code</h4>
        <p class="text-muted small mb-0">{{ $shop->name }} &middot; Total Scans: <strong>{{ $shop->qr_scans_count }}</strong></p>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-5">
        <div class="md-card p-4 text-center">
            <div class="mb-3 d-flex justify-content-center">
                <div class="p-3 bg-white border rounded-4 shadow-sm" style="max-width: 240px; width: 100%;">{!! $qrSvg !!}</div>
            </div>
            <p class="small text-muted mb-3"><code>{{ $shop->portalUrl() }}</code></p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="{{ route('shop.qr.download', ['format' => 'png']) }}" class="btn btn-pk-primary btn-sm">
                    <i class="bi bi-download me-1"></i> Download PNG
                </a>
                <a href="{{ route('shop.qr.download', ['format' => 'svg']) }}" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-filetype-svg me-1"></i> SVG
                </a>
                <a href="{{ route('shop.qr.poster') }}" target="_blank" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-printer me-1"></i> Print Poster
                </a>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="md-card p-4">
            <h5 class="fw-bold mb-3">QR Portal Controls</h5>
            <p class="small text-muted">Status: <span class="badge {{ $shop->qr_enabled ? 'bg-success' : 'bg-danger' }}">{{ $shop->qr_enabled ? 'Enabled' : 'Disabled' }}</span></p>
            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('shop.qr.toggle') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning btn-sm">
                        {{ $shop->qr_enabled ? 'Disable QR Portal' : 'Enable QR Portal' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('shop.qr.regenerate') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Regenerate QR Token</button>
                </form>
                <a href="{{ $shop->portalUrl() }}" target="_blank" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Open Customer Portal
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
