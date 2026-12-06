@forelse($orders as $order)
    @php
        $item = $order->items->first();
        $doc = $item?->document;
        $cfg = $item?->settings;
    @endphp
    <tr>
        <td><span class="badge bg-dark fs-6">{{ $order->print_code }}</span></td>
        <td class="fw-semibold">{{ $order->order_number }}</td>
        <td>
            <div>{{ $order->customer?->name ?? 'Guest' }}</div>
            @if($order->customer?->mobile)
                <div class="text-muted">{{ $order->customer->mobile }}</div>
            @endif
        </td>
        <td class="text-truncate" style="max-width: 170px;">{{ $doc?->original_name ?? '-' }}</td>
        <td>{{ $item?->pages_count ?? 1 }}p &times; {{ $item?->copies ?? 1 }}</td>
        <td>{{ strtoupper($cfg?->paper_size ?? 'A4') }} &bull; {{ strtoupper($cfg?->print_mode ?? 'bw') }} &bull; {{ ucfirst($cfg?->print_side ?? 'single') }}</td>
        <td class="fw-bold">₹{{ number_format((float) $order->total_amount, 2) }}</td>
        <td>{{ $order->created_at?->format('d M, h:i A') }}</td>
        <td>
            <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }} text-uppercase">{{ $order->payment_status }}</span>
        </td>
        <td>
            <span class="badge {{ $order->approval_status === 'approved' ? 'bg-success' : ($order->approval_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }} text-uppercase">
                {{ $order->approval_status }}
            </span>
        </td>
        <td>
            <a href="{{ route('shop.cash-orders.show', $order) }}" class="btn btn-sm btn-primary">
                Review
            </a>
        </td>
    </tr>
@empty
    <tr><td colspan="11" class="text-center py-4 text-muted">No cash orders matching this filter.</td></tr>
@endforelse
