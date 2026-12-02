@extends('layouts.admin')

@section('title', 'Website Contact Inquiries – Super Admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Website Contact Inquiries</h4>
        <p class="text-muted small mb-0">Inquiries submitted from the public Contact page</p>
    </div>
</div>

<div class="glass-card p-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Name</th>
                    <th>Phone / WhatsApp</th>
                    <th>Email</th>
                    <th>Message</th>
                </tr>
            </thead>
            <tbody>
                @forelse($inquiries as $inq)
                    @php $data = $inq->new_values ?? []; @endphp
                    <tr>
                        <td class="text-nowrap">{{ $inq->created_at?->format('d M Y, h:i A') }}</td>
                        <td class="fw-semibold">{{ $data['name'] ?? '-' }}</td>
                        <td>{{ $data['phone'] ?? '-' }}</td>
                        <td>{{ $data['email'] ?? '-' }}</td>
                        <td>{{ $data['message'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No contact inquiries received yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $inquiries->links() }}</div>
</div>
@endsection
