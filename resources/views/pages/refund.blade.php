@extends('layouts.public')

@section('title', 'Refund, Cancellation & Return Policy – ' . ($brandName ?? 'EazyPrynt'))
@section('breadcrumb_name', 'Refund & Return Policy')
@section('meta_description', 'Refund, cancellation, and return policy for customer QR print orders and partner shop SaaS subscriptions on ' . ($brandName ?? 'EazyPrynt') . '.')

@section('content')
@php $brand = $brandName ?? 'EazyPrynt'; @endphp
<section class="py-5">
    <div class="container" style="max-width: 920px;">
        <div class="mb-4">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-2">Refunds &amp; Returns</span>
            <h1 class="fw-extrabold mb-1" style="font-weight: 800; color: var(--brand-primary-blue);">Refund, Cancellation &amp; Return Policy</h1>
            <p class="text-muted small mb-0">Clear terms for Customer Print Orders &amp; Shop SaaS Subscriptions</p>
        </div>

        <div class="stone-card p-4 p-lg-5 d-grid gap-4 small" style="line-height: 1.75; color: var(--brand-text);">
            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">1. Customer Print Orders (Online &amp; Counter Cash)</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li><strong>No Physical Returns After Printing:</strong> Because printed documents, passport photos, and ID sheets are custom-printed to order on physical paper, completed prints cannot be returned once printed and handed over.</li>
                    <li><strong>Before Printing / Failed Print Job:</strong> If an online-paid order is cancelled before printing begins, rejected by the shop, or fails due to a printer error, you are eligible for a <strong>100% full refund</strong>.</li>
                    <li><strong>Duplicate Payment:</strong> Any accidental double payment verified against the same order will be refunded in full.</li>
                    <li><strong>Refund Processing Timeline:</strong> Approved online refunds are initiated immediately from the shop dashboard and credited to your original UPI ID, bank account, or card within <strong>5&ndash;7 business days</strong> (depending on your bank/UPI provider).</li>
                    <li><strong>Cash Orders:</strong> Unapproved cash orders carry zero charge. If cash was paid at the counter and printing failed, the Partner Shop issues the cash refund directly at the counter.</li>
                </ul>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">2. Shop Owner SaaS Subscriptions &amp; Licenses</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li><strong>Free Trial First:</strong> New shops can claim the available Demo / Free Trial plan to test Windows Print Agent setup, printer routing, and QR checkout before buying a paid plan.</li>
                    <li><strong>Plan Cancellations:</strong> You can stop renewing your monthly, quarterly, half-yearly, or annual plan at any time; your active license remains usable until the end of the current billing period.</li>
                    <li><strong>Subscription Refunds:</strong> Full refunds are available within <strong>7 days</strong> of purchase only if a verified technical issue prevents the Windows Print Agent from functioning on compatible Windows 10/11 hardware and cannot be resolved by our support team, or in the event of a duplicate gateway charge.</li>
                </ul>
            </div>

            <div class="p-3 rounded-3 bg-light border">
                <div class="fw-bold mb-1" style="color: var(--brand-primary-blue);">How to Request a Refund</div>
                <p class="mb-0">For customer print orders, please share your <strong>Order Number (e.g. PKO-...)</strong> directly with the Partner Shop counter or contact us at <a href="mailto:{{ $site['contact_email'] }}">{{ $site['contact_email'] }}</a> / {{ $site['contact_phone'] }} within 24 hours.</p>
            </div>
        </div>
    </div>
</section>
@endsection
