@extends('layouts.admin')

@section('title', 'Platform Settings – Super Admin')

@section('content')
<div class="container py-4" style="max-width: 720px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Platform Settings</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card card-pk p-4">
        @csrf
        @method('PUT')
        @foreach($settings as $setting)
            <div class="mb-3">
                <label class="form-label small fw-semibold text-uppercase">{{ str_replace('_', ' ', $setting->key) }}</label>
                <input type="text" name="settings[{{ $setting->key }}]" class="form-control form-control-sm" value="{{ $setting->value }}">
            </div>
        @endforeach
        <button type="submit" class="btn btn-pk-primary btn-sm">Save Platform Settings</button>
    </form>

    <div class="card card-pk p-4 mt-4">
        <h5 class="fw-bold mb-1"><i class="bi bi-cloud-download text-primary me-2"></i>Windows Print Agent Auto-Sync (GitHub Releases)</h5>
        <p class="small text-muted mb-3">
            Fetch the latest <code>PrintKaro-Agent.exe</code> from GitHub Releases directly onto this server so customers always download from your own domain.
        </p>
        <form method="POST" action="{{ route('admin.agent.sync') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-7">
                <label class="form-label small fw-semibold">GitHub Repository (owner/repo)</label>
                <input type="text" name="github_agent_repo" class="form-control form-control-sm" value="{{ \App\Models\SystemSetting::getValue('github_agent_repo', 'sonusagarcse/prinkaro') }}">
            </div>
            <div class="col-md-5 d-flex gap-2">
                <div class="form-check align-self-center">
                    <input class="form-check-input" type="checkbox" name="force" value="1" id="forceSync">
                    <label class="form-check-label small" for="forceSync">Force</label>
                </div>
                <button type="submit" class="btn btn-outline-primary btn-sm flex-grow-1">Sync Latest .exe Now</button>
            </div>
        </form>
        <div class="small text-muted mt-2">
            Current Server Version: <strong>v{{ \App\Models\SystemSetting::getValue('agent_latest_version', '1.0.3') }}</strong>
            @if($syncedAt = \App\Models\SystemSetting::getValue('agent_last_synced_at'))
                &bull; Last Synced: {{ $syncedAt }}
            @endif
        </div>
    </div>

    <div class="card card-pk p-4 mt-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="fw-bold mb-0"><i class="bi bi-database-check text-success me-2"></i>Database Migrations (No phpMyAdmin Needed)</h5>
            <span class="badge {{ ($pendingMigrations ?? collect())->isEmpty() ? 'bg-success' : 'bg-warning text-dark' }}">
                {{ ($pendingMigrations ?? collect())->count() }} Pending
            </span>
        </div>
        <p class="small text-muted mb-3">
            After pulling new code from GitHub, click below to apply any pending database schema updates automatically.
        </p>
        @if(($pendingMigrations ?? collect())->isNotEmpty())
            <ul class="small text-muted mb-3">
                @foreach($pendingMigrations as $mig)
                    <li><code>{{ $mig }}</code></li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('admin.system.migrate') }}">
            @csrf
            <button type="submit" class="btn btn-success btn-sm">
                <i class="bi bi-play-circle me-1"></i>Run Pending Migrations &amp; Clear Cache
            </button>
        </form>
    </div>
</div>
@endsection
