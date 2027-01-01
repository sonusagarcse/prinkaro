@extends('layouts.shop')

@section('title', 'Review Cash Order ' . ($order->print_code ?: $order->order_number))

@section('content')
@php
    $item = $order->items->first();
    $cfg = $item?->settings;
    $job = $order->printJobs->first();
    $isPending = $order->approval_status === \App\Models\Order::APPROVAL_PENDING && $order->payment_mode === \App\Models\Order::MODE_CASH;
    $distinctModes = $order->items->map(fn ($it) => strtoupper((string) ($it->settings?->print_mode ?? 'bw')))->unique()->values();
    $summaryModeLabel = $distinctModes->count() > 1 ? 'MIXED (' . $distinctModes->implode(' + ') . ')' : ($distinctModes->first() ?? strtoupper((string) ($cfg?->print_mode ?? 'bw')));
    $summaryRangeLabel = $order->items->count() > 1
        ? $order->items->map(fn ($it) => strtoupper((string) ($it->settings?->print_mode ?? 'bw')) . ': ' . ($it->settings?->page_range ?: 'all'))->implode(' | ')
        : ($cfg?->page_range ?: 'all');
    $totalSelectedPages = $order->items->sum('pages_count') ?: ($item?->pages_count ?? ($document?->page_count ?? 0));
    $copiesCount = max(1, (int) ($item?->copies ?? 1));
    $totalPrintedPages = $order->items->sum('printed_sides_count') ?: ($totalSelectedPages * $copiesCount);
    $totalSheetsCount = $order->items->sum('sheets_count') ?: ($item?->sheets_count ?? 1);
@endphp

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0">Cash Order Review</h4>
            <span class="badge bg-dark fs-6">{{ $order->print_code ?? $order->order_number }}</span>
        </div>
        <div class="small text-muted mt-1">Order <strong>{{ $order->order_number }}</strong> &middot; Submitted {{ $order->created_at?->format('d M Y, h:i A') }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('shop.cash-orders.pending') }}" class="btn btn-outline-primary btn-sm">Pending Cash Orders</a>
    </div>
</div>

