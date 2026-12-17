@extends('layouts.shop')

@section('title', 'Shop QR Code – ' . $shop->name)

@push('styles')
<style>
    .poster-picker-card {
        border: 2px solid #dbe6f7;
        border-radius: 18px;
        background: rgba(255, 255, 255, 0.9);
        transition: all 0.22s cubic-bezier(0.22, 1, 0.36, 1);
        cursor: pointer;
        overflow: hidden;
    }
    .poster-picker-card:hover {
        border-color: #1976FF;
        transform: translateY(-3px);
        box-shadow: 0 14px 28px rgba(11, 59, 140, 0.12);
    }
    .poster-picker-card.is-selected {
        border-color: #0B3B8C;
        background: linear-gradient(180deg, #ffffff 0%, #eff6ff 100%);
        box-shadow: 0 16px 32px rgba(25, 118, 255, 0.2);
    }
    .poster-thumb-stage {
        position: relative;
        width: 100%;
        aspect-ratio: 724 / 1024;
        border-radius: 12px;
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(11, 59, 140, 0.12);
        container-type: inline-size;
    }
    .poster-thumb-stage img.poster-thumb-bg {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .poster-thumb-name {
        position: absolute;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0 2%;
        text-align: center;
        overflow: hidden;
        font-weight: 800;
        line-height: 1.08;
        white-space: nowrap;
        text-overflow: ellipsis;
        font-size: 4.1cqi;
    }
    .poster-thumb-qr {
        position: absolute;
        aspect-ratio: 1 / 1;
        transform: translate(-50%, -50%);
        background: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.5%;
    }
    .poster-thumb-qr svg {
        width: 100%;
        height: 100%;
        display: block;
        shape-rendering: crispEdges;
    }
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Shop QR Code &amp; Posters</h4>
        <p class="text-muted small mb-0">{{ $shop->name }} &middot; Total Scans: <strong>{{ $shop->qr_scans_count }}</strong></p>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-5">
        <div class="md-card p-4 text-center h-100">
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
                <a id="topPrintPosterBtn" href="{{ route('shop.qr.poster', ['template' => $selectedTemplate['key']]) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-printer me-1"></i> Print Poster
                </a>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="md-card p-4 h-100">
            <h5 class="fw-bold mb-3">QR Portal Controls</h5>
            <p class="small text-muted">Status: <span class="badge {{ $shop->qr_enabled ? 'bg-success' : 'bg-danger' }}">{{ $shop->qr_enabled ? 'Enabled' : 'Disabled' }}</span></p>
            <div class="d-flex flex-wrap gap-2 mb-4">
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
            <div class="p-3 rounded-4 border bg-light-subtle">
                <div class="small fw-semibold text-primary mb-1"><i class="bi bi-printer-fill me-1"></i>Counter QR Posters Ready to Print</div>
                <p class="small text-muted mb-0">
                    Choose a poster template below — your shop name and unique QR code are automatically placed in the exact designated spot for each design.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="md-card p-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1">Choose A4 QR Poster Template</h5>
            <p class="text-muted small mb-0">Select any design below to preview &amp; print or download high-res A4 PNG.</p>
        </div>
        <a id="printSelectedPosterBtn" href="{{ route('shop.qr.poster', ['template' => $selectedTemplate['key']]) }}" target="_blank" class="btn btn-pk-primary btn-sm rounded-pill px-3 fw-semibold">
            <i class="bi bi-printer-fill me-1"></i> Print Selected Poster (<span id="selectedPosterLabel">{{ $selectedTemplate['name'] }}</span>)
        </a>
    </div>

    <div class="row g-4">
        @foreach($templates as $tpl)
            @php
                $isSel = $tpl['key'] === $selectedTemplate['key'];
                $posterUrl = route('shop.qr.poster', ['template' => $tpl['key']]);
                $sn = $tpl['shop_name'];
                $qrPos = $tpl['qr'];
            @endphp
            <div class="col-md-6 col-lg-4">
                <div class="poster-picker-card p-3 h-100 {{ $isSel ? 'is-selected' : '' }}"
                     data-template-key="{{ $tpl['key'] }}"
                     data-template-name="{{ $tpl['name'] }}"
                     data-template-badge="{{ $tpl['badge'] }}"
                     data-poster-url="{{ $posterUrl }}">
                    <div class="poster-thumb-stage mb-3" style="aspect-ratio: {{ $tpl['aspect'] }};">
                        <img src="{{ asset($tpl['image']) }}" alt="{{ $tpl['name'] }}" class="poster-thumb-bg">
                        <div class="poster-thumb-name"
                             style="left: {{ $sn['left'] }}%; top: {{ $sn['top'] }}%; width: {{ $sn['width'] }}%; height: {{ $sn['height'] }}%; color: {{ $sn['color'] }};">
                            {{ $shop->name }}
                        </div>
                        <div class="poster-thumb-qr"
                             style="left: {{ $qrPos['center_x'] }}%; top: {{ $qrPos['center_y'] }}%; width: {{ $qrPos['size'] }}%; border-radius: {{ $qrPos['radius'] }}px;">
                            {!! $posterQrSvg !!}
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-bold small">{{ $tpl['name'] }}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">{{ $tpl['description'] }}</div>
                        </div>
                        <span class="badge rounded-pill {{ $isSel ? 'bg-primary' : 'bg-light text-dark border' }} poster-select-badge">
                            {{ $isSel ? 'Selected' : $tpl['badge'] }}
                        </span>
                    </div>

                    <div class="d-flex gap-2 mt-2">
                        <button type="button" class="btn btn-sm {{ $isSel ? 'btn-primary' : 'btn-outline-primary' }} flex-grow-1 select-poster-btn">
                            <i class="bi bi-check2-circle me-1"></i> {{ $isSel ? 'Selected' : 'Select Poster' }}
                        </button>
                        <a href="{{ $posterUrl }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Open &amp; Print {{ $tpl['name'] }}">
                            <i class="bi bi-printer"></i>
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const cards = document.querySelectorAll('.poster-picker-card');
        const printSelectedBtn = document.getElementById('printSelectedPosterBtn');
        const topPrintBtn = document.getElementById('topPrintPosterBtn');
        const selectedLabel = document.getElementById('selectedPosterLabel');

        cards.forEach((card) => {
            card.addEventListener('click', (e) => {
                if (e.target.closest('a')) return;

                const url = card.dataset.posterUrl;
                const name = card.dataset.templateName;

                cards.forEach((other) => {
                    const active = other === card;
                    other.classList.toggle('is-selected', active);

                    const badge = other.querySelector('.poster-select-badge');
                    const btn = other.querySelector('.select-poster-btn');
                    if (badge) {
                        badge.className = 'badge rounded-pill poster-select-badge ' + (active ? 'bg-primary' : 'bg-light text-dark border');
                        badge.textContent = active ? 'Selected' : (other.dataset.templateBadge || '');
                    }
                    if (btn) {
                        btn.className = 'btn btn-sm flex-grow-1 select-poster-btn ' + (active ? 'btn-primary' : 'btn-outline-primary');
                        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> ' + (active ? 'Selected' : 'Select Poster');
                    }
                });

                if (printSelectedBtn && url) printSelectedBtn.href = url;
                if (topPrintBtn && url) topPrintBtn.href = url;
                if (selectedLabel && name) selectedLabel.textContent = name;
            });
        });
    })();
</script>
@endpush
