@php
    $variant = $variant ?? 'light'; // 'light' | 'dark'
    $justify = $justify ?? 'start';
    $siteData = $site ?? \App\Services\SiteSettingsService::getFrontendSettings();

    $channels = [
        [
            'label' => 'YouTube',
            'icon' => 'bi-youtube',
            'url' => \App\Services\SiteSettingsService::safeExternalUrl($siteData['social_youtube_url'] ?? null),
            'color' => '#FF0000',
        ],
        [
            'label' => 'Instagram',
            'icon' => 'bi-instagram',
            'url' => \App\Services\SiteSettingsService::safeExternalUrl($siteData['social_instagram_url'] ?? null),
            'color' => '#E4405F',
        ],
        [
            'label' => 'Facebook',
            'icon' => 'bi-facebook',
            'url' => \App\Services\SiteSettingsService::safeExternalUrl($siteData['social_facebook_url'] ?? null),
            'color' => '#1877F2',
        ],
        [
            'label' => 'X (Twitter)',
            'icon' => 'bi-twitter-x',
            'url' => \App\Services\SiteSettingsService::safeExternalUrl($siteData['social_x_url'] ?? null),
            'color' => $variant === 'dark' ? '#FFFFFF' : '#111827',
        ],
    ];
@endphp
<div class="d-inline-flex flex-wrap align-items-center justify-content-{{ $justify }} gap-2 ep-social-links">
    @foreach($channels as $ch)
        @if($ch['url'])
            <a href="{{ $ch['url'] }}"
               target="_blank"
               rel="noopener noreferrer"
               aria-label="{{ $ch['label'] }}"
               title="{{ $ch['label'] }}"
               class="d-inline-flex align-items-center justify-content-center rounded-circle text-decoration-none border"
               style="width: 34px; height: 34px; color: {{ $ch['color'] }}; background: {{ $variant === 'dark' ? 'rgba(255,255,255,0.1)' : '#ffffff' }}; border-color: {{ $variant === 'dark' ? 'rgba(255,255,255,0.22)' : '#e2e8f0' }} !important;">
                <i class="bi {{ $ch['icon'] }}"></i>
            </a>
        @else
            <span
               aria-label="{{ $ch['label'] }}"
               title="{{ $ch['label'] }}"
               class="d-inline-flex align-items-center justify-content-center rounded-circle border opacity-75"
               style="width: 34px; height: 34px; color: {{ $ch['color'] }}; background: {{ $variant === 'dark' ? 'rgba(255,255,255,0.08)' : '#f8fafc' }}; border-color: {{ $variant === 'dark' ? 'rgba(255,255,255,0.18)' : '#e2e8f0' }} !important;">
                <i class="bi {{ $ch['icon'] }}"></i>
            </span>
        @endif
    @endforeach
</div>
