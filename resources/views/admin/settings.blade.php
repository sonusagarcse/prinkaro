@extends('layouts.admin')

@section('title', 'Platform Settings – Super Admin')

@section('content')
<div class="container-fluid py-4" style="max-width: 1140px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Platform Settings</h3>
            <p class="text-muted small mb-0">Manage brand logo, favicon, system configuration, agent sync, and database migrations.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Left Column: Brand Identity & General Settings -->
        <div class="col-lg-6">
            <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="card card-pk p-4 mb-4">
                @csrf
                @method('PUT')

                <h5 class="fw-bold mb-1"><i class="bi bi-palette text-primary me-2"></i>Brand Identity, Logo &amp; Favicon</h5>
                <p class="small text-muted mb-3">Update your platform name, header logo, and browser tab favicon across all portals.</p>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Brand Name</label>
                    <input type="text" name="site_brand_name" class="form-control form-control-sm" value="{{ $brandName ?? 'EazyPrynt' }}" placeholder="EazyPrynt">
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Brand Logo (PNG/JPG/SVG/WEBP)</label>
                        <input type="file" name="brand_logo" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp,.svg">
                        @if(!empty($brandLogoUrl))
                            <div class="mt-2 p-2 border rounded bg-light text-center">
                                <img src="{{ $brandLogoUrl }}" alt="Current Logo" style="max-height: 44px; max-width: 100%; object-fit: contain;">
                            </div>
                        @endif
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Favicon Icon (PNG/ICO/SVG)</label>
                        <input type="file" name="brand_favicon" class="form-control form-control-sm" accept=".png,.ico,.svg,.jpg,.jpeg">
                        @if(!empty($brandFaviconUrl))
                            <div class="mt-2 p-2 border rounded bg-light text-center">
                                <img src="{{ $brandFaviconUrl }}" alt="Current Favicon" style="height: 32px; width: 32px; object-fit: contain;">
                            </div>
                        @endif
                    </div>
                </div>

                @php
                    $visibleSettings = $settings->reject(fn ($s) => in_array($s->key, ['brand_logo_path', 'brand_favicon_path', 'site_brand_name'], true));
                @endphp
                @if($visibleSettings->isNotEmpty())
                    <hr class="my-3">
                    <h6 class="fw-bold mb-3"><i class="bi bi-sliders text-secondary me-2"></i>General System Settings</h6>
                    @foreach($visibleSettings as $setting)
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-uppercase">{{ str_replace('_', ' ', $setting->key) }}</label>
                            <input type="text" name="settings[{{ $setting->key }}]" class="form-control form-control-sm" value="{{ $setting->value }}">
                        </div>
                    @endforeach
                @endif

                <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Save Branding &amp; Platform Settings
                </button>
            </form>
        </div>

        <!-- Right Column: Agent Auto-Sync & Database Migrations -->
        <div class="col-lg-6">
            <div class="card card-pk p-4 mb-4">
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

            <div class="card card-pk p-4">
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
                    <button type="submit" class="btn btn-success btn-sm w-100 py-2 fw-semibold">
                        <i class="bi bi-play-circle me-1"></i>Run Pending Migrations &amp; Clear Cache
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
