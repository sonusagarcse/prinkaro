<footer class="py-4 border-top bg-white">
    <div class="container">
        <div class="row align-items-center g-3 small text-muted">
            <div class="col-lg-5 text-center text-lg-start">
                <div>
                    &copy; {{ date('Y') }} <strong>{{ $site['site_brand_name'] ?? ($brandName ?? 'EazyPrynt') }}</strong>
                    &middot; {{ $site['footer_tagline'] ?? 'Online Print • Local Pickup' }}
                </div>
                @if(!empty($site['contact_phone']) || !empty($site['contact_email']))
                    <div class="mt-1" style="font-size: 0.78rem;">
                        {{ $site['contact_phone'] ?? '' }}
                        @if(!empty($site['contact_phone']) && !empty($site['contact_email'])) &middot; @endif
                        {{ $site['contact_email'] ?? '' }}
                    </div>
                @endif
            </div>
            <div class="col-lg-7">
                <div class="d-flex flex-wrap justify-content-center justify-content-lg-end align-items-center gap-3">
                    <a href="{{ route('about') }}" class="text-decoration-none text-muted">About</a>
                    <a href="{{ route('contact') }}" class="text-decoration-none text-muted">Contact</a>
                    <a href="{{ route('terms') }}" class="text-decoration-none text-muted">Terms &amp; Conditions</a>
                    <a href="{{ route('privacy') }}" class="text-decoration-none text-muted">Privacy Policy</a>
                    <a href="{{ route('refund') }}" class="text-decoration-none text-muted">Refund &amp; Return Policy</a>
                    <a href="{{ route('shipping') }}" class="text-decoration-none text-muted">Delivery Policy</a>
                    <a href="{{ route('sitemap') }}" class="text-decoration-none text-muted">Sitemap</a>
                    @include('partials.social-links', ['variant' => 'light', 'justify' => 'center'])
                </div>
            </div>
        </div>
    </div>
</footer>
