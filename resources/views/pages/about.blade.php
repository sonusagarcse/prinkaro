@extends('layouts.public')

@section('title', 'About ' . ($brandName ?? 'EazyPrynt') . ' – Online Print & Local Pickup Platform')
@section('breadcrumb_name', 'About')
@section('meta_description', 'Learn about ' . ($brandName ?? 'EazyPrynt') . ' — India\'s QR print ordering and online printing platform built for local print pickup, cyber cafes, CSCs, and xerox shops.')
@section('meta_keywords', 'EazyPrynt, About EazyPrynt, EazyPrynt for Print Shops, QR Code Print Ordering Software, Online Printing Platform India')

@push('styles')
<style>
    .team-showcase-wrap {
        background: linear-gradient(180deg, var(--brand-light-blue) 0%, var(--brand-bg) 100%);
        border: 1px solid var(--stone-200);
        border-radius: 24px;
        padding: 3rem 1.5rem;
    }
    .team-eyebrow {
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: 0.78rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--brand-primary-orange);
    }
    .team-heading {
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: clamp(1.9rem, 4vw, 2.65rem);
        font-weight: 800;
        letter-spacing: -0.025em;
        text-transform: uppercase;
        color: var(--brand-primary-blue);
    }
    .team-cards-flex {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 24px;
    }
    .team-portrait-card {
        position: relative;
        width: 100%;
        max-width: 268px;
        aspect-ratio: 4 / 4.7;
        border-radius: 14px;
        overflow: hidden;
        cursor: pointer;
        background: var(--brand-light-blue);
        border: 1px solid var(--stone-200);
        box-shadow: 0 16px 34px -18px rgba(11, 59, 140, 0.35);
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.28s ease, border-color 0.28s ease;
    }
    .team-portrait-card:hover {
        transform: translateY(-6px);
        border-color: var(--brand-primary-orange);
        box-shadow: 0 24px 46px -14px rgba(11, 59, 140, 0.42);
    }
    .team-portrait-card img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center top;
        display: block;
        transition: transform 0.45s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .team-portrait-card:hover img {
        transform: scale(1.05);
    }
    .team-portrait-overlay {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        align-items: center;
        text-align: center;
        padding: 20px 16px 22px;
        background: linear-gradient(
            to top,
            rgba(11, 59, 140, 0.96) 0%,
            rgba(11, 59, 140, 0.80) 27%,
            rgba(25, 118, 255, 0.22) 54%,
            rgba(11, 59, 140, 0) 75%
        );
        color: #fff;
    }
    .team-portrait-name {
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: 1.15rem;
        font-weight: 800;
        line-height: 1.25;
        margin-bottom: 3px;
        text-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);
    }
    .team-portrait-role {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: 0.85rem;
        font-weight: 500;
        color: var(--brand-light-blue);
        line-height: 1.3;
    }
</style>
@endpush

