@extends('layouts.public')

@section('title', 'Terms & Conditions – ' . ($brandName ?? 'EazyPrynt'))
@section('breadcrumb_name', 'Terms & Conditions')
@section('meta_description', 'Terms & Conditions governing customer QR print orders, partner shop SaaS licenses, payments, and acceptable document printing on ' . ($brandName ?? 'EazyPrynt') . '.')

@section('content')
@php $brand = $brandName ?? 'EazyPrynt'; @endphp
<section class="py-5">
    <div class="container" style="max-width: 920px;">
        <div class="mb-4">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-2">Legal Agreement</span>
            <h1 class="fw-extrabold mb-1" style="font-weight: 800; color: var(--brand-primary-blue);">Terms &amp; Conditions</h1>
            <p class="text-muted small mb-0">Last updated: {{ date('F Y') }} &bull; Applicable to {{ $brand }} Platform Users &amp; Partner Print Shops</p>
        </div>

        <div class="stone-card p-4 p-lg-5 d-grid gap-4 small" style="line-height: 1.75; color: var(--brand-text);">
            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">1. Acceptance of Terms</h5>
                <p class="mb-0">By accessing <strong>{{ $brand }}</strong>, scanning a partner shop QR code to place a print order, or registering as a Merchant/Shop Owner, you agree to be bound by these Terms &amp; Conditions and all applicable laws of India.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">2. Platform Role &amp; Services</h5>
                <p class="mb-0">{{ $brand }} provides automated QR-to-Print SaaS software connecting customers with independent cyber cafes, CSCs, and photocopy/printing counters (&ldquo;Partner Shops&rdquo;). Each Partner Shop independently sets its printing rates, paper availability, and counter operating hours, and is solely responsible for physical print quality and order handover.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">3. Customer Responsibilities &amp; Acceptable Content</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li>Customers are strictly responsible for the legality, accuracy, and copyright ownership of all PDF, image, passport photo, and ID files uploaded for printing.</li>
                    <li>Uploading forged government IDs, illegal, defamatory, obscene, or malicious executable files is strictly prohibited and may be blocked or reported to law enforcement.</li>
                    <li>Customers must verify selected pages, copies, B&amp;W/Color mode, and price breakdown before confirming online or cash payment.</li>
                </ul>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">4. Partner Shop Obligations &amp; Licensing</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li>Shop Owners must submit accurate business, PAN, and bank KYC details to receive online order settlements.</li>
                    <li>Software license keys are strictly scoped to the licensed device count and shop. Sharing, cloning, or reverse-engineering the Windows Print Agent or API credentials may result in license suspension or revocation.</li>
                    <li>Partner Shops must maintain active printers and fulfill paid customer print orders promptly or issue refunds when printing fails.</li>
                </ul>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">5. Payments, Settlements &amp; Taxes</h5>
                <p class="mb-0">Online payments are processed through authorized Indian payment gateways (Razorpay / Cashfree). Print orders paid online are queued for printing only after server-verified payment confirmation. Partner payouts are settled directly to the merchant&rsquo;s verified bank account net of any processed customer refunds.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">6. Limitation of Liability &amp; Governing Law</h5>
                <p class="mb-0">To the maximum extent permitted by law, {{ $brand }}&rsquo;s aggregate liability for any claim relating to software services shall not exceed the subscription fees or order amount paid in the preceding 30 days. These Terms are governed by the laws of India, with disputes subject to competent courts in India.</p>
            </div>

            <div class="p-3 rounded-3 bg-light border">
                <div class="fw-bold mb-1" style="color: var(--brand-primary-blue);">Grievance &amp; Support Contact</div>
                <div>Email: <a href="mailto:{{ $site['contact_email'] }}">{{ $site['contact_email'] }}</a> &bull; Phone: {{ $site['contact_phone'] }} &bull; Address: {{ $site['contact_address'] }}</div>
            </div>
        </div>
    </div>
</section>
@endsection
