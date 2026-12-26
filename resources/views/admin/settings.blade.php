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
                    $retentionKeys = ['file_retention_minutes', 'file_retention_hours', 'audit_log_retention_days'];
                    $uploadLimitKeys = ['max_upload_mb_standard', 'max_upload_mb_macro', 'max_upload_mb_passport', 'max_upload_mb_id_card'];
                    $settingsMap = $settings->keyBy('key');
                    $otherSettings = $settings->reject(fn ($s) => in_array($s->key, array_merge($retentionKeys, $uploadLimitKeys), true));
                @endphp
                <hr class="my-3">
                <h6 class="fw-bold mb-1"><i class="bi bi-clock-history text-danger me-2"></i>Data &amp; Log Auto-Cleanup Policy (Admin Only)</h6>
                <p class="text-muted small mb-3">Controlled globally by Super Admin. Partner shops cannot extend document storage limits.</p>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Document Retention (Minutes)</label>
                        <input type="number" min="1" max="43200" name="settings[file_retention_minutes]" class="form-control form-control-sm" value="{{ $settingsMap->get('file_retention_minutes')?->value ?? 60 }}" required>
                        <div class="form-text">Default: 60 minutes (1 hour). Uploaded files are deleted after expiry.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Audit Log Pruning (Days)</label>
                        <input type="number" min="1" max="90" name="settings[audit_log_retention_days]" class="form-control form-control-sm" value="{{ $settingsMap->get('audit_log_retention_days')?->value ?? 2 }}" required>
                        <div class="form-text">Default: 2 days. Older audit logs are auto-deleted.</div>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="fw-bold mb-1"><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Max File Upload Limits per Print Mode (Admin Only)</h6>
                <p class="text-muted small mb-3">Set maximum upload file size (1–100 MB) separately for each customer print mode.</p>
                <div class="row g-3 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Standard PDF / Image (MB)</label>
                        <input type="number" min="1" max="100" name="settings[max_upload_mb_standard]" class="form-control form-control-sm" value="{{ $settingsMap->get('max_upload_mb_standard')?->value ?? 25 }}" required>
                        <div class="form-text">Default: 25 MB per uploaded file.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Macro Print (MB)</label>
                        <input type="number" min="1" max="100" name="settings[max_upload_mb_macro]" class="form-control form-control-sm" value="{{ $settingsMap->get('max_upload_mb_macro')?->value ?? 10 }}" required>
                        <div class="form-text">Default: 10 MB per image.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Passport Photo (MB)</label>
                        <input type="number" min="1" max="100" name="settings[max_upload_mb_passport]" class="form-control form-control-sm" value="{{ $settingsMap->get('max_upload_mb_passport')?->value ?? 25 }}" required>
                        <div class="form-text">Default: 25 MB per photo.</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Aadhar / PAN — ID Card (MB)</label>
                        <input type="number" min="1" max="100" name="settings[max_upload_mb_id_card]" class="form-control form-control-sm" value="{{ $settingsMap->get('max_upload_mb_id_card')?->value ?? 10 }}" required>
                        <div class="form-text">Default: 10 MB per front/back image.</div>
                    </div>
                </div>
                <div class="alert alert-light border py-2 px-3 small text-muted mb-3">
                    <i class="bi bi-info-circle text-primary me-1"></i>
                    Server PHP limits: <code>upload_max_filesize = {{ $phpLimits['upload_max_filesize'] ?? ini_get('upload_max_filesize') }}</code>,
                    <code>post_max_size = {{ $phpLimits['post_max_size'] ?? ini_get('post_max_size') }}</code>.
                    Keep server limits &ge; the highest mode limit above.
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

        <!-- SMTP & Email Delivery Configuration -->
        <div class="glass-card p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h5 class="fw-bold mb-0"><i class="bi bi-envelope-at text-primary me-2"></i>SMTP &amp; Email Configuration</h5>
                    <p class="small text-muted mb-0">Configure transactional email delivery using encrypted SMTP credentials.</p>
                </div>
                @php
                    $smtpEnabled = old('mail_enabled', ($mail['mail_enabled'] ?? '0') === '1');
                    $smtpConfigured = ($mail['mail_enabled'] ?? '0') === '1' && !empty($mail['mail_host']) && !empty($mail['mail_from_address']);
                @endphp
                <span class="badge {{ $smtpConfigured ? 'bg-success' : 'bg-secondary' }}">
                    {{ $smtpConfigured ? 'SMTP Active' : 'Inactive' }}
                </span>
            </div>

            <form method="POST" action="{{ route('admin.settings.mail.update') }}" class="mt-3">
                @csrf
                @method('PUT')

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="mailEnabledSwitch" name="mail_enabled" value="1" {{ $smtpEnabled ? 'checked' : '' }}>
                    <label class="form-check-label small fw-semibold" for="mailEnabledSwitch">
                        Enable Outbound SMTP Email Delivery
                    </label>
                </div>

                <div class="d-flex flex-wrap gap-1 mb-3">
                    <span class="small text-muted align-self-center me-1">Quick Presets:</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.75rem;" onclick="applySmtpPreset('smtp.gmail.com', 587, 'tls')">Gmail (587 TLS)</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.75rem;" onclick="applySmtpPreset('smtp.hostinger.com', 465, 'ssl')">Hostinger (465 SSL)</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.75rem;" onclick="applySmtpPreset('smtp.zoho.in', 465, 'ssl')">Zoho (465 SSL)</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:.75rem;" onclick="applySmtpPreset('smtp-relay.brevo.com', 587, 'tls')">Brevo (587 TLS)</button>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">SMTP Host</label>
                        <input type="text" id="mailHostInput" name="mail_host" class="form-control form-control-sm" value="{{ old('mail_host', $mail['mail_host'] ?? '') }}" placeholder="smtp.gmail.com">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Port</label>
                        <input type="number" id="mailPortInput" name="mail_port" min="1" max="65535" class="form-control form-control-sm" value="{{ old('mail_port', $mail['mail_port'] ?? '587') }}" placeholder="587">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Encryption</label>
                        @php $enc = old('mail_encryption', $mail['mail_encryption'] ?? 'tls'); @endphp
                        <select id="mailEncryptionSelect" name="mail_encryption" class="form-select form-select-sm">
                            <option value="tls" {{ $enc === 'tls' ? 'selected' : '' }}>TLS (587)</option>
                            <option value="ssl" {{ $enc === 'ssl' ? 'selected' : '' }}>SSL (465)</option>
                            <option value="none" {{ $enc === 'none' ? 'selected' : '' }}>None</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">SMTP Username</label>
                        <input type="text" name="mail_username" class="form-control form-control-sm" value="{{ old('mail_username', $mail['mail_username'] ?? '') }}" placeholder="noreply@yourdomain.com" autocomplete="off">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1 d-flex justify-content-between align-items-center">
                            <span>SMTP Password / App Key</span>
                            @if(!empty($hasMailPassword))
                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:.68rem;">Saved Encrypted</span>
                            @endif
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="password" id="mailPasswordInput" name="mail_password" class="form-control form-control-sm" placeholder="{{ !empty($hasMailPassword) ? 'Leave blank to keep existing password' : 'Enter SMTP / App Password' }}" autocomplete="new-password">
                            <button class="btn btn-outline-secondary" type="button" onclick="toggleMailPasswordVisibility()" title="Show/Hide Password">
                                <i class="bi bi-eye" id="mailPasswordEyeIcon"></i>
                            </button>
                        </div>
                        @if(!empty($hasMailPassword))
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="clear_mail_password" value="1" id="clearMailPasswordCheck">
                                <label class="form-check-label small text-danger" for="clearMailPasswordCheck">Clear saved SMTP password</label>
                            </div>
                        @endif
                        <div class="form-text" style="font-size:.72rem;">For Gmail/Google Workspace, use a 16-char Google App Password (2FA required).</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">From Email Address</label>
                        <input type="email" name="mail_from_address" class="form-control form-control-sm" value="{{ old('mail_from_address', $mail['mail_from_address'] ?? '') }}" placeholder="noreply@eazyprynt.in">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">From Display Name</label>
                        <input type="text" name="mail_from_name" class="form-control form-control-sm" value="{{ old('mail_from_name', $mail['mail_from_name'] ?? ($brandName ?? 'EazyPrynt')) }}" placeholder="{{ $brandName ?? 'EazyPrynt' }}">
                    </div>
                </div>

                <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                    <i class="bi bi-shield-lock me-1"></i> Save SMTP Settings
                </button>
            </form>

            <hr class="my-3">
            <h6 class="fw-bold mb-1"><i class="bi bi-send-check text-success me-1"></i>Send Test Email</h6>
            <p class="small text-muted mb-2">Verify your live SMTP credentials by sending a branded test email.</p>
            <form method="POST" action="{{ route('admin.settings.mail.test') }}" class="row g-2 align-items-center">
                @csrf
                <div class="col-sm-8">
                    <input type="email" name="test_email" class="form-control form-control-sm" value="{{ old('test_email', auth()->user()?->email ?? '') }}" placeholder="recipient@example.com" required>
                </div>
                <div class="col-sm-4">
                    <button type="submit" class="btn btn-outline-success btn-sm w-100 fw-semibold">
                        <i class="bi bi-send me-1"></i>Send Test
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function applySmtpPreset(host, port, encryption) {
            const hostEl = document.getElementById('mailHostInput');
            const portEl = document.getElementById('mailPortInput');
            const encEl = document.getElementById('mailEncryptionSelect');
            if (hostEl) hostEl.value = host;
            if (portEl) portEl.value = port;
            if (encEl) encEl.value = encryption;
        }

        function toggleMailPasswordVisibility() {
            const input = document.getElementById('mailPasswordInput');
            const icon = document.getElementById('mailPasswordEyeIcon');
            if (!input || !icon) return;
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
            }
        }
    </script>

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

        <div class="glass-card p-4 mb-4">
            <h5 class="fw-bold mb-1"><i class="bi bi-whatsapp text-success me-2"></i>Shop Panel Help &amp; Support (WhatsApp &amp; FAQs)</h5>
            <p class="small text-muted mb-3">
                Configure the WhatsApp support number and FAQs shown on the <strong>Help &amp; Support</strong> page inside every shop's panel.
            </p>
            <form method="POST" action="{{ route('admin.settings.shop-support.update') }}" id="shopSupportSettingsForm">
                @csrf
                @method('PUT')
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold mb-1">WhatsApp Support Number</label>
                        <input type="text" name="whatsapp_number" class="form-control form-control-sm" value="{{ old('whatsapp_number', $shopSupport['whatsapp_number'] ?? '') }}" placeholder="+91 98765 43210">
                        <div class="form-text">Include country code (e.g. +91...).</div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold mb-1">Default WhatsApp Pre-filled Message</label>
                        <input type="text" name="whatsapp_message" class="form-control form-control-sm" value="{{ old('whatsapp_message', $shopSupport['whatsapp_message'] ?? '') }}" placeholder="Hello EazyPrynt Support, I need help with my shop.">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label small fw-semibold mb-0">Shop Panel FAQs</label>
                    <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" onclick="addAdminFaqRow()">
                        <i class="bi bi-plus-circle me-1"></i>Add FAQ
                    </button>
                </div>

                <div id="adminFaqList" class="d-flex flex-column gap-2 mb-3">
                    @php
                        $faqItems = old('faqs', $shopSupport['faqs'] ?? []);
                    @endphp
                    @forelse($faqItems as $idx => $faq)
                        <div class="border rounded p-2 bg-light admin-faq-row">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-semibold text-muted">FAQ Item</span>
                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="this.closest('.admin-faq-row').remove()">Remove</button>
                            </div>
                            <input type="text" name="faqs[{{ $idx }}][question]" class="form-control form-control-sm mb-2" value="{{ $faq['question'] ?? '' }}" placeholder="Question (e.g. How do I connect my printer?)">
                            <textarea name="faqs[{{ $idx }}][answer]" rows="2" class="form-control form-control-sm" placeholder="Answer...">{{ $faq['answer'] ?? '' }}</textarea>
                        </div>
                    @empty
                        <div class="text-muted small fst-italic" id="adminFaqEmptyNote">No FAQs added yet. Click "Add FAQ" to add one.</div>
                    @endforelse
                </div>

                <button type="submit" class="btn btn-pk-primary btn-sm w-100 py-2 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Save Shop Help &amp; Support Settings
                </button>
            </form>
        </div>

        <script>
        let adminFaqIndex = {{ count($faqItems ?? []) }};
        function addAdminFaqRow() {
            const emptyNote = document.getElementById('adminFaqEmptyNote');
            if (emptyNote) emptyNote.remove();
            const list = document.getElementById('adminFaqList');
            const idx = adminFaqIndex++;
            const row = document.createElement('div');
            row.className = 'border rounded p-2 bg-light admin-faq-row';
            row.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted">FAQ Item</span>
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="this.closest('.admin-faq-row').remove()">Remove</button>
                </div>
                <input type="text" name="faqs[${idx}][question]" class="form-control form-control-sm mb-2" placeholder="Question (e.g. How do I connect my printer?)">
                <textarea name="faqs[${idx}][answer]" rows="2" class="form-control form-control-sm" placeholder="Answer..."></textarea>
            `;
            list.appendChild(row);
        }
        </script>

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