<div class="row g-4">
    <!-- Left: Secure Document Preview -->
    <div class="col-lg-7">
        <div class="md-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-richtext me-1 text-primary"></i>Secure Document Preview</h6>
                    <div class="small text-muted">{{ $document?->original_name ?? 'Missing document' }} ({{ $totalPrintedPages }} page(s){{ $copiesCount > 1 && $order->items->count() === 1 ? ' • ' . $totalSelectedPages . 'p × ' . $copiesCount . ' copies' : '' }})</div>
                </div>
                @if($documentAvailable)
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('shop.cash-orders.document.download', [$order, $document]) }}" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-download me-1"></i> Download
                        </a>
                        <a href="{{ route('shop.cash-orders.document', [$order, $document]) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                            <i class="bi bi-arrows-fullscreen me-1"></i> Full View
                        </a>
                    </div>
                @endif
            </div>

            @if(!$documentAvailable)
                <div class="alert alert-danger mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>Document Unavailable:</strong> The uploaded document file is missing or inaccessible in private storage. Approval is blocked.
                </div>
            @elseif($order->items->count() > 1)
                <div class="alert alert-info py-2 small mb-3">
                    <i class="bi bi-files me-1"></i>
                    <strong>{{ $order->items->count() }} Print Items</strong> in this order — all will be queued for printing upon approval.
                </div>
                <div class="d-grid gap-3" style="max-height: 580px; overflow-y: auto;">
                    @foreach($order->items as $idx => $orderItem)
                        @php
                            $docRow = $orderItem->document;
                            $itemSet = $orderItem->settings;
                            $itemMode = strtoupper((string) ($itemSet?->print_mode ?? 'bw'));
                            $itemRange = $itemSet?->page_range ?: 'all';
                        @endphp
                        @if($docRow)
                            <div class="border rounded p-2 bg-light">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
                                    <span class="small fw-semibold text-truncate">#{{ $idx + 1 }} &bull; {{ $docRow->original_name }} ({{ $orderItem->pages_count }}p)</span>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="badge {{ $itemMode === 'COLOR' ? 'bg-primary' : 'bg-dark' }}">{{ $itemMode }}</span>
                                        <span class="badge bg-secondary-subtle text-dark border">Pages: {{ $itemRange }}</span>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">₹{{ number_format((float) $orderItem->total_price, 2) }}</span>
                                        <a href="{{ route('shop.cash-orders.document.download', [$order, $docRow]) }}" class="btn btn-outline-primary btn-sm py-0 px-2" title="Download file to print manually">
                                            <i class="bi bi-download me-1"></i>Download
                                        </a>
                                        <a href="{{ route('shop.cash-orders.document', [$order, $docRow]) }}" target="_blank" class="btn btn-outline-dark btn-sm py-0 px-2">Full View</a>
                                    </div>
                                </div>
                                @if(str_contains((string) $docRow->mime_type, 'pdf'))
                                    <div id="multiPdfCanvasList-{{ $orderItem->id }}"
                                         class="bg-white rounded p-2 border text-center cash-multi-pdf-box"
                                         style="max-height: 360px; overflow-y: auto;"
                                         data-pdf-url="{{ route('shop.cash-orders.document', [$order, $docRow]) }}"
                                         data-page-range="{{ $itemRange }}"
                                         data-orientation="{{ strtolower((string) ($itemSet?->orientation ?? 'auto')) }}"
                                         data-print-mode="{{ strtolower((string) ($itemSet?->print_mode ?? 'bw')) }}"
                                         data-fallback-id="multiPdfFallback-{{ $orderItem->id }}">
                                        <div class="text-muted small py-3">Rendering pages ({{ $itemRange }}) in {{ $itemMode }}...</div>
                                    </div>
                                    <iframe id="multiPdfFallback-{{ $orderItem->id }}" src="{{ route('shop.cash-orders.document', [$order, $docRow]) }}" class="w-100 rounded border d-none" style="height: 300px;" title="Document {{ $idx + 1 }}"></iframe>
                                @else
                                    @php
                                        $isItemBw = in_array(strtolower((string) ($itemSet?->print_mode ?? 'color')), ['bw', 'grayscale'], true);
                                    @endphp
                                    <div class="text-center">
                                        <img src="{{ route('shop.cash-orders.document', [$order, $docRow]) }}" alt="Upload {{ $idx + 1 }}" class="img-fluid rounded shadow-sm" style="max-height: 300px; object-fit: contain; {{ $isItemBw ? 'filter: grayscale(100%);' : '' }}">
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
                <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
                <script>
                    (async function () {
                        const boxes = document.querySelectorAll('.cash-multi-pdf-box');
                        if (!boxes.length) return;

                        function parseRange(rangeStr, total) {
                            const s = String(rangeStr || 'all').trim().toLowerCase();
                            if (!s || s === 'all') return Array.from({ length: total }, (_, i) => i + 1);
                            const pages = [];
                            s.split(',').forEach(part => {
                                part = part.trim();
                                if (part.includes('-')) {
                                    const [a, b] = part.split('-').map(n => parseInt(n.trim(), 10));
                                    if (!isNaN(a) && !isNaN(b)) {
                                        for (let p = Math.max(1, a); p <= Math.min(total, b); p++) pages.push(p);
                                    }
                                } else {
                                    const p = parseInt(part, 10);
                                    if (!isNaN(p) && p >= 1 && p <= total) pages.push(p);
                                }
                            });
                            return pages.length ? [...new Set(pages)] : Array.from({ length: total }, (_, i) => i + 1);
                        }

                        try {
                            if (typeof pdfjsLib === 'undefined') throw new Error('PDF.js unavailable');
                            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                            const pdfCache = new Map();

                            for (const box of boxes) {
                                const pdfUrl = box.dataset.pdfUrl;
                                const pageRange = box.dataset.pageRange || 'all';
                                const orientation = box.dataset.orientation || 'auto';
                                const printMode = box.dataset.printMode || 'bw';
                                const fallback = document.getElementById(box.dataset.fallbackId);

                                try {
                                    if (!pdfCache.has(pdfUrl)) {
                                        pdfCache.set(pdfUrl, await pdfjsLib.getDocument(pdfUrl).promise);
                                    }
                                    const pdf = pdfCache.get(pdfUrl);
                                    const selected = parseRange(pageRange, pdf.numPages);
                                    box.innerHTML = '';

                                    for (const pageNum of selected) {
                                        const page = await pdf.getPage(pageNum);
                                        const baseVp = page.getViewport({ scale: 1 });
                                        let extraRot = 0;
                                        if (orientation === 'landscape' && baseVp.width < baseVp.height) extraRot = 90;
                                        if (orientation === 'portrait' && baseVp.width > baseVp.height) extraRot = 90;

                                        const vp = page.getViewport({ scale: 1.15, rotation: (page.rotate + extraRot) % 360 });
                                        const wrap = document.createElement('div');
                                        wrap.className = 'mb-2';
                                        const lbl = document.createElement('div');
                                        lbl.className = 'small text-muted mb-1 fw-semibold';
                                        lbl.textContent = `Page ${pageNum} • ${printMode.toUpperCase()}`;
                                        const canvas = document.createElement('canvas');
                                        canvas.width = vp.width;
                                        canvas.height = vp.height;
                                        canvas.className = 'img-fluid bg-white rounded shadow-sm border';
                                        if (printMode === 'bw' || printMode === 'grayscale') {
                                            canvas.style.filter = 'grayscale(100%)';
                                        }
                                        wrap.appendChild(lbl);
                                        wrap.appendChild(canvas);
                                        box.appendChild(wrap);
                                        await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                                    }
                                } catch (innerErr) {
                                    box.classList.add('d-none');
                                    fallback?.classList.remove('d-none');
                                }
                            }
                        } catch (e) {
                            boxes.forEach(box => {
                                box.classList.add('d-none');
                                document.getElementById(box.dataset.fallbackId)?.classList.remove('d-none');
                            });
                        }
                    })();
                </script>
            @elseif(str_contains((string) $document->mime_type, 'pdf'))
                <div class="d-flex flex-wrap gap-2 mb-2 small">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Pages: {{ $cfg?->page_range ?: 'all' }}</span>
                    <span class="badge bg-secondary-subtle text-dark border">Orientation: {{ ucfirst($cfg?->orientation ?? 'auto') }}</span>
                    <span class="badge bg-dark-subtle text-dark border">Mode: {{ strtoupper($cfg?->print_mode ?? 'bw') }}</span>
                </div>
                <div id="cashPdfCanvasList" class="bg-light rounded p-3 border text-center" style="max-height: 540px; overflow-y: auto;">
                    <div class="text-muted small py-4" id="cashPdfLoading">Rendering customer-selected preview...</div>
                </div>
                <iframe id="cashPdfFallback" src="{{ route('shop.cash-orders.document', [$order, $document]) }}" class="w-100 rounded border d-none" style="height: 540px;" title="Document PDF Preview"></iframe>
                <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
                <script>
                    (async function () {
                        const container = document.getElementById('cashPdfCanvasList');
                        const fallback = document.getElementById('cashPdfFallback');
                        const pageRange = @json($cfg?->page_range ?: 'all');
                        const orientation = @json(strtolower((string) ($cfg?->orientation ?? 'auto')));
                        const printMode = @json(strtolower((string) ($cfg?->print_mode ?? 'bw')));
                        const pdfUrl = @json(route('shop.cash-orders.document', [$order, $document]));

                        function parseRange(rangeStr, total) {
                            const s = String(rangeStr || 'all').trim().toLowerCase();
                            if (!s || s === 'all') return Array.from({ length: total }, (_, i) => i + 1);
                            const pages = [];
                            s.split(',').forEach(part => {
                                part = part.trim();
                                if (part.includes('-')) {
                                    const [a, b] = part.split('-').map(n => parseInt(n.trim(), 10));
                                    if (!isNaN(a) && !isNaN(b)) {
                                        for (let p = Math.max(1, a); p <= Math.min(total, b); p++) pages.push(p);
                                    }
                                } else {
                                    const p = parseInt(part, 10);
                                    if (!isNaN(p) && p >= 1 && p <= total) pages.push(p);
                                }
                            });
                            return pages.length ? [...new Set(pages)] : Array.from({ length: total }, (_, i) => i + 1);
                        }

                        try {
                            if (typeof pdfjsLib === 'undefined') throw new Error('PDF.js unavailable');
                            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                            const pdf = await pdfjsLib.getDocument(pdfUrl).promise;
                            const selected = parseRange(pageRange, pdf.numPages);
                            container.innerHTML = '';

                            for (const pageNum of selected) {
                                const page = await pdf.getPage(pageNum);
                                const baseVp = page.getViewport({ scale: 1 });
                                let extraRot = 0;
                                if (orientation === 'landscape' && baseVp.width < baseVp.height) extraRot = 90;
                                if (orientation === 'portrait' && baseVp.width > baseVp.height) extraRot = 90;

                                const vp = page.getViewport({ scale: 1.25, rotation: (page.rotate + extraRot) % 360 });
                                const wrap = document.createElement('div');
                                wrap.className = 'mb-3';
                                const lbl = document.createElement('div');
                                lbl.className = 'small text-muted mb-1 fw-semibold';
                                lbl.textContent = `Page ${pageNum} (${orientation === 'auto' ? (vp.width > vp.height ? 'Landscape' : 'Portrait') : orientation})`;
                                const canvas = document.createElement('canvas');
                                canvas.width = vp.width;
                                canvas.height = vp.height;
                                canvas.className = 'img-fluid bg-white rounded shadow-sm border';
                                if (printMode === 'bw' || printMode === 'grayscale') {
                                    canvas.style.filter = 'grayscale(100%)';
                                }
                                wrap.appendChild(lbl);
                                wrap.appendChild(canvas);
                                container.appendChild(wrap);
                                await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                            }
                        } catch (e) {
                            container.classList.add('d-none');
                            fallback.classList.remove('d-none');
                        }
                    })();
                </script>
            @else
                <div class="d-flex flex-wrap gap-2 mb-2 small">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Paper: {{ strtoupper($cfg?->paper_size ?? 'A4') }}</span>
                    @if(($cfg?->print_category ?? '') === 'passport_photo' && !empty($cfg?->photo_count_per_sheet))
                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Passport Sheet: {{ (int) $cfg->photo_count_per_sheet }} Photos</span>
                    @endif
                    <span class="badge bg-secondary-subtle text-dark border">Orientation: {{ ucfirst($cfg?->orientation ?? 'auto') }}</span>
                    <span class="badge bg-dark-subtle text-dark border">Mode: {{ strtoupper($cfg?->print_mode ?? 'color') }}</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Pages to Print: {{ $totalPrintedPages }} ({{ $copiesCount }} {{ $copiesCount === 1 ? 'copy' : 'copies' }})</span>
                </div>
                <div class="text-center bg-light rounded p-3 border" style="max-height: 540px; overflow: auto;">
                    @php
                        $isBwImg = in_array(strtolower((string) ($cfg?->print_mode ?? 'color')), ['bw', 'grayscale'], true);
                    @endphp
                    <img id="cashDocImg" src="{{ route('shop.cash-orders.document', [$order, $document]) }}?v={{ $document->updated_at?->timestamp ?? time() }}" alt="Customer Upload" class="img-fluid rounded shadow-sm bg-white border" style="max-height: 460px; object-fit: contain; transition: transform 0.2s; {{ $isBwImg ? 'filter: grayscale(100%);' : '' }}">
                    <div class="mt-2 d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="zoomCashImg(0.2)">Zoom +</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="zoomCashImg(-0.2)">Zoom -</button>
                    </div>
                </div>
                <script>
                    let imgScale = 1;
                    function zoomCashImg(delta) {
                        imgScale = Math.max(0.5, Math.min(2.5, imgScale + delta));
                        document.getElementById('cashDocImg').style.transform = `scale(${imgScale})`;
                    }
                </script>
            @endif
        </div>
    </div>

    <!-- Right: Order Info + Actions -->
    <div class="col-lg-5">
        <div class="md-card p-4 mb-4">
            <h6 class="fw-bold mb-3">Order &amp; Print Details</h6>
            <div class="d-grid gap-2 small mb-3">
                <div class="d-flex justify-content-between"><span class="text-muted">Print Code</span><strong class="text-dark">{{ $order->print_code }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Customer</span><strong>{{ $order->customer?->name ?? 'Walk-in / Guest' }} {{ $order->customer?->mobile ? '(' . $order->customer->mobile . ')' : '' }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Pages &times; Copies</span><strong>{{ $totalSelectedPages }} page(s) &times; {{ $copiesCount }} cop(y/ies) = {{ $totalPrintedPages }} page(s)</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Estimated Physical Sheets</span><strong>{{ $totalSheetsCount }} sheet(s)</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Page Range</span><code class="text-end">{{ $summaryRangeLabel }}</code></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Orientation</span><strong>{{ ucfirst($cfg?->orientation ?? 'auto') }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Paper / Mode</span><strong>{{ strtoupper($cfg?->paper_size ?? 'A4') }} &bull; {{ $summaryModeLabel }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Print Sides</span><strong>{{ $cfg?->formattedPrintSideLabel() ?? 'Single Side (Simplex)' }}</strong></div>
                @php
                    $hasAutoDuplex = $shop->printers()->where('is_enabled', true)->whereHas('capabilities', fn ($q) => $q->where('supports_duplex', true))->exists();
                @endphp
                <div class="d-flex justify-content-between"><span class="text-muted">Printer Duplex Capability</span>
                    <span class="badge {{ $hasAutoDuplex ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">
                        {{ $hasAutoDuplex ? 'Automatic Duplex Supported' : 'Manual Duplex / Simplex Only' }}
                    </span>
                </div>
                <div class="d-flex justify-content-between"><span class="text-muted">Payment Mode</span><strong class="text-uppercase">{{ $order->payment_mode }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Payment Status</span><span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }} text-uppercase">{{ $order->payment_status }}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Approval Status</span><span class="badge {{ $order->approval_status === 'approved' ? 'bg-success' : ($order->approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }} text-uppercase">{{ $order->approval_status }}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Print Status</span><strong>{{ $job ? $job->status : 'Not Queued' }}</strong></div>
            </div>
            <hr>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold">Cash Amount to Collect</span>
                <span class="fs-3 fw-bold text-success">₹{{ number_format((float) $order->total_amount, 2) }}</span>
            </div>

            @if($isPending && ($cfg?->print_side ?? 'single') === 'double' && !$hasAutoDuplex)
                <div class="alert alert-warning small py-2 mb-3">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>Manual Duplex Required:</strong> No automatic duplex printer is active. Operator must reinsert sheets after Pass 1 (odd pages) before Pass 2 (even pages).
                </div>
            @endif

            @if(!empty($routePreviews))
                <div class="border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-dark">
                            <i class="bi bi-printer-fill text-primary me-1"></i>{{ $isPending ? 'Predicted Target Printer & Queue' : 'Assigned Printer' }}
                        </span>
                        <span class="badge bg-white text-muted border" style="font-size: 0.68rem;">Live routing check</span>
                    </div>
                    <div class="d-grid gap-2">
                        @foreach($order->items as $idx => $orderItem)
                            @php
                                $rp = $routePreviews[$orderItem->id] ?? null;
                                $rpPrinter = $rp['printer'] ?? null;
                                $rpStatus = $rp['status'] ?? 'unavailable';
                                $rpReady = in_array($rpStatus, ['ready', 'assigned', 'completed'], true);
                                $rpBadgeClass = $rpStatus === 'completed'
                                    ? 'bg-success'
                                    : ($rpReady ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle');
                                $rpBadgeText = match ($rpStatus) {
                                    'completed' => 'PRINTED',
                                    'assigned' => 'ASSIGNED',
                                    'ready' => 'ONLINE',
                                    'offline' => 'OFFLINE',
                                    default => 'NO COMPATIBLE',
                                };
                                $rpMode = strtoupper((string) ($orderItem->settings?->print_mode ?? 'bw'));
                            @endphp
                            <div class="bg-white border rounded-2 p-2 small">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div style="min-width: 0;">
                                        @if($order->items->count() > 1)
                                            <div class="text-muted" style="font-size: 0.7rem;">Item #{{ $idx + 1 }} &bull; {{ $rpMode }} ({{ $orderItem->settings?->page_range ?: 'all' }})</div>
                                        @endif
                                        <div class="fw-bold text-dark text-truncate">
                                            {{ $rpPrinter?->name ?? 'No Compatible Printer' }}
                                        </div>
                                        @if($rpPrinter?->printAgent)
                                            <div class="text-muted" style="font-size: 0.7rem;">
                                                <i class="bi bi-pc-display me-1"></i>{{ $rpPrinter->printAgent->name }}
                                            </div>
                                        @endif
                                    </div>
                                    <span class="badge {{ $rpBadgeClass }} flex-shrink-0" style="font-size: 0.65rem;">{{ $rpBadgeText }}</span>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.74rem;">
                                    {{ $rp['reason'] ?? '' }}
                                </div>
                                @if(!$rp['assigned'] && $rpReady)
                                    <div class="d-flex flex-wrap gap-2 mt-1" style="font-size: 0.7rem;">
                                        <span class="badge bg-light text-dark border">
                                            Queue: {{ (int) ($rp['queue_jobs'] ?? 0) }} job(s)
                                        </span>
                                        <span class="badge bg-light text-dark border">
                                            Est. Wait: {{ (int) ($rp['est_wait_seconds'] ?? 0) }}s
                                        </span>
                                    </div>
                                @endif
                                @if($isPending && !empty($rp['is_passport_photo']))
                                    <div class="mt-2 px-2 py-1 rounded bg-warning-subtle text-warning-emphasis border border-warning-subtle fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-exclamation-circle-fill me-1"></i>Load glossy photo paper before clicking Approve!
                                    </div>
                                @endif
                                @if(!$rpReady && $isPending)
                                    <div class="mt-2 px-2 py-1 rounded bg-danger-subtle text-danger border border-danger-subtle fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-wifi-off me-1"></i>Job will wait in queue until a compatible printer is online (or use Download to print manually).
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($isPending)
                @if(!empty($agentOffline))
                    <div class="alert alert-danger small py-2 mb-3">
                        <i class="bi bi-pc-display-horizontal me-1"></i>
                        <strong>Print Agent Offline:</strong> Start <strong>EazyPrynt Agent</strong> on your counter PC before approving this order.
                    </div>
                @endif
                @if($documentAvailable)
                    <form method="POST" action="{{ route('shop.cash-orders.approve', $order) }}" class="mb-2">
                        @csrf
                        <button type="submit"
                                class="btn btn-success w-100 fw-bold py-2"
                                @disabled(!empty($agentOffline))
                                onclick="this.disabled=true;this.innerHTML='<span class=\'spinner-border spinner-border-sm me-1\'></span> Approving...';this.form.submit();">
                            <i class="bi bi-cash-coin me-1"></i> Cash Received &amp; Approve Print
                        </button>
                    </form>
                @endif
                <button type="button" class="btn btn-outline-danger w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#rejectCashModal">
                    <i class="bi bi-x-circle me-1"></i> Reject Order
                </button>
            @elseif($order->approval_status === \App\Models\Order::APPROVAL_APPROVED)
                <div class="alert alert-success small mb-0">
                    <i class="bi bi-check-circle-fill me-1"></i>
                    Cash collected by <strong>{{ $order->cashReceiver?->name ?? 'Staff' }}</strong> at {{ $order->cash_received_at?->format('d M Y, h:i A') }}. Print authorized ({{ $job?->job_uid }}).
                </div>
            @elseif($order->approval_status === \App\Models\Order::APPROVAL_REJECTED)
                <div class="alert alert-danger small mb-0">
                    <i class="bi bi-x-octagon-fill me-1"></i>
                    Rejected by <strong>{{ $order->rejector?->name ?? 'Staff' }}</strong>: {{ $order->rejection_reason }}
                </div>
            @endif
        </div>

        <div class="md-card p-4">
            <h6 class="fw-bold mb-3">Approval &amp; Audit History</h6>
            <ul class="list-unstyled small d-grid gap-2 mb-0">
                @forelse($order->approvalLogs as $log)
                    <li class="border-bottom pb-2">
                        <div class="fw-semibold">{{ $log->action }}</div>
                        <div class="text-muted">{{ $log->created_at?->format('d M, h:i A') }} {{ $log->user ? '• ' . $log->user->name : '' }}</div>
                        @if($log->reason)
                            <div class="text-danger">Reason: {{ $log->reason }}</div>
                        @endif
                    </li>
                @empty
                    <li class="text-muted">No approval logs recorded yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

@if($isPending)
<div class="modal fade" id="rejectCashModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('shop.cash-orders.reject', $order) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger">Reject Cash Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold small">Rejection Reason (Optional)</label>
                <textarea name="rejection_reason" class="form-control" rows="3" placeholder="Optional: e.g. Corrupted file, customer cancelled, cash not paid..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger fw-bold">Reject Order</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
