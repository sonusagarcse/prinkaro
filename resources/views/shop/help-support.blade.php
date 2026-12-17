@extends('layouts.shop')

@section('title', 'Help & Support – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1">Help &amp; Support</h3>
            <p class="text-muted small mb-0">Get instant WhatsApp assistance or browse common answers for your shop operations.</p>
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4 h-100">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success bg-opacity-10 text-success" style="width: 48px; height: 48px;">
                        <i class="bi bi-whatsapp fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0">WhatsApp Support</h5>
                        <div class="text-muted small">Direct partner helpdesk</div>
                    </div>
                </div>

                @if(!empty($whatsappNumber))
                    <div class="mb-2 small">
                        <span class="text-muted">WhatsApp Number:</span>
                        <div class="fw-semibold fs-6">{{ $whatsappNumber }}</div>
                    </div>
                @endif

                @if(!empty($supportHours))
                    <div class="mb-3 small text-muted">
                        <i class="bi bi-clock me-1"></i> {{ $supportHours }}
                    </div>
                @endif

                @if(!empty($whatsappUrl))
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-success w-100 fw-semibold py-2 mb-3">
                        <i class="bi bi-whatsapp me-2"></i>Chat on WhatsApp
                    </a>
                @else
                    <div class="alert alert-warning small mb-3">
                        WhatsApp support number is not configured yet by Admin.
                    </div>
                @endif

                @if(!empty($supportEmail))
                    <div class="border-top pt-3 small text-muted">
                        <div>Email Support:</div>
                        <a href="mailto:{{ $supportEmail }}" class="fw-semibold text-decoration-none">{{ $supportEmail }}</a>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-1"><i class="bi bi-question-circle text-primary me-2"></i>Frequently Asked Questions</h5>
                <p class="text-muted small mb-3">Quick solutions for Windows Print Agent, QR orders, payments, and account settings.</p>

                @if(count($faqs) > 0)
                    <div class="accordion" id="shopHelpFaqAccordion">
                        @foreach($faqs as $idx => $faq)
                            <div class="accordion-item">
                                <h2 class="accordion-header" id="shopFaqHeading{{ $idx }}">
                                    <button class="accordion-button {{ $idx === 0 ? '' : 'collapsed' }} fw-semibold"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#shopFaqCollapse{{ $idx }}"
                                            aria-expanded="{{ $idx === 0 ? 'true' : 'false' }}"
                                            aria-controls="shopFaqCollapse{{ $idx }}">
                                        {{ $faq['question'] }}
                                    </button>
                                </h2>
                                <div id="shopFaqCollapse{{ $idx }}"
                                     class="accordion-collapse collapse {{ $idx === 0 ? 'show' : '' }}"
                                     aria-labelledby="shopFaqHeading{{ $idx }}"
                                     data-bs-parent="#shopHelpFaqAccordion">
                                    <div class="accordion-body text-secondary small" style="white-space: pre-line;">{{ $faq['answer'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-4 text-muted small">
                        No FAQs have been published yet. Please reach out via WhatsApp Support for assistance.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
