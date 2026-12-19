@extends('layouts.public')

@section('title', 'Contact ' . ($brandName ?? 'EazyPrynt') . ' – Shopkeeper Support & Setup Help')
@section('breadcrumb_name', 'Contact')
@section('meta_description', 'Contact ' . ($brandName ?? 'EazyPrynt') . ' support for Windows Print Agent setup, QR print ordering onboarding, printer routing, and merchant help across India.')
@section('meta_keywords', 'EazyPrynt support, Contact EazyPrynt, EazyPrynt for Print Shops')

@section('content')
<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <div class="mb-4">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-3">Shopkeeper Support</span>
            <h1 class="fw-extrabold mb-2" style="font-weight: 800; color: var(--stone-950);">Contact {{ $brandName ?? "EazyPrynt" }} Support</h1>
            <p class="text-muted">Need help installing the Windows Print Agent, setting up Razorpay, or configuring multiple printers? Reach out anytime.</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="dark-panel p-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <h5 class="fw-bold mb-3">Direct Support Channels</h5>
                        <div class="d-grid gap-3 small">
                            <div>
                                <div class="text-white-50">Helpline / WhatsApp</div>
                                <div class="fw-bold fs-6">{{ $site['contact_phone'] }}</div>
                            </div>
                            <div>
                                <div class="text-white-50">Support Email</div>
                                <div class="fw-bold fs-6">{{ $site['contact_email'] }}</div>
                            </div>
                            <div>
                                <div class="text-white-50">Support Hours</div>
                                <div class="fw-semibold">{{ $site['contact_hours'] }}</div>
                            </div>
                            <div>
                                <div class="text-white-50">Location</div>
                                <div class="fw-semibold">{{ $site['contact_address'] }}</div>
                            </div>
                            @php
                                $waSupport = \App\Services\SiteSettingsService::getShopSupportSettings();
                                $waUrl = $waSupport['whatsapp_url'] ?? null;
                            @endphp
                            <div class="pt-2">
                                <div class="text-white-50 mb-2">Follow Us &amp; WhatsApp</div>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    @include('partials.social-links', ['variant' => 'dark', 'justify' => 'start'])
                                    @if($waUrl)
                                        <a href="{{ $waUrl }}"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           aria-label="Chat on WhatsApp"
                                           title="Chat on WhatsApp"
                                           class="d-inline-flex align-items-center justify-content-center rounded-circle text-decoration-none border"
                                           style="width: 34px; height: 34px; color: #25D366; background: rgba(37, 211, 102, 0.14); border-color: rgba(37, 211, 102, 0.45) !important;">
                                            <i class="bi bi-whatsapp"></i>
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-top border-secondary small text-white-50">
                        {{ $site['contact_support_note'] }}
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <form method="POST" action="{{ route('contact.submit') }}" class="stone-card p-4" id="contactInquiryForm">
                    @csrf
                    <h5 class="fw-bold mb-3">Send an Inquiry</h5>
                    @if($errors->any())
                        <div class="alert alert-danger small">{{ $errors->first() }}</div>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Your Name</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Mobile / WhatsApp</label>
                            <input type="text" name="phone" class="form-control" value="{{ old('phone') }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" class="form-control" value="{{ old('email') }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Message / Shop Query</label>
                            <textarea name="message" rows="4" class="form-control" placeholder="Tell us about your shop and printer setup..." required>{{ old('message') }}</textarea>
                        </div>
                    </div>
                    <button type="submit" id="contactSubmitBtn" class="btn btn-rose mt-4 px-4 py-2 fw-semibold">Submit Inquiry</button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    const form = document.getElementById('contactInquiryForm');
    const btn = document.getElementById('contactSubmitBtn');
    if (!form || !btn) return;
    const defaultHtml = btn.innerHTML;

    form.addEventListener('submit', function (e) {
        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Submitting...';
    });

    window.addEventListener('pageshow', function (ev) {
        if (ev.persisted) {
            delete form.dataset.submitting;
            btn.disabled = false;
            btn.innerHTML = defaultHtml;
        }
    });
})();
</script>
@endsection
