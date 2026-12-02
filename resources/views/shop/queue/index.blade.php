@extends('layouts.shop')

@section('title', 'Live Print Queue – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Live Print Queue</h3>
        <div class="d-flex gap-2">
            <a href="{{ route('shop.manual-print.create') }}" class="btn btn-pk-primary btn-sm">Manual Print</a>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
        </div>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Job UID</th>
                        <th>Order #</th>
                        <th>Document</th>
                        <th>Printer</th>
                        <th>Pages &times; Copies</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($jobs as $job)
                        <tr>
                            <td class="fw-semibold"><code>{{ $job->job_uid }}</code></td>
                            <td>{{ $job->order?->order_number }}</td>
                            <td>{{ $job->document?->original_name }}</td>
                            <td>{{ $job->printer?->name ?? 'Default' }}</td>
                            <td>{{ $job->pages_count }} &times; {{ $job->copies }}</td>
                            <td>
                                <span class="badge {{ $job->status === 'COMPLETED' ? 'bg-success' : ($job->status === 'FAILED' ? 'bg-danger' : 'bg-primary') }}">
                                    {{ $job->status }}
                                </span>
                            </td>
                            <td class="text-end">
                                @if(in_array($job->status, ['FAILED', 'CANCELLED']))
                                    <form method="POST" action="{{ route('shop.jobs.retry', $job) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Retry</button>
                                    </form>
                                @endif
                                @if(!in_array($job->status, ['COMPLETED', 'CANCELLED']))
                                    <form method="POST" action="{{ route('shop.jobs.cancel', $job) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Cancel</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Print queue is empty.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $jobs->links() }}</div>
    </div>
</div>
@endsection
