@props([
    'site' => [],
    'brandName' => 'EazyPrynt',
])

@php
    $demoFile = $site['demo_file_name'] ?? 'admit_card.pdf';
    $demoAmount = $site['demo_amount'] ?? '4';
    $resolvedBrand = $brandName ?? 'EazyPrynt';
@endphp

<div id="epHeroShowcase" class="ep-hero-stage" aria-label="{{ $resolvedBrand }} Live 3D Workflow Showcase">
    <style>
        .ep-hero-stage {
            position: relative;
            width: 100%;
            min-height: 440px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .ep-hero-stage::before {
            content: '';
            position: absolute;
            inset: 6% 8%;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(25, 118, 255, 0.14) 0%, rgba(255, 106, 0, 0.08) 45%, transparent 72%);
            pointer-events: none;
            z-index: 0;
        }
        .ep-hero-3d-anchor {
            position: relative;
            width: 100%;
            max-width: 560px;
            height: 440px;
            margin: 0 auto;
            z-index: 1;
            pointer-events: none;
        }
        @media (max-width: 991.98px) {
            .ep-hero-stage {
                min-height: 280px;
            }
            .ep-hero-3d-anchor {
                height: 280px;
            }
        }
        @media (max-width: 420px) {
            .ep-hero-stage {
                min-height: 236px;
            }
            .ep-hero-3d-anchor {
                height: 236px;
            }
        }
        /* Reduced-motion / JS-disabled static preview inside Hero anchor */
        .ep-hero-reduced-fallback {
            display: none;
            width: 100%;
            max-width: 320px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid #dbe6f7;
            border-radius: 20px;
            padding: 18px;
            text-align: center;
            box-shadow: 0 18px 40px rgba(11, 59, 140, 0.14);
        }
        @media (prefers-reduced-motion: reduce) {
            .ep-hero-reduced-fallback {
                display: block;
            }
        }
    </style>

    {{-- Exact Hero landing anchor where #pj3dViewport sits at scrollY=0 before flying down on scroll --}}
    <div id="epHero3dAnchor" class="ep-hero-3d-anchor">
        <div class="ep-hero-reduced-fallback">
            <div class="small fw-bold text-primary mb-2">{{ $resolvedBrand }} &bull; Scan to Print</div>
            <i class="bi bi-qr-code-scan display-5 text-primary d-block mb-2"></i>
            <div class="small text-muted">{{ $demoFile }} &bull; UPI Paid ₹{{ $demoAmount }}</div>
        </div>
    </div>
</div>
