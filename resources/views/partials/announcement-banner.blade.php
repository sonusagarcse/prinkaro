@php
    $announcementText = trim((string) ($site['announcement_banner'] ?? ''));
@endphp
@if($announcementText !== '')
    <style>
        .ep-announcement-bar {
            position: relative;
            overflow: hidden;
            z-index: 1031;
            background: linear-gradient(90deg, #0B3B8C 0%, #1976FF 50%, #0B3B8C 100%);
            color: #ffffff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.22);
            box-shadow: inset 0 -1px 0 rgba(255, 255, 255, 0.16), 0 6px 20px -6px rgba(25, 118, 255, 0.55);
        }
        .ep-announcement-bar::after {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 38%;
            background: linear-gradient(105deg, transparent 0%, rgba(255, 255, 255, 0.28) 50%, transparent 100%);
            transform: translateX(-140%);
            animation: epAnnouncementShine 3.6s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes epAnnouncementShine {
            0% { transform: translateX(-140%); }
            55%, 100% { transform: translateX(360%); }
        }
        .ep-announcement-inner {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .ep-announcement-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: rgba(255, 106, 0, 0.22);
            border: 1px solid rgba(255, 138, 61, 0.65);
            color: #FF8A3D;
            flex-shrink: 0;
        }
    </style>
    <div id="epAnnouncementBar" class="ep-announcement-bar text-center py-2 px-3 small fw-semibold">
        <span class="ep-announcement-inner">
            <span class="ep-announcement-badge"><i class="bi bi-megaphone-fill" style="font-size: 0.72rem;"></i></span>
            <span>{{ $announcementText }}</span>
        </span>
    </div>
@endif
