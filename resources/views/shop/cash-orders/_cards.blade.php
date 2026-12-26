@forelse($orders as $order)
    @php
        $item = $order->items->first();
        $doc = $item?->document;
        $cfg = $item?->settings;
        $totalPages = $order->items->sum('pages_count') ?: ($item?->pages_count ?? 1);
        $modes = $order->items->map(fn ($it) => strtoupper((string) ($it->settings?->print_mode ?? 'bw')))->unique()->values();
        $modeLabel = $modes->count() > 1 ? 'MIXED' : ($modes->first() ?? strtoupper((string) ($cfg?->print_mode ?? 'bw')));
        $approval = (string) $order->approval_status;
        $accentColor = $approval === 'approved' ? '#16a34a' : ($approval === 'rejected' ? '#dc2626' : '#f59e0b');
        $approvalBadge = $approval === 'approved' ? 'bg-success' : ($approval === 'rejected' ? 'bg-danger' : 'bg-warning text-dark');
        $isPending = $approval === 'pending' && !in_array($order->status, ['cancelled', 'rejected'], true);
        $isColor = str_contains($modeLabel, 'COLOR') || $modeLabel === 'MIXED';
    @endphp
    <div class="cash-mob-card" style="border-left: 4px solid {{ $accentColor }};">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2 min-w-0">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                <span class="badge bg-dark rounded-3 px-2 py-1 fw-bold flex-shrink-0" style="font-size: 0.95rem; letter-spacing: 0.02em;">
                    #{{ $order->print_code }}
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="fw-bold text-dark text-truncate" style="font-size: 0.9rem;">
                        {{ $order->customer?->name ?? 'Guest Customer' }}
                    </div>
                    <div class="text-muted text-truncate" style="font-size: 0.72rem;">
                        {{ $order->created_at?->format('d M, h:i A') }}
                        @if($order->customer?->mobile)
                            &bull; {{ $order->customer->mobile }}
                        @endif
                    </div>
                </div>
            </div>
            <div class="text-end flex-shrink-0">
                <div class="fw-bold text-dark" style="font-size: 1.05rem; font-variant-numeric: tabular-nums; white-space: nowrap;">
                    ₹{{ number_format((float) $order->total_amount, 2) }}
                </div>
                <span class="badge {{ $approvalBadge }} text-uppercase" style="font-size: 0.6rem; letter-spacing: 0.03em;">
                    {{ $approval }}
                </span>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 px-2 py-2 rounded-3 mb-2 min-w-0" style="background: #f8fafc; border: 1px solid #e2e8f0; overflow: hidden;">
            <i class="bi bi-file-earmark-text-fill text-primary flex-shrink-0"></i>
            <span class="small fw-semibold text-dark text-truncate min-w-0 flex-grow-1">
                {{ $doc?->original_name ?? 'Uploaded Document' }}
            </span>
        </div>

        <div class="d-flex flex-wrap gap-1 mb-3">
            <span class="cash-chip"><i class="bi bi-files me-1"></i>{{ $totalPages }}p &times; {{ $item?->copies ?? 1 }}</span>
            <span class="cash-chip">{{ strtoupper($cfg?->paper_size ?? 'A4') }}</span>
            <span class="cash-chip {{ $isColor ? 'cash-chip-color' : '' }}">{{ $modeLabel }}</span>
            <span class="cash-chip">{{ ucfirst($cfg?->print_side ?? 'single') }}</span>
            <span class="cash-chip {{ $order->payment_status === 'paid' ? 'cash-chip-paid' : '' }}">
                {{ strtoupper($order->payment_status) }}
            </span>
        </div>

        <a href="{{ route('shop.cash-orders.show', $order) }}" class="btn {{ $isPending ? 'btn-primary' : 'btn-outline-primary' }} w-100 fw-bold d-flex align-items-center justify-content-center gap-2" style="min-height: 44px; border-radius: 12px;">
            <i class="bi {{ $isPending ? 'bi-check2-circle' : 'bi-eye' }}"></i>
            <span>{{ $isPending ? 'Review & Approve' : 'View Order Details' }}</span>
        </a>
    </div>
@empty
    <div class="md-card p-4 text-center text-muted">
        <i class="bi bi-inbox fs-2 d-block mb-1 opacity-50"></i>
        <div class="small fw-semibold">No cash orders matching this filter.</div>
    </div>
@endforelse
