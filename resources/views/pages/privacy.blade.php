@extends('layouts.public')

@section('title', 'Privacy Policy – ' . ($brandName ?? 'EazyPrynt'))
@section('breadcrumb_name', 'Privacy Policy')
@section('meta_description', 'Privacy Policy explaining private customer document storage, automatic file deletion, encrypted KYC handling, and payment security on ' . ($brandName ?? 'EazyPrynt') . '.')

@section('content')
@php $brand = $brandName ?? 'EazyPrynt'; @endphp
<section class="py-5">
    <div class="container" style="max-width: 920px;">
        <div class="mb-4">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-2">Privacy &amp; Data Protection</span>
            <h1 class="fw-extrabold mb-1" style="font-weight: 800; color: var(--brand-primary-blue);">Privacy Policy</h1>
            <p class="text-muted small mb-0">Last updated: {{ date('F Y') }} &bull; Zero-USB Private Document Handling</p>
        </div>

        <div class="stone-card p-4 p-lg-5 d-grid gap-4 small" style="line-height: 1.75; color: var(--brand-text);">
            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">1. Information We Collect</h5>
                <ul class="mb-0 ps-3 d-grid gap-1">
                    <li><strong>Customers:</strong> Name/mobile (when provided), print configuration choices, order transaction IDs, and temporary document files uploaded for printing.</li>
                    <li><strong>Partner Shops / Merchants:</strong> Account credentials, shop details, printer capabilities, and encrypted KYC details (PAN, bank account number, IFSC) required for payouts.</li>
                </ul>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">2. Private Storage &amp; Automatic File Deletion</h5>
                <p class="mb-0">Customer documents (such as Aadhaar cards, PAN cards, admit cards, and photos) are stored in non-public private storage accessible only via short-lived signed URLs to the selected shop&rsquo;s authorized Windows Print Agent. Files are automatically scheduled for permanent deletion after the platform&rsquo;s retention window (default 1 hour).</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">3. Payment &amp; Financial Security</h5>
                <p class="mb-0">{{ $brand }} does not store raw UPI PINs, card numbers, or CVVs. Online payments are processed securely by PCI-DSS compliant gateways (Razorpay / Cashfree). Merchant PAN and bank account numbers are stored using strong server-side encryption and revealed only under audited administrative access.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">4. Data Sharing &amp; Retention</h5>
                <p class="mb-0">We never sell user data or uploaded documents to third parties. Data is shared strictly with the chosen Partner Shop to fulfill printing, with payment processors to complete transactions/refunds, or when legally mandated.</p>
            </div>

            <div>
                <h5 class="fw-bold" style="color: var(--brand-primary-blue);">5. Your Rights &amp; Contact</h5>
                <p class="mb-0">You may request correction, account deactivation, or immediate deletion of stored profile records by emailing <a href="mailto:{{ $site['contact_email'] }}">{{ $site['contact_email'] }}</a> or calling {{ $site['contact_phone'] }}.</p>
            </div>
        </div>
    </div>
</section>
@endsection
