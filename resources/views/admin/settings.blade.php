@extends('layouts.admin')

@section('title', 'Platform Settings – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Platform Settings</h4>
        <p class="text-muted small mb-0">Manage website &amp; dashboard brand logos, favicon, core system configuration, agent sync, and database migrations.</p>
    </div>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
</div>

@if($errors->any())
    <div class="alert alert-danger border-0 glass-card mb-4">
        <ul class="mb-0 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4 align-items-start">
    <!-- Left Column: Brand Identity & Core System Settings -->
    <div class="col-lg-6">
        <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="glass-card p-4 mb-4">
            @csrf
            @method('PUT')

            <h5 class="fw-bold mb-1"><i class="bi bi-palette text-primary me-2"></i>Brand Identity, Logos &amp; Favicon</h5>
            <p class="small text-muted mb-3">Set separate logos for your light website navbar and dark admin/shop dashboard sidebars.</p>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Brand Name</label>
                <input type="text" name="site_brand_name" class="form-control form-control-sm" value="{{ $brandName ?? 'EazyPrynt' }}" placeholder="EazyPrynt">
            </div>

            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label small fw-semibold">Website Logo (Light Navbar)</label>
                    <input type="file" name="brand_logo" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp">
                    <div class="form-text">Used on homepage &amp; public navbar.</div>
                    @if(!empty($brandLogoUrl))
                        <div class="mt-2 p-2 border rounded bg-light text-center">
                            <img src="{{ $brandLogoUrl }}" alt="Website Logo" style="max-height: 44px; max-width: 100%; object-fit: contain;">
                        </div>
                    @endif
                </div>

                <div class="col-sm-6">
                    <label class="form-label small fw-semibold">Dashboard Logo (Dark Sidebar)</label>
                    <input type="file" name="dashboard_brand_logo" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp">
                    <div class="form-text">Recommended: white/light PNG or WEBP for dark sidebars.</div>
                    @if(!empty($dashboardBrandLogoUrl))
                        <div class="mt-2 p-2 border rounded text-center" style="background: #0f172a;">
                            <img src="{{ $dashboardBrandLogoUrl }}" alt="Dashboard Sidebar Logo" style="max-height: 44px; max-width: 100%; object-fit: contain;">
                        </div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="remove_dashboard_logo" value="1" id="removeDashLogo">
                            <label class="form-check-label small text-danger" for="removeDashLogo">Remove separate dashboard logo</label>
                        </div>
                    @endif
                </div>

                <div class="col-12">
                    <label class="form-label small fw-semibold">Favicon Icon (PNG/ICO/JPG)</label>
                    <input type="file" name="brand_favicon" class="form-control form-control-sm" accept=".png,.ico,.jpg,.jpeg">
                    @if(!empty($brandFaviconUrl))
                        <div class="mt-2 p-2 border rounded bg-light text-center d-inline-block">
                            <img src="{{ $brandFaviconUrl }}" alt="Current Favicon" style="height: 32px; width: 32px; object-fit: contain;">
                        </div>
                    @endif
                </div>
            </div>

            @if($settings->isNotEmpty())
                @php
                    $retentionKeys = ['file_retention_hours', 'audit_log_retention_days'];
                    $retentionMap = $settings->keyBy('key');
                    $otherSettings = $settings->reject(fn ($s) => in_array($s->key, $retentionKeys, true));
                @endphp
                <hr class="my-3">
                <h6 class="fw-bold mb-1"><i class="bi bi-clock-history text-danger me-2"></i>Data &amp; Log Auto-Cleanup Policy (Admin Only)</h6>
                <p class="text-muted small mb-3">Controlled globally by Super Admin. Partner shops cannot extend document storage limits.</p>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Document Retention (Hours)</label>
                        <input type="number" min="1" max="720" name="settings[file_retention_hours]" class="form-control form-control-sm" value="{{ $retentionMap->get('file_retention_hours')?->value ?? 1 }}" required>
                        <div class="form-text">Default: 1 hour. Uploaded files are deleted after expiry.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Audit Log Pruning (Days)</label>
                        <input type="number" min="1" max="90" name="settings[audit_log_retention_days]" class="form-control form-control-sm" value="{{ $retentionMap->get('audit_log_retention_days')?->value ?? 2 }}" required>
                        <div class="form-text">Default: 2 days. Older audit logs are auto-deleted.</div>
                    </div>
                </div>

                @if($otherSettings->isNotEmpty())
                    <hr class="my-3">
                    <h6 class="fw-bold mb-1"><i class="bi bi-sliders text-secondary me-2"></i>General System Settings</h6>
                    <p class="text-muted small mb-3">Payment gateway &amp; website CMS settings are managed on their dedicated pages.</p>
                    @foreach($otherSettings as $setting)
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-uppercase">{{ str_replace('_', ' ', $setting->key) }}</label>
                            <input type="text" name="settings[{{ $setting->key }}]" class="form-control form-control-sm" value="{{ $setting->value }}">
                        </div>
                    @endforeach
                @endif
            @endif

            <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i> Save Branding &amp; Platform Settings
            </button>
        </form>
    </div>

    <!-- Right Column: Video, Contact & Social, Agent Auto-Sync & Database Migrations -->
    <div class="col-lg-6">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="glass-card p-4 mb-4">
            @csrf
            @method('PUT')

            <h5 class="fw-bold mb-1"><i class="bi bi-youtube text-danger me-2"></i>How to Register Your Shop (YouTube Video)</h5>
            <p class="small text-muted mb-3">Displayed in a large widescreen player on the homepage after the 4-step automation section.</p>
            <div class="row g-2 mb-3">
                <div class="col-12">
                    <label class="form-label small fw-semibold mb-1">Section Heading</label>
                    <input type="text" name="frontend[onboarding_video_title]" class="form-control form-control-sm" value="{{ $site['onboarding_video_title'] ?? 'How to Register Your Shop' }}">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold mb-1">Subtitle</label>
                    <textarea name="frontend[onboarding_video_subtitle]" rows="2" class="form-control form-control-sm">{{ $site['onboarding_video_subtitle'] ?? '' }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold mb-1">YouTube Video Link</label>
                    <input type="url" name="frontend[onboarding_youtube_url]" class="form-control form-control-sm" value="{{ $site['onboarding_youtube_url'] ?? '' }}" placeholder="https://www.youtube.com/watch?v=... or https://youtu.be/...">
                </div>
            </div>

            <hr class="my-3">
            <h5 class="fw-bold mb-1"><i class="bi bi-headset text-primary me-2"></i>Contact, Support &amp; Social Media Links</h5>
            <p class="small text-muted mb-3">Shown on Contact page and public website footer.</p>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Helpline / WhatsApp</label>
                    <input type="text" name="frontend[contact_phone]" class="form-control form-control-sm" value="{{ $site['contact_phone'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Support Email</label>
                    <input type="email" name="frontend[contact_email]" class="form-control form-control-sm" value="{{ $site['contact_email'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Support Hours</label>
                    <input type="text" name="frontend[contact_hours]" class="form-control form-control-sm" value="{{ $site['contact_hours'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Office Address / City</label>
                    <input type="text" name="frontend[contact_address]" class="form-control form-control-sm" value="{{ $site['contact_address'] ?? '' }}">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold mb-1">Support Footer Note</label>
                    <input type="text" name="frontend[contact_support_note]" class="form-control form-control-sm" value="{{ $site['contact_support_note'] ?? '' }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-youtube text-danger me-1"></i>YouTube URL</label>
                    <input type="url" name="frontend[social_youtube_url]" class="form-control form-control-sm" value="{{ $site['social_youtube_url'] ?? '' }}" placeholder="https://youtube.com/@eazyprynt">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-instagram text-danger me-1"></i>Instagram URL</label>
                    <input type="url" name="frontend[social_instagram_url]" class="form-control form-control-sm" value="{{ $site['social_instagram_url'] ?? '' }}" placeholder="https://instagram.com/eazyprynt">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-facebook text-primary me-1"></i>Facebook URL</label>
                    <input type="url" name="frontend[social_facebook_url]" class="form-control form-control-sm" value="{{ $site['social_facebook_url'] ?? '' }}" placeholder="https://facebook.com/eazyprynt">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1"><i class="bi bi-twitter-x me-1"></i>X (Twitter) URL</label>
                    <input type="url" name="frontend[social_x_url]" class="form-control form-control-sm" value="{{ $site['social_x_url'] ?? '' }}" placeholder="https://x.com/eazyprynt">
                </div>
            </div>

            <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i> Save Video, Contact &amp; Social Settings
            </button>
        </form>

        <div class="glass-card p-4 mb-4">
            <h5 class="fw-bold mb-1"><i class="bi bi-cloud-download text-primary me-2"></i>Windows Print Agent Auto-Sync (GitHub Releases)</h5>
            <p class="small text-muted mb-3">
                Fetch the latest <code>EazyPrynt-Agent.exe</code> from GitHub Releases directly onto this server so customers always download from your own domain.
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

        <div class="glass-card p-4">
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
@endsection
