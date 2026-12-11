@extends('layouts.admin')

@section('title', 'Website Frontend CMS – Super Admin')

@section('content')
<form method="POST" action="{{ route('admin.cms.update') }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-0">Website &amp; Frontend Content (CMS)</h4>
            <p class="text-muted small mb-0">Manage homepage, registration video, SEO, About/Team, Contact &amp; social links</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('home') }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-box-arrow-up-right me-1"></i>Preview Live Website
            </a>
            <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill px-3">
                <i class="bi bi-save me-1"></i>Save All Changes
            </button>
        </div>
    </div>

    <ul class="nav nav-pills gap-2 mb-3 p-2 rounded-3 bg-white border" id="cmsTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active py-1 px-3 small fw-semibold" id="tab-hero" data-bs-toggle="pill" data-bs-target="#pane-hero" type="button" role="tab">
                <i class="bi bi-stars me-1"></i>Brand &amp; Hero
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link py-1 px-3 small fw-semibold" id="tab-video-seo" data-bs-toggle="pill" data-bs-target="#pane-video-seo" type="button" role="tab">
                <i class="bi bi-youtube me-1"></i>Video &amp; SEO
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link py-1 px-3 small fw-semibold" id="tab-about" data-bs-toggle="pill" data-bs-target="#pane-about" type="button" role="tab">
                <i class="bi bi-people me-1"></i>About &amp; Team
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link py-1 px-3 small fw-semibold" id="tab-contact" data-bs-toggle="pill" data-bs-target="#pane-contact" type="button" role="tab">
                <i class="bi bi-headset me-1"></i>Contact &amp; Social
            </button>
        </li>
    </ul>

    <div class="tab-content" id="cmsTabsContent">
        <!-- Tab 1: Brand, Hero & Counter Demo -->
        <div class="tab-pane fade show active" id="pane-hero" role="tabpanel">
            <div class="row g-3 align-items-start">
                <div class="col-lg-7">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-stars text-primary me-2"></i>Brand &amp; Hero Section</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Brand Name</label>
                                <input type="text" name="frontend[site_brand_name]" class="form-control form-control-sm" value="{{ $site['site_brand_name'] }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Footer Tagline</label>
                                <input type="text" name="frontend[footer_tagline]" class="form-control form-control-sm" value="{{ $site['footer_tagline'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Top Announcement Banner (blank = hidden)</label>
                                <input type="text" name="frontend[announcement_banner]" class="form-control form-control-sm" value="{{ $site['announcement_banner'] }}" placeholder="e.g. New Smart Duplex v1.1 Released!">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Hero Badge</label>
                                <input type="text" name="frontend[hero_badge]" class="form-control form-control-sm" value="{{ $site['hero_badge'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Hero Title Line 1</label>
                                <input type="text" name="frontend[hero_title_line1]" class="form-control form-control-sm" value="{{ $site['hero_title_line1'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Highlighted Words</label>
                                <input type="text" name="frontend[hero_title_highlight]" class="form-control form-control-sm" value="{{ $site['hero_title_highlight'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Hero Title Line 2</label>
                                <input type="text" name="frontend[hero_title_line2]" class="form-control form-control-sm" value="{{ $site['hero_title_line2'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Hero Subtitle</label>
                                <textarea name="frontend[hero_subtitle]" rows="2" class="form-control form-control-sm">{{ $site['hero_subtitle'] }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Primary CTA Button</label>
                                <input type="text" name="frontend[hero_cta_primary]" class="form-control form-control-sm" value="{{ $site['hero_cta_primary'] }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Secondary CTA Button</label>
                                <input type="text" name="frontend[hero_cta_secondary]" class="form-control form-control-sm" value="{{ $site['hero_cta_secondary'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Pill 1</label>
                                <input type="text" name="frontend[hero_pill_1]" class="form-control form-control-sm" value="{{ $site['hero_pill_1'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Pill 2</label>
                                <input type="text" name="frontend[hero_pill_2]" class="form-control form-control-sm" value="{{ $site['hero_pill_2'] }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Pill 3</label>
                                <input type="text" name="frontend[hero_pill_3]" class="form-control form-control-sm" value="{{ $site['hero_pill_3'] }}">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-qr-code text-success me-2"></i>Counter Standee Demo Preview</h6>
                        <p class="small text-muted mb-2">Sample shop details shown in the homepage hero phone &amp; standee demo.</p>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Demo Shop Name</label>
                                <input type="text" name="frontend[demo_shop_name]" class="form-control form-control-sm" value="{{ $site['demo_shop_name'] }}">
                            </div>
                            <div class="col-8">
                                <label class="form-label small fw-semibold mb-1">Demo File Name</label>
                                <input type="text" name="frontend[demo_file_name]" class="form-control form-control-sm" value="{{ $site['demo_file_name'] }}">
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-semibold mb-1">Amount (₹)</label>
                                <input type="text" name="frontend[demo_amount]" class="form-control form-control-sm" value="{{ $site['demo_amount'] }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: YouTube Registration Video & SEO -->
        <div class="tab-pane fade" id="pane-video-seo" role="tabpanel">
            <div class="row g-3 align-items-start">
                <div class="col-lg-5">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-youtube text-danger me-2"></i>How to Register Your Shop (YouTube Video)</h6>
                        <div class="row g-2">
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
                                <div class="form-text small">Supports standard YouTube watch, Shorts, Share (`youtu.be`), or Embed URLs.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-graph-up-arrow text-success me-2"></i>SEO &amp; Search Ranking (Google / Bing)</h6>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Homepage SEO Title (60&ndash;70 chars ideal)</label>
                                <input type="text" name="frontend[seo_home_title]" class="form-control form-control-sm" value="{{ $site['seo_home_title'] ?? '' }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Homepage Meta Description (140&ndash;160 chars ideal)</label>
                                <textarea name="frontend[seo_home_description]" rows="2" class="form-control form-control-sm">{{ $site['seo_home_description'] ?? '' }}</textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Target Niche Keywords (comma separated)</label>
                                <textarea name="frontend[seo_keywords]" rows="2" class="form-control form-control-sm">{{ $site['seo_keywords'] ?? '' }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Google Site Verification Code</label>
                                <input type="text" name="frontend[google_site_verification]" class="form-control form-control-sm" value="{{ $site['google_site_verification'] ?? '' }}" placeholder="Optional Search Console token">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Bing Webmaster Verification Code</label>
                                <input type="text" name="frontend[bing_site_verification]" class="form-control form-control-sm" value="{{ $site['bing_site_verification'] ?? '' }}" placeholder="Optional Bing token">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: About Page & Team -->
        <div class="tab-pane fade" id="pane-about" role="tabpanel">
            <div class="row g-3 align-items-start">
                <div class="col-lg-5">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-info-circle text-info me-2"></i>About &amp; Leadership (/about)</h6>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">About Headline</label>
                                <input type="text" name="frontend[about_headline]" class="form-control form-control-sm" value="{{ $site['about_headline'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">About Subheadline</label>
                                <textarea name="frontend[about_subheadline]" rows="2" class="form-control form-control-sm">{{ $site['about_subheadline'] }}</textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Supported Hardware Note</label>
                                <textarea name="frontend[about_hardware_note]" rows="2" class="form-control form-control-sm">{{ $site['about_hardware_note'] }}</textarea>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold mb-1">Founder &amp; CEO Name</label>
                                <input type="text" name="frontend[about_ceo_name]" class="form-control form-control-sm" value="{{ $site['about_ceo_name'] }}" placeholder="Optional">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small fw-semibold mb-1">Founder &amp; CEO Title</label>
                                <input type="text" name="frontend[about_ceo_role]" class="form-control form-control-sm" value="{{ $site['about_ceo_role'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Founder &amp; CEO Message</label>
                                <textarea name="frontend[about_ceo_message]" rows="2" class="form-control form-control-sm">{{ $site['about_ceo_message'] }}</textarea>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold mb-1">Co-Founder Name</label>
                                <input type="text" name="frontend[about_coo_name]" class="form-control form-control-sm" value="{{ $site['about_coo_name'] }}" placeholder="Optional">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small fw-semibold mb-1">Co-Founder Title</label>
                                <input type="text" name="frontend[about_coo_role]" class="form-control form-control-sm" value="{{ $site['about_coo_role'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Co-Founder &amp; Operations Message</label>
                                <textarea name="frontend[about_coo_message]" rows="2" class="form-control form-control-sm">{{ $site['about_coo_message'] }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="glass-card p-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-people text-primary me-2"></i>Meet Our Team (/about)</h6>
                            <span class="text-muted small">Active members auto-center</span>
                        </div>
                        <input type="hidden" name="team_enabled_submitted" value="1">
                        <div class="row g-2 mb-2">
                            <div class="col-sm-5">
                                <label class="form-label small fw-semibold mb-1">Eyebrow Label</label>
                                <input type="text" name="frontend[about_team_eyebrow]" class="form-control form-control-sm" value="{{ $site['about_team_eyebrow'] }}" placeholder="WHO MADE IT">
                            </div>
                            <div class="col-sm-7">
                                <label class="form-label small fw-semibold mb-1">Section Title</label>
                                <input type="text" name="frontend[about_team_heading]" class="form-control form-control-sm" value="{{ $site['about_team_heading'] }}" placeholder="MEET THE TEAM">
                            </div>
                        </div>
                        <div class="row g-2">
                            @foreach([1, 2, 3, 4] as $slot)
                                <div class="col-md-6">
                                    <div class="p-2 rounded-3 border bg-light-subtle">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" name="frontend[about_team_{{ $slot }}_enabled]" value="1" id="teamEnable{{ $slot }}" @checked(($site["about_team_{$slot}_enabled"] ?? '0') === '1')>
                                                <label class="form-check-label small fw-bold" for="teamEnable{{ $slot }}">Member #{{ $slot }}</label>
                                            </div>
                                            @if(!empty($site["about_team_{$slot}_image"]) && file_exists(public_path($site["about_team_{$slot}_image"])))
                                                <img src="{{ asset($site["about_team_{$slot}_image"]) }}" alt="Team {{ $slot }}" class="rounded border" style="width: 28px; height: 28px; object-fit: cover;">
                                            @endif
                                        </div>
                                        <div class="row g-1">
                                            <div class="col-6">
                                                <input type="text" name="frontend[about_team_{{ $slot }}_name]" class="form-control form-control-sm" value="{{ $site["about_team_{$slot}_name"] }}" placeholder="Name">
                                            </div>
                                            <div class="col-6">
                                                <input type="text" name="frontend[about_team_{{ $slot }}_role]" class="form-control form-control-sm" value="{{ $site["about_team_{$slot}_role"] }}" placeholder="Position">
                                            </div>
                                            <div class="col-12">
                                                <textarea name="frontend[about_team_{{ $slot }}_bio]" rows="2" class="form-control form-control-sm" placeholder="Bio (Shown on click)">{{ $site["about_team_{$slot}_bio"] }}</textarea>
                                            </div>
                                            <div class="col-12">
                                                <input type="file" name="team_photo_{{ $slot }}" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 4: Contact & Social Media -->
        <div class="tab-pane fade" id="pane-contact" role="tabpanel">
            <div class="row g-3 align-items-start">
                <div class="col-lg-6">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-headset text-danger me-2"></i>Contact &amp; Support Details</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Helpline / WhatsApp</label>
                                <input type="text" name="frontend[contact_phone]" class="form-control form-control-sm" value="{{ $site['contact_phone'] }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Support Email</label>
                                <input type="email" name="frontend[contact_email]" class="form-control form-control-sm" value="{{ $site['contact_email'] }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Support Hours</label>
                                <input type="text" name="frontend[contact_hours]" class="form-control form-control-sm" value="{{ $site['contact_hours'] }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Office Address / City</label>
                                <input type="text" name="frontend[contact_address]" class="form-control form-control-sm" value="{{ $site['contact_address'] }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">Support Footer Note</label>
                                <input type="text" name="frontend[contact_support_note]" class="form-control form-control-sm" value="{{ $site['contact_support_note'] }}">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="glass-card p-3">
                        <h6 class="fw-bold mb-2"><i class="bi bi-share-fill text-primary me-2"></i>Social Media Links (Contact &amp; Footer)</h6>
                        <div class="row g-2">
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
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-3 d-flex justify-content-end">
        <button type="submit" class="btn btn-pk-primary px-4 py-2">
            <i class="bi bi-save me-1"></i>Save Website Content
        </button>
    </div>
</form>
@endsection