@section('content')
<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <div class="mb-5 text-center">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill mb-3">About {{ $brandName ?? "EazyPrynt" }}</span>
            <h1 class="fw-extrabold mb-3 mx-auto" style="font-weight: 800; font-size: clamp(1.9rem, 3.5vw, 2.75rem); color: var(--brand-primary-blue); max-width: 780px;">
                {{ $site['about_headline'] }}
            </h1>
            <p class="fs-5 mb-0 mx-auto" style="color: var(--stone-600); max-width: 720px;">
                {{ $site['about_subheadline'] }}
            </p>
        </div>

        <div class="row g-4 mb-5">
            <div class="col-md-4">
                <div class="stone-card p-4 h-100 text-center">
                    <i class="bi bi-shield-lock-fill fs-3 mb-2 d-block" style="color: var(--brand-primary-orange);"></i>
                    <h5 class="fw-bold" style="color: var(--brand-primary-blue);">Zero USB &amp; Privacy Risk</h5>
                    <p class="small text-muted mb-0">Customer Aadhaar, PAN, and admit cards are stored in private non-public storage and automatically deleted after your retention window.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stone-card p-4 h-100 text-center">
                    <i class="bi bi-diagram-3-fill fs-3 mb-2 d-block" style="color: var(--brand-primary-orange);"></i>
                    <h5 class="fw-bold" style="color: var(--brand-primary-blue);">Smart Multi-Printer Routing</h5>
                    <p class="small text-muted mb-0">Automatically routes Color vs B&amp;W jobs, balances workload across busy printers, and fails over if a printer goes offline.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stone-card p-4 h-100 text-center">
                    <i class="bi bi-currency-rupee fs-3 mb-2 d-block" style="color: var(--brand-primary-orange);"></i>
                    <h5 class="fw-bold" style="color: var(--brand-primary-blue);">0% Print Commission</h5>
                    <p class="small text-muted mb-0">Simple flat monthly subscription. You keep 100% of every rupee earned from customer prints.</p>
                </div>
            </div>
        </div>

        {{-- Leadership Messages: Founder & CEO + Co-Founder & Head of Business Operations --}}
        <div class="mb-5">
            <div class="mb-4 text-center">
                <span class="badge bg-white text-dark border px-3 py-1 rounded-pill mb-2 small fw-semibold">
                    <i class="bi bi-chat-square-quote me-1" style="color: var(--brand-primary-orange);"></i>Leadership Messages
                </span>
                <h2 class="fw-bold mb-1" style="color: var(--brand-primary-blue);">{{ $site['about_leadership_heading'] ?? 'Leadership & Vision' }}</h2>
                <p class="text-muted small mb-0 mx-auto" style="max-width: 640px;">{{ $site['about_leadership_subheading'] ?? '' }}</p>
            </div>

            <div class="row g-4">
                <div class="col-md-6">
                    <div class="stone-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="text-center mb-3">
                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold mb-2"
                                     style="width: 52px; height: 52px; background: linear-gradient(135deg, var(--brand-primary-blue), var(--brand-blue));">
                                    <i class="bi bi-person-workspace fs-5"></i>
                                </div>
                                @if(!empty(trim((string) ($site['about_ceo_name'] ?? ''))))
                                    <h5 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">{{ $site['about_ceo_name'] }}</h5>
                                    <div class="small fw-semibold" style="color: var(--brand-primary-orange);">{{ $site['about_ceo_role'] ?? 'Founder & CEO' }}</div>
                                @else
                                    <h5 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">{{ $site['about_ceo_role'] ?? 'Founder & CEO' }}</h5>
                                    <div class="small text-muted">Leadership Note</div>
                                @endif
                            </div>
                            <blockquote class="mb-3 ps-3 border-start border-3" style="border-color: var(--brand-primary-orange) !important; color: var(--brand-text); font-size: 0.94rem; line-height: 1.65;">
                                &ldquo;{{ $site['about_ceo_message'] }}&rdquo;
                            </blockquote>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2 pt-2 border-top">
                            <span class="badge bg-light text-dark border fw-medium">Product Vision</span>
                            <span class="badge bg-light text-dark border fw-medium">0% Commission Model</span>
                            <span class="badge bg-light text-dark border fw-medium">Customer Privacy</span>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="stone-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="text-center mb-3">
                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold mb-2"
                                     style="width: 52px; height: 52px; background: linear-gradient(135deg, var(--brand-primary-orange), var(--brand-orange));">
                                    <i class="bi bi-briefcase-fill fs-5"></i>
                                </div>
                                @if(!empty(trim((string) ($site['about_coo_name'] ?? ''))))
                                    <h5 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">{{ $site['about_coo_name'] }}</h5>
                                    <div class="small fw-semibold" style="color: var(--brand-primary-orange);">{{ $site['about_coo_role'] ?? 'Co-Founder & Head of Business Operations' }}</div>
                                @else
                                    <h5 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">{{ $site['about_coo_role'] ?? 'Co-Founder & Head of Business Operations' }}</h5>
                                    <div class="small text-muted">Operations &amp; Partner Success</div>
                                @endif
                            </div>
                            <blockquote class="mb-3 ps-3 border-start border-3" style="border-color: var(--brand-primary-orange) !important; color: var(--brand-text); font-size: 0.94rem; line-height: 1.65;">
                                &ldquo;{{ $site['about_coo_message'] }}&rdquo;
                            </blockquote>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2 pt-2 border-top">
                            <span class="badge bg-light text-dark border fw-medium">Merchant Onboarding &amp; KYC</span>
                            <span class="badge bg-light text-dark border fw-medium">Daily Payout Reliability</span>
                            <span class="badge bg-light text-dark border fw-medium">Partner Support</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Meet The Team Showcase (Auto-centered for 1, 2, 3, or 4 members) --}}
        @php
            $teamMembers = collect([1, 2, 3, 4])->map(function (int $slot) use ($site): ?array {
                $enabled = (string) ($site["about_team_{$slot}_enabled"] ?? '0') === '1';
                $name = trim((string) ($site["about_team_{$slot}_name"] ?? ''));
                $role = trim((string) ($site["about_team_{$slot}_role"] ?? ''));
                $bio = trim((string) ($site["about_team_{$slot}_bio"] ?? ''));
                $imgRel = trim((string) ($site["about_team_{$slot}_image"] ?? "images/team/team-{$slot}.jpg"));

                if (!$enabled || ($name === '' && $role === '')) {
                    return null;
                }

                return [
                    'slot' => $slot,
                    'name' => $name,
                    'role' => $role,
                    'bio' => $bio,
                    'image' => asset($imgRel),
                ];
            })->filter()->values();
        @endphp

        @if($teamMembers->isNotEmpty())
            <div class="team-showcase-wrap mb-5" id="ourTeamSection">
                <div class="text-center mb-4 pb-2">
                    @if(!empty(trim((string) ($site['about_team_eyebrow'] ?? ''))))
                        <div class="team-eyebrow mb-2">{{ $site['about_team_eyebrow'] }}</div>
                    @endif
                    <h2 class="team-heading mb-0">{{ $site['about_team_heading'] ?? 'MEET THE TEAM' }}</h2>
                </div>

                <div class="team-cards-flex" id="teamCardsContainer" data-count="{{ $teamMembers->count() }}">
                    @foreach($teamMembers as $member)
                        <div class="team-portrait-card"
                             role="button"
                             tabindex="0"
                             data-bs-toggle="modal"
                             data-bs-target="#teamMemberModal"
                             data-name="{{ $member['name'] }}"
                             data-role="{{ $member['role'] }}"
                             data-bio="{{ $member['bio'] }}"
                             data-image="{{ $member['image'] }}">
                            <img src="{{ $member['image'] }}" alt="{{ $member['name'] }}">
                            <div class="team-portrait-overlay">
                                <div class="team-portrait-name">{{ $member['name'] }}</div>
                                <div class="team-portrait-role">{{ $member['role'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Interactive Team Member Detail Modal --}}
            <div class="modal fade" id="teamMemberModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <div class="row g-0 align-items-center">
                            <div class="col-sm-5 bg-light" style="min-height: 240px;">
                                <img id="teamModalImg" src="" alt="Team Member" class="w-100 h-100" style="object-fit: cover; min-height: 240px;">
                            </div>
                            <div class="col-sm-7 p-4">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h5 id="teamModalName" class="fw-bold mb-0" style="color: var(--brand-primary-blue);"></h5>
                                        <div id="teamModalRole" class="small fw-semibold" style="color: var(--brand-primary-orange);"></div>
                                    </div>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <p id="teamModalBio" class="small text-muted mb-0 mt-3" style="line-height: 1.65;"></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="dark-panel p-4 p-lg-5 text-center" style="background: linear-gradient(135deg, var(--brand-primary-blue) 0%, #082963 100%); border-color: var(--brand-primary-blue);">
            <h3 class="fw-bold mb-2">Works With Your Existing Hardware</h3>
            <p class="text-white-50 mb-4 mx-auto" style="max-width: 680px;">
                {{ $site['about_hardware_note'] }}
            </p>
            <a href="{{ route('register') }}" class="btn btn-rose px-4 py-2">Start Free Trial</a>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const cards = document.querySelectorAll('.team-portrait-card');
    const modalImg = document.getElementById('teamModalImg');
    const modalName = document.getElementById('teamModalName');
    const modalRole = document.getElementById('teamModalRole');
    const modalBio = document.getElementById('teamModalBio');

    cards.forEach((card) => {
        const populate = () => {
            if (modalImg) {
                modalImg.src = card.dataset.image || '';
                modalImg.alt = card.dataset.name || 'Team Member';
            }
            if (modalName) modalName.textContent = card.dataset.name || '';
            if (modalRole) modalRole.textContent = card.dataset.role || '';
            if (modalBio) modalBio.textContent = card.dataset.bio || 'Building seamless QR printing automation for Indian shops.';
        };
        card.addEventListener('click', populate);
        card.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                card.click();
            }
        });
    });
});
</script>
@endsection
