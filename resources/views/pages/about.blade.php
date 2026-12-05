@extends('layouts.public')

@section('title', 'About ' . ($brandName ?? 'EazyPrynt') . ' – Built for Cyber Cafes & Xerox Shops in India')

@section('content')
<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <div class="mb-5">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-3">About {{ $brandName ?? "EazyPrynt" }}</span>
            <h1 class="fw-extrabold mb-3" style="font-weight: 800; font-size: clamp(1.9rem, 3.5vw, 2.75rem); color: var(--stone-950);">
                {{ $site['about_headline'] }}
            </h1>
            <p class="fs-5 mb-0" style="color: var(--stone-600);">
                {{ $site['about_subheadline'] }}
            </p>
        </div>

        <div class="row g-4 mb-5">
            <div class="col-md-4">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-shield-lock-fill fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h5 class="fw-bold">Zero USB &amp; Privacy Risk</h5>
                    <p class="small text-muted mb-0">Customer Aadhaar, PAN, and admit cards are stored in private non-public storage and automatically deleted after your retention window.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-diagram-3-fill fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h5 class="fw-bold">Smart Multi-Printer Routing</h5>
                    <p class="small text-muted mb-0">Automatically routes Color vs B&amp;W jobs, balances workload across busy printers, and fails over if a printer goes offline.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stone-card p-4 h-100">
                    <i class="bi bi-currency-rupee fs-3 mb-2 d-block" style="color: var(--rose-600);"></i>
                    <h5 class="fw-bold">0% Print Commission</h5>
                    <p class="small text-muted mb-0">Simple flat monthly subscription. You keep 100% of every rupee earned from customer prints.</p>
                </div>
            </div>
        </div>

        <div class="dark-panel p-4 p-lg-5">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <h3 class="fw-bold mb-2">Works With Your Existing Hardware</h3>
                    <p class="text-white-50 mb-0">
                        {{ $site['about_hardware_note'] }}
                    </p>
                </div>
                <div class="col-lg-4 text-lg-end">
                    <a href="{{ route('register') }}" class="btn btn-rose px-4 py-2">Start Free Trial</a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
