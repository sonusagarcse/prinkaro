@extends('layouts.admin')

@section('title', 'Website Frontend CMS – Super Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Website &amp; Frontend Content (CMS)</h4>
        <p class="text-muted small mb-0">Control landing page, About page, Contact details, and announcement bar dynamically</p>
    </div>
    <a href="{{ route('home') }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-3">
        <i class="bi bi-box-arrow-up-right me-1"></i>Preview Live Website
    </a>
</div>

<form method="POST" action="{{ route('admin.cms.update') }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="glass-card p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-stars text-primary me-2"></i>Brand &amp; Hero Section</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Brand Name</label>
                        <input type="text" name="frontend[site_brand_name]" class="form-control form-control-sm" value="{{ $site['site_brand_name'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Footer Tagline</label>
                        <input type="text" name="frontend[footer_tagline]" class="form-control form-control-sm" value="{{ $site['footer_tagline'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Top Announcement Banner (leave blank to hide)</label>
                        <input type="text" name="frontend[announcement_banner]" class="form-control form-control-sm" value="{{ $site['announcement_banner'] }}" placeholder="e.g. New Smart Duplex v1.1 Released!">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Hero Badge</label>
                        <input type="text" name="frontend[hero_badge]" class="form-control form-control-sm" value="{{ $site['hero_badge'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Hero Title Line 1</label>
                        <input type="text" name="frontend[hero_title_line1]" class="form-control form-control-sm" value="{{ $site['hero_title_line1'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Highlighted Words</label>
                        <input type="text" name="frontend[hero_title_highlight]" class="form-control form-control-sm" value="{{ $site['hero_title_highlight'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Hero Title Line 2</label>
                        <input type="text" name="frontend[hero_title_line2]" class="form-control form-control-sm" value="{{ $site['hero_title_line2'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Hero Subtitle</label>
                        <textarea name="frontend[hero_subtitle]" rows="3" class="form-control form-control-sm">{{ $site['hero_subtitle'] }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Primary CTA Button</label>
                        <input type="text" name="frontend[hero_cta_primary]" class="form-control form-control-sm" value="{{ $site['hero_cta_primary'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Secondary CTA Button</label>
                        <input type="text" name="frontend[hero_cta_secondary]" class="form-control form-control-sm" value="{{ $site['hero_cta_secondary'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Pill 1</label>
                        <input type="text" name="frontend[hero_pill_1]" class="form-control form-control-sm" value="{{ $site['hero_pill_1'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Pill 2</label>
                        <input type="text" name="frontend[hero_pill_2]" class="form-control form-control-sm" value="{{ $site['hero_pill_2'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Pill 3</label>
                        <input type="text" name="frontend[hero_pill_3]" class="form-control form-control-sm" value="{{ $site['hero_pill_3'] }}">
                    </div>
                </div>
            </div>

            <div class="glass-card p-4 mt-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-graph-up-arrow text-success me-2"></i>SEO &amp; Search Ranking (Google / Bing)</h6>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Homepage SEO Title (60&ndash;70 chars ideal)</label>
                        <input type="text" name="frontend[seo_home_title]" class="form-control form-control-sm" value="{{ $site['seo_home_title'] ?? '' }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Homepage Meta Description (140&ndash;160 chars ideal)</label>
                        <textarea name="frontend[seo_home_description]" rows="2" class="form-control form-control-sm">{{ $site['seo_home_description'] ?? '' }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Target Niche Keywords (comma separated)</label>
                        <textarea name="frontend[seo_keywords]" rows="2" class="form-control form-control-sm">{{ $site['seo_keywords'] ?? '' }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Google Site Verification Code</label>
                        <input type="text" name="frontend[google_site_verification]" class="form-control form-control-sm" value="{{ $site['google_site_verification'] ?? '' }}" placeholder="Optional Search Console token">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Bing Webmaster Verification Code</label>
                        <input type="text" name="frontend[bing_site_verification]" class="form-control form-control-sm" value="{{ $site['bing_site_verification'] ?? '' }}" placeholder="Optional Bing token">
                    </div>
                </div>
            </div>

            <div class="glass-card p-4 mt-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-youtube text-danger me-2"></i>How to Register Your Shop (YouTube Video)</h6>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Section Heading</label>
                        <input type="text" name="frontend[onboarding_video_title]" class="form-control form-control-sm" value="{{ $site['onboarding_video_title'] ?? 'How to Register Your Shop' }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Subtitle</label>
                        <textarea name="frontend[onboarding_video_subtitle]" rows="2" class="form-control form-control-sm">{{ $site['onboarding_video_subtitle'] ?? '' }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">YouTube Video Link</label>
                        <input type="url" name="frontend[onboarding_youtube_url]" class="form-control form-control-sm" value="{{ $site['onboarding_youtube_url'] ?? '' }}" placeholder="https://www.youtube.com/watch?v=... or https://youtu.be/...">
                        <div class="form-text small">Supports YouTube watch, Shorts, Share (`youtu.be`), or Embed URLs.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="glass-card p-4 mb-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-qr-code text-success me-2"></i>Counter Standee Demo Preview</h6>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Demo Shop Name</label>
                        <input type="text" name="frontend[demo_shop_name]" class="form-control form-control-sm" value="{{ $site['demo_shop_name'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Demo File Name</label>
                        <input type="text" name="frontend[demo_file_name]" class="form-control form-control-sm" value="{{ $site['demo_file_name'] }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Amount (₹)</label>
                        <input type="text" name="frontend[demo_amount]" class="form-control form-control-sm" value="{{ $site['demo_amount'] }}">
                    </div>
                </div>
            </div>

            <div class="glass-card p-4 mb-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-info-circle text-info me-2"></i>About Page Content</h6>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold">About Headline</label>
                        <input type="text" name="frontend[about_headline]" class="form-control form-control-sm" value="{{ $site['about_headline'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">About Subheadline</label>
                        <textarea name="frontend[about_subheadline]" rows="2" class="form-control form-control-sm">{{ $site['about_subheadline'] }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Supported Hardware Note</label>
                        <textarea name="frontend[about_hardware_note]" rows="2" class="form-control form-control-sm">{{ $site['about_hardware_note'] }}</textarea>
                    </div>
                    <div class="col-12 pt-2 border-top">
                        <div class="small fw-bold text-primary mb-2"><i class="bi bi-people-fill me-1"></i>Leadership Messages (/about)</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Founder &amp; CEO Name</label>
                        <input type="text" name="frontend[about_ceo_name]" class="form-control form-control-sm" value="{{ $site['about_ceo_name'] }}" placeholder="Optional name">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Founder &amp; CEO Title</label>
                        <input type="text" name="frontend[about_ceo_role]" class="form-control form-control-sm" value="{{ $site['about_ceo_role'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Founder &amp; CEO Message</label>
                        <textarea name="frontend[about_ceo_message]" rows="2" class="form-control form-control-sm">{{ $site['about_ceo_message'] }}</textarea>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Co-Founder Name</label>
                        <input type="text" name="frontend[about_coo_name]" class="form-control form-control-sm" value="{{ $site['about_coo_name'] }}" placeholder="Optional name">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Co-Founder Title</label>
                        <input type="text" name="frontend[about_coo_role]" class="form-control form-control-sm" value="{{ $site['about_coo_role'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Co-Founder &amp; Operations Message</label>
                        <textarea name="frontend[about_coo_message]" rows="2" class="form-control form-control-sm">{{ $site['about_coo_message'] }}</textarea>
                    </div>
                </div>
            </div>

            <div class="glass-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-people text-primary me-2"></i>Meet Our Team (/about Centered Cards)</h6>
                    <span class="text-muted small">Active members auto-center</span>
                </div>
                <input type="hidden" name="team_enabled_submitted" value="1">
                <div class="row g-2 mb-3">
                    <div class="col-sm-5">
                        <label class="form-label small fw-semibold mb-1">Eyebrow Label</label>
                        <input type="text" name="frontend[about_team_eyebrow]" class="form-control form-control-sm" value="{{ $site['about_team_eyebrow'] }}" placeholder="WHO MADE IT">
                    </div>
                    <div class="col-sm-7">
                        <label class="form-label small fw-semibold mb-1">Section Title</label>
                        <input type="text" name="frontend[about_team_heading]" class="form-control form-control-sm" value="{{ $site['about_team_heading'] }}" placeholder="MEET THE TEAM">
                    </div>
                </div>
                <div class="row g-3">
                    @foreach([1, 2, 3, 4] as $slot)
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border bg-light-subtle h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="frontend[about_team_{{ $slot }}_enabled]" value="1" id="teamEnable{{ $slot }}" @checked(($site["about_team_{$slot}_enabled"] ?? '0') === '1')>
                                        <label class="form-check-label small fw-bold" for="teamEnable{{ $slot }}">Member #{{ $slot }}</label>
                                    </div>
                                    @if(!empty($site["about_team_{$slot}_image"]) && file_exists(public_path($site["about_team_{$slot}_image"])))
                                        <img src="{{ asset($site["about_team_{$slot}_image"]) }}" alt="Team {{ $slot }}" class="rounded border" style="width: 34px; height: 34px; object-fit: cover;">
                                    @endif
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1">Name</label>
                                    <input type="text" name="frontend[about_team_{{ $slot }}_name]" class="form-control form-control-sm" value="{{ $site["about_team_{$slot}_name"] }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1">Position</label>
                                    <input type="text" name="frontend[about_team_{{ $slot }}_role]" class="form-control form-control-sm" value="{{ $site["about_team_{$slot}_role"] }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1">Bio (Shown on click)</label>
                                    <textarea name="frontend[about_team_{{ $slot }}_bio]" rows="2" class="form-control form-control-sm">{{ $site["about_team_{$slot}_bio"] }}</textarea>
                                </div>
                                <div>
                                    <label class="form-label small fw-semibold mb-1">Upload Photo (PNG/JPG/WEBP)</label>
                                    <input type="file" name="team_photo_{{ $slot }}" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp">
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="glass-card p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-headset text-danger me-2"></i>Contact &amp; Support Details</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Helpline / WhatsApp</label>
                        <input type="text" name="frontend[contact_phone]" class="form-control form-control-sm" value="{{ $site['contact_phone'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Support Email</label>
                        <input type="email" name="frontend[contact_email]" class="form-control form-control-sm" value="{{ $site['contact_email'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Support Hours</label>
                        <input type="text" name="frontend[contact_hours]" class="form-control form-control-sm" value="{{ $site['contact_hours'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Office Address / City</label>
                        <input type="text" name="frontend[contact_address]" class="form-control form-control-sm" value="{{ $site['contact_address'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Support Footer Note</label>
                        <input type="text" name="frontend[contact_support_note]" class="form-control form-control-sm" value="{{ $site['contact_support_note'] }}">
                    </div>
                    <div class="col-12 pt-2 border-top">
                        <div class="small fw-bold text-primary mb-1"><i class="bi bi-share-fill me-1"></i>Social Media Links (Contact &amp; Footer)</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold"><i class="bi bi-youtube text-danger me-1"></i>YouTube URL</label>
                        <input type="url" name="frontend[social_youtube_url]" class="form-control form-control-sm" value="{{ $site['social_youtube_url'] ?? '' }}" placeholder="https://youtube.com/@eazyprynt">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold"><i class="bi bi-instagram text-danger me-1"></i>Instagram URL</label>
                        <input type="url" name="frontend[social_instagram_url]" class="form-control form-control-sm" value="{{ $site['social_instagram_url'] ?? '' }}" placeholder="https://instagram.com/eazyprynt">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold"><i class="bi bi-facebook text-primary me-1"></i>Facebook URL</label>
                        <input type="url" name="frontend[social_facebook_url]" class="form-control form-control-sm" value="{{ $site['social_facebook_url'] ?? '' }}" placeholder="https://facebook.com/eazyprynt">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold"><i class="bi bi-twitter-x me-1"></i>X (Twitter) URL</label>
                        <input type="url" name="frontend[social_x_url]" class="form-control form-control-sm" value="{{ $site['social_x_url'] ?? '' }}" placeholder="https://x.com/eazyprynt">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4 d-flex justify-content-end">
        <button type="submit" class="btn btn-pk-primary px-4 py-2">
            <i class="bi bi-save me-1"></i>Save Website Content
        </button>
    </div>
</form>
@endsection
