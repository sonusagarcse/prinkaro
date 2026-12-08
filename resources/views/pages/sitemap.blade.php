@extends('layouts.public')

@section('title', 'Sitemap – ' . ($brandName ?? 'EazyPrynt'))
@section('breadcrumb_name', 'Sitemap')
@section('meta_description', 'Browse all pages, legal policies, and active partner QR printing portals on ' . ($brandName ?? 'EazyPrynt') . '.')

@section('content')
<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-2">Site Navigation</span>
                <h1 class="fw-extrabold mb-1" style="font-weight: 800; color: var(--brand-primary-blue);">Sitemap</h1>
                <p class="text-muted mb-0">Complete directory of {{ $brandName ?? 'EazyPrynt' }} pages, legal policies, and active print portals.</p>
            </div>
            <a href="{{ route('sitemap.xml') }}" target="_blank" class="btn btn-stone-outline btn-sm px-3">
                <i class="bi bi-filetype-xml me-1"></i>View XML Sitemap
            </a>
        </div>

        <div class="row g-4">
            <div class="col-md-6">
                <div class="stone-card p-4 h-100">
                    <h5 class="fw-bold mb-3" style="color: var(--brand-primary-blue);">
                        <i class="bi bi-compass me-2" style="color: var(--brand-primary-orange);"></i>Main Platform Pages
                    </h5>
                    <ul class="list-unstyled d-grid gap-2 mb-0 small">
                        <li><a href="{{ route('home') }}" class="text-decoration-none fw-semibold"><i class="bi bi-chevron-right me-1"></i>Home ({{ $brandName ?? 'EazyPrynt' }})</a></li>
                        <li><a href="{{ route('home') }}#how-it-works" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>How It Works</a></li>
                        <li><a href="{{ route('home') }}#pricing" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>Subscription Pricing Plans</a></li>
                        <li><a href="{{ route('about') }}" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>About Us &amp; Team</a></li>
                        <li><a href="{{ route('contact') }}" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>Contact &amp; Shop Support</a></li>
                        <li><a href="{{ route('login') }}" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>Shop &amp; Staff Login</a></li>
                        <li><a href="{{ route('register') }}" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>Register Your Print Shop</a></li>
                    </ul>
                </div>
            </div>

            <div class="col-md-6">
                <div class="stone-card p-4 h-100">
                    <h5 class="fw-bold mb-3" style="color: var(--brand-primary-blue);">
                        <i class="bi bi-shield-check me-2" style="color: var(--brand-primary-orange);"></i>Legal &amp; Compliance Policies
                    </h5>
                    <ul class="list-unstyled d-grid gap-2 mb-0 small">
                        <li><a href="{{ route('terms') }}" class="text-decoration-none fw-semibold"><i class="bi bi-chevron-right me-1"></i>Terms &amp; Conditions</a></li>
                        <li><a href="{{ route('privacy') }}" class="text-decoration-none fw-semibold"><i class="bi bi-chevron-right me-1"></i>Privacy Policy &amp; Data Retention</a></li>
                        <li><a href="{{ route('refund') }}" class="text-decoration-none fw-semibold"><i class="bi bi-chevron-right me-1"></i>Refund, Cancellation &amp; Return Policy</a></li>
                        <li><a href="{{ route('shipping') }}" class="text-decoration-none fw-semibold"><i class="bi bi-chevron-right me-1"></i>Shipping, Delivery &amp; Pickup Policy</a></li>
                        <li><a href="{{ route('sitemap.xml') }}" class="text-decoration-none"><i class="bi bi-chevron-right me-1"></i>XML Sitemap (<code>/sitemap.xml</code>)</a></li>
                    </ul>
                </div>
            </div>

            <div class="col-12">
                <div class="stone-card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">
                            <i class="bi bi-qr-code-scan me-2" style="color: var(--brand-primary-orange);"></i>Active Partner QR Print Portals
                        </h5>
                        <span class="badge bg-light text-dark border">{{ $shops->count() }} Active</span>
                    </div>
                    @if($shops->isNotEmpty())
                        <div class="row g-2 small">
                            @foreach($shops as $shop)
                                <div class="col-sm-6 col-md-4">
                                    <a href="{{ route('customer.portal', $shop->slug) }}" class="d-block p-2 rounded border text-decoration-none text-dark bg-light-subtle">
                                        <div class="fw-semibold text-truncate">{{ $shop->name }}</div>
                                        @if($shop->city || $shop->state)
                                            <div class="text-muted text-truncate" style="font-size: 0.76rem;">{{ collect([$shop->city, $shop->state])->filter()->implode(', ') }}</div>
                                        @endif
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="small text-muted mb-0">No public partner QR print portals are listed yet.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
