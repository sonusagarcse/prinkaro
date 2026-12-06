@extends('layouts.shop')

@section('title', 'Review Cash Order ' . ($order->print_code ?: $order->order_number))

@section('content')
@php
    $item = $order->items->first();
    $cfg = $item?->settings;
    $job = $order->printJobs->first();
    $isPending = $order->approval_status === \App\Models\Order::APPROVAL_PENDING && $order->payment_mode === \App\Models\Order::MODE_CASH;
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
                    <div class="small text-muted">{{ $document?->original_name ?? 'Missing document' }} ({{ $document?->page_count ?? 0 }} page(s))</div>
                </div>
                @if($documentAvailable)
                    <a href="{{ route('shop.cash-orders.document', [$order, $document]) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                        <i class="bi bi-arrows-fullscreen me-1"></i> Full View
                    </a>
                @endif
            </div>

            @if(!$documentAvailable)
                <div class="alert alert-danger mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>Document Unavailable:</strong> The uploaded document file is missing or inaccessible in private storage. Approval is blocked.
                </div>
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
                    <span class="badge bg-secondary-subtle text-dark border">Orientation: {{ ucfirst($cfg?->orientation ?? 'auto') }}</span>
                    <span class="badge bg-dark-subtle text-dark border">Mode: {{ strtoupper($cfg?->print_mode ?? 'color') }}</span>
                </div>
                <div class="text-center bg-light rounded p-3 border" style="max-height: 540px; overflow: auto;">
                    @php
                        $isBwImg = in_array(strtolower((string) ($cfg?->print_mode ?? 'color')), ['bw', 'grayscale'], true);
                    @endphp
                    <img id="cashDocImg" src="{{ route('shop.cash-orders.document', [$order, $document]) }}" alt="Customer Upload" class="img-fluid rounded shadow-sm" style="max-height: 460px; object-fit: contain; transition: transform 0.2s; {{ $isBwImg ? 'filter: grayscale(100%);' : '' }}">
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
                <div class="d-flex justify-content-between"><span class="text-muted">Pages &times; Copies</span><strong>{{ $item?->pages_count ?? 1 }} page(s) &times; {{ $item?->copies ?? 1 }} cop(y/ies)</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Estimated Physical Sheets</span><strong>{{ $item?->sheets_count ?? 1 }} sheet(s)</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Page Range</span><code>{{ $cfg?->page_range ?: 'all' }}</code></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Orientation</span><strong>{{ ucfirst($cfg?->orientation ?? 'auto') }}</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Paper / Mode</span><strong>{{ strtoupper($cfg?->paper_size ?? 'A4') }} &bull; {{ strtoupper($cfg?->print_mode ?? 'bw') }}</strong></div>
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

            @if($isPending)
                @if($documentAvailable)
                    <button type="button" class="btn btn-success w-100 fw-bold py-2 mb-2" data-bs-toggle="modal" data-bs-target="#approveCashModal">
                        <i class="bi bi-cash-coin me-1"></i> Cash Received &amp; Approve Print
                    </button>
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

@if($isPending && $documentAvailable)
<div class="modal fade" id="approveCashModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('shop.cash-orders.approve', $order) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Confirm Cash Collection</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Confirm you have physically collected <strong>₹{{ number_format((float) $order->total_amount, 2) }}</strong> in cash for Print Code <strong>{{ $order->print_code }}</strong>.</p>
                <div class="alert alert-info small mb-0">
                    Clicking confirm immediately marks this order as <strong>Paid</strong>, records Today's Cash Revenue, and sends the print job to your Windows Print Agent.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success fw-bold">Confirm Cash Received &amp; Print</button>
            </div>
        </form>
    </div>
</div>
@endif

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
