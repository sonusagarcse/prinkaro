@extends('layouts.public')

@section('title', 'Shipping, Delivery & Print Pickup Policy – ' . ($brandName ?? 'EazyPrynt'))
@section('breadcrumb_name', 'Delivery Policy')
@section('meta_description', 'Digital SaaS software licensing and instant in-store local print pickup policy for partner cyber cafes on ' . ($brandName ?? 'EazyPrynt') . '.')

@section('content')
@php $brand = $brandName ?? 'EazyPrynt'; @endphp
<section class="py-5">
    <div class="container" style="max-width: 920px;">
        <div class="mb-4">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-2">Service Fulfilment</span>
            <h1 class="fw-extrabold mb-1" style="font-weight: 800; color: var(--brand-primary-blue);">Shipping, Delivery &amp; Pickup Policy</h1>
            <p class="text-muted small mb-0">Digital SaaS Licensing &amp; In-Store Local Print Pickup</p>
        </div>

        <div class="stone-card p-4 p-lg-5 d-grid gap-4 small" style="line-height: 1.75; color: var(--brand-text);">
            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">1. No Courier / Physical Shipping</h5>
                <p class="mb-0"><strong>{{ $brand }}</strong> does not ship physical goods by courier. All services are delivered either <strong>digitally online</strong> (SaaS licenses and Windows Print Agent software) or fulfilled <strong>immediately at the selected local Partner Shop counter</strong> for in-store pickup.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">2. Customer Print Order Fulfilment (Local Counter Pickup)</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li>Upon payment verification (online UPI/Card) or cash approval at the counter, the print job is transmitted electronically to the Partner Shop&rsquo;s connected Windows Print Agent within seconds.</li>
                    <li>Standard prints are typically ready within <strong>1&ndash;5 minutes</strong> at the Partner Shop counter, depending on queue volume and page count.</li>
                    <li>Customers can track real-time order status (<code>Queued &rarr; Printing &rarr; Completed</code>) directly on the order tracking page after checkout.</li>
                </ul>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">3. Shop SaaS License &amp; Software Delivery</h5>
                <p class="mb-0">Upon successful SaaS plan payment, your shop&rsquo;s License Code and activation key are generated <strong>instantaneously</strong> on your Shop Dashboard (`/shop/license`), and the Windows Print Agent installer is available for immediate download.</p>
            </div>

            <div class="p-3 rounded-3 bg-light border">
                <div class="fw-bold mb-1" style="color: var(--brand-primary-blue);">Need Delivery Assistance?</div>
                <div>Contact Support: <a href="mailto:{{ $site['contact_email'] }}">{{ $site['contact_email'] }}</a> &bull; {{ $site['contact_phone'] }} &bull; {{ $site['contact_hours'] }}</div>
            </div>
        </div>
    </div>
</section>
@endsection
