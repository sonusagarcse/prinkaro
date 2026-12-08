@extends('layouts.admin')

@section('title', 'System Audit Logs – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-journal-text text-primary me-2"></i>System Audit Logs</h4>
        <p class="text-muted small mb-0">
            Security &amp; operational activity trail &bull; Logs older than <strong>{{ $retentionDays ?? 2 }} days</strong> are automatically deleted.
        </p>
    </div>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
</div>

@if(($autoPrunedCount ?? 0) > 0)
    <div class="alert alert-info border-0 glass-card small mb-4">
        <i class="bi bi-trash3 me-1"></i>Automatically cleaned up <strong>{{ $autoPrunedCount }}</strong> expired audit log(s) older than {{ $retentionDays }} days.
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Active Logs (Last {{ $retentionDays }} Days)</div>
            <div class="fs-4 fw-bold text-primary mt-1">{{ number_format($totalLogs) }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Logged Today</div>
            <div class="fs-4 fw-bold text-success mt-1">{{ number_format($todayLogs) }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="glass-card p-3 h-100">
            <div class="text-muted small">Retention Policy</div>
            <div class="fw-bold text-dark mt-1"><i class="bi bi-clock-history text-warning me-1"></i>Auto-Delete &gt; {{ $retentionDays }} Days</div>
            <div class="text-muted small">Scheduled hourly + on page view</div>
        </div>
    </div>
</div>

<div class="glass-card p-4">
    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="row g-2 align-items-center mb-3">
        <div class="col-md-5">
            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search event, actor name/email, or IP...">
        </div>
        <div class="col-md-3">
            <select name="role" class="form-select form-select-sm">
                <option value="">All Roles</option>
                @foreach($roles as $role)
                    <option value="{{ $role }}" @selected($selectedRole === $role)>{{ $role }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-pk-primary btn-sm px-3"><i class="bi bi-search me-1"></i>Filter</button>
            @if($search !== '' || $selectedRole !== '')
                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-outline-secondary btn-sm">Clear</a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Actor</th>
                    <th>Role</th>
                    <th>Event</th>
                    <th>Target / Details</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    @php
                        $payload = $log->new_values ?: $log->old_values;
                        $summary = is_array($payload) && !empty($payload)
                            ? \Illuminate\Support\Str::limit(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 90)
                            : null;
                    @endphp
                    <tr>
                        <td class="text-nowrap">
                            <div>{{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '-' }}</div>
                            <div class="text-muted">{{ $log->created_at?->timezone('Asia/Kolkata')->format('h:i:s A') ?? '' }}</div>
                        </td>
                        <td>
                            @if($log->actor)
                                <div class="fw-semibold">{{ $log->actor->name }}</div>
                                <div class="text-muted">{{ $log->actor->email }}</div>
                            @else
                                <span class="text-muted">System</span>
                            @endif
                        </td>
                        <td>
                            @if($log->actor_role)
                                <span class="badge bg-light text-dark border">{{ $log->actor_role }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td><code>{{ $log->event }}</code></td>
                        <td>
                            @if($log->auditable_type)
                                <div class="text-muted">{{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}</div>
                            @endif
                            @if($summary)
                                <div class="text-muted text-break" style="max-width: 280px; font-size: 0.75rem;">{{ $summary }}</div>
                            @elseif(!$log->auditable_type)
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-nowrap"><code>{{ $log->ip_address ?: '-' }}</code></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            <i class="bi bi-journal-check fs-4 d-block mb-1"></i>
                            No audit logs recorded in the last {{ $retentionDays }} days.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $logs->links() }}</div>
</div>
@endsection
