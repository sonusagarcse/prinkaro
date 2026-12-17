@extends('layouts.shop')

@section('title', 'Shop Setup Guide – ' . $shop->name)

@section('content')
<div class="container py-2" style="max-width: 960px;">
    <div class="md-card p-4 mb-4 border-start border-4 border-primary">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <span class="badge bg-primary-subtle text-primary rounded-pill mb-2">
                    <i class="bi bi-rocket-takeoff me-1"></i>NEW SHOP SETUP GUIDE
                </span>
                <h3 class="fw-bold mb-1">Set Up {{ $shop->name }} in 5 Simple Steps</h3>
                <p class="text-muted small mb-0">
                    Follow each step in order below. Once done, customers can scan your QR code and print directly on your shop printer.
                </p>
            </div>
            <div class="text-md-end flex-shrink-0">
                <div class="fw-bold fs-5 text-primary">{{ $setupDoneCount }} / {{ count($setupChecklist) }} Completed</div>
                <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm mt-1">
                    Go to Live Dashboard <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
        <div class="progress mt-3" style="height: 8px;">
            <div class="progress-bar bg-success" style="width: {{ round(($setupDoneCount / max(1, count($setupChecklist))) * 100) }}%;"></div>
        </div>
    </div>

    <!-- Step 1: Plan / Free Demo & License Key -->
    @php $step1Done = $setupChecklist[0]['done']; @endphp
    <div class="md-card p-4 mb-3 {{ $step1Done ? 'border-success-subtle' : 'border-primary-subtle' }}">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex gap-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 {{ $step1Done ? 'bg-success text-white' : 'bg-primary text-white' }}" style="width: 36px; height: 36px;">
                    {!! $step1Done ? '<i class="bi bi-check-lg"></i>' : '1' !!}
                </div>
                <div>
                    <h5 class="fw-bold mb-1">Step 1: Activate Your Free Demo or Plan</h5>
                    <p class="text-muted small mb-2">Every shop needs an active license key to connect the Windows Print Agent.</p>

                    @if($step1Done && $license)
                        <div class="d-flex flex-wrap align-items-center gap-2 bg-light border rounded-3 px-3 py-2">
                            <span class="small text-muted">Your License Key:</span>
                            <code class="fw-bold fs-6 text-dark" id="setupGuideLicenseKey">{{ $license->license_key }}</code>
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="copySetupLicenseKey()">
                                <i class="bi bi-clipboard me-1"></i>Copy Key
                            </button>
                            <span class="badge bg-success ms-1">{{ $license->plan?->name ?? 'Active' }}</span>
                        </div>
                    @elseif($availableDemoPlan)
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('shop.plans.claim-demo') }}">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm fw-semibold">
                                    <i class="bi bi-gift me-1"></i>Claim {{ (int) ($availableDemoPlan->demo_days ?? 14) }}-Day Free Demo Now
                                </button>
                            </form>
                            <a href="{{ route('shop.plans.index') }}" class="btn btn-outline-primary btn-sm">View Paid Plans</a>
                        </div>
                    @else
                        <a href="{{ route('shop.plans.index') }}" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-bag-check me-1"></i>Choose a Subscription Plan
                        </a>
                    @endif
                </div>
            </div>
            <span class="badge {{ $step1Done ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark' }}">
                {{ $step1Done ? 'Completed' : 'Required' }}
            </span>
        </div>
    </div>

    <!-- Step 2: Download & Activate Windows Agent -->
    @php $step2Done = $setupChecklist[1]['done']; @endphp
    <div class="md-card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex gap-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 {{ $step2Done ? 'bg-success text-white' : 'bg-dark text-white' }}" style="width: 36px; height: 36px;">
                    {!! $step2Done ? '<i class="bi bi-check-lg"></i>' : '2' !!}
                </div>
                <div>
                    <h5 class="fw-bold mb-1">Step 2: Install &amp; Activate Windows Print Agent on Shop PC</h5>
                    <p class="text-muted small mb-2">This small desktop app runs on your shop's Windows 10/11 PC and sends paid orders straight to your printer.</p>
                    <ol class="small text-secondary ps-3 mb-3">
                        <li>Click <strong>Download Agent (.exe)</strong> below on your Windows shop computer.</li>
                        <li>If Windows SmartScreen pops up <em>("Windows protected your PC")</em>, click <strong>More info → Run anyway</strong>.</li>
                        <li>Paste your <strong>License Key</strong> from Step 1 and click <strong>Activate</strong>. Status will turn <strong>Online</strong>.</li>
                    </ol>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="{{ route('agent.download') }}" class="btn btn-pk-accent btn-sm fw-semibold">
                            <i class="bi bi-windows me-1"></i>Download EazyPrynt-Agent.exe
                        </a>
                        <a href="{{ route('shop.license.index') }}" class="btn btn-outline-secondary btn-sm">View Connected Devices</a>
                    </div>
                </div>
            </div>
            <span class="badge {{ $step2Done ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                {{ $step2Done ? "{$onlineAgents} Agent Online" : 'Agent Offline' }}
            </span>
        </div>
    </div>

    <!-- Step 3: Enable Printer -->
    @php $step3Done = $setupChecklist[2]['done']; @endphp
    <div class="md-card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex gap-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 {{ $step3Done ? 'bg-success text-white' : 'bg-dark text-white' }}" style="width: 36px; height: 36px;">
                    {!! $step3Done ? '<i class="bi bi-check-lg"></i>' : '3' !!}
                </div>
                <div>
                    <h5 class="fw-bold mb-1">Step 3: Check Your Connected Printers</h5>
                    <p class="text-muted small mb-2">
                        As soon as the Agent connects in Step 2, all printers installed on your Windows PC appear automatically. Set your default A4 / Color / Passport printer.
                    </p>
                    <a href="{{ route('shop.printers.index') }}" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="bi bi-printer me-1"></i>Open Printers &amp; Settings
                    </a>
                </div>
            </div>
            <span class="badge {{ $step3Done ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                {{ $step3Done ? "{$activePrinters} Printer(s) Ready" : 'Pending' }}
            </span>
        </div>
    </div>

    <!-- Step 4: Set Print Rates & Payment Mode -->
    @php $step4Done = $setupChecklist[3]['done']; @endphp
    <div class="md-card p-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex gap-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 {{ $step4Done ? 'bg-success text-white' : 'bg-dark text-white' }}" style="width: 36px; height: 36px;">
                    {!! $step4Done ? '<i class="bi bi-check-lg"></i>' : '4' !!}
                </div>
                <div>
                    <h5 class="fw-bold mb-1">Step 4: Set Print Rates &amp; Payment Options</h5>
                    <p class="text-muted small mb-2">
                        Review your per-page B&amp;W, Color, Passport Photo, and Aadhaar/PAN sheet pricing, and choose whether customers can pay via <strong>Cash at Counter</strong> and/or <strong>Online UPI</strong>.
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('shop.pricing.index') }}" class="btn btn-outline-primary btn-sm fw-semibold">
                            <i class="bi bi-currency-rupee me-1"></i>Set Print Rates
                        </a>
                        <a href="{{ route('shop.profile.edit') }}#payment-settings" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-wallet2 me-1"></i>Cash / Online Settings
                        </a>
                    </div>
                </div>
            </div>
            <span class="badge {{ $step4Done ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                {{ $step4Done ? 'Configured' : 'Review Needed' }}
            </span>
        </div>
    </div>

    <!-- Step 5: Print Counter QR & Test -->
    @php $step5Done = $setupChecklist[4]['done']; @endphp
    <div class="md-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex gap-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0 {{ $step5Done ? 'bg-success text-white' : 'bg-dark text-white' }}" style="width: 36px; height: 36px;">
                    {!! $step5Done ? '<i class="bi bi-check-lg"></i>' : '5' !!}
                </div>
                <div>
                    <h5 class="fw-bold mb-1">Step 5: Print Your Shop QR Poster &amp; Test an Order</h5>
                    <p class="text-muted small mb-2">
                        Download or print your Shop QR Poster and stick it on your counter. Scan it from your phone to place a quick test print order!
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('shop.qr.poster') }}" target="_blank" class="btn btn-success btn-sm fw-semibold">
                            <i class="bi bi-qr-code me-1"></i>Print Counter QR Poster
                        </a>
                        <a href="{{ $shop->portalUrl() }}" target="_blank" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Open Customer QR Page
                        </a>
                    </div>
                </div>
            </div>
            <span class="badge {{ $step5Done ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                {{ $step5Done ? 'QR Live' : 'QR Paused' }}
            </span>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 rounded-3 bg-white border shadow-sm">
        <div class="small text-muted">
            Need help installing the Agent or setting up printers?
        </div>
        <div class="d-flex gap-2">
            @if(!empty($whatsappUrl))
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-whatsapp me-1"></i>WhatsApp Support
                </a>
            @endif
            <a href="{{ route('shop.help-support') }}" class="btn btn-outline-secondary btn-sm">Help &amp; FAQs</a>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-pk-primary btn-sm fw-semibold px-3">Go to Dashboard</a>
        </div>
    </div>
</div>

<script>
function copySetupLicenseKey() {
    const key = document.getElementById('setupGuideLicenseKey')?.textContent?.trim();
    if (!key) return;
    navigator.clipboard?.writeText(key);
}
</script>
@endsection
