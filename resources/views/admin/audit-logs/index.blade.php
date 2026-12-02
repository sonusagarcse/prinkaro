@extends('layouts.admin')

@section('title', 'Audit Logs – Super Admin')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">System Audit Logs</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <div class="card card-pk p-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr><th>Time</th><th>Actor</th><th>Role</th><th>Event</th><th>IP</th></tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('d M H:i:s') }}</td>
                            <td>{{ $log->actor?->email ?? 'System' }}</td>
                            <td>{{ $log->actor_role ?? '-' }}</td>
                            <td><code>{{ $log->event }}</code></td>
                            <td>{{ $log->ip_address }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $logs->links() }}</div>
    </div>
</div>
@endsection
