@props([
    'site' => [],
    'brandName' => 'EazyPrynt',
])

@php
    $demoShop = $site['demo_shop_name'] ?? 'Imamganj Digital Cafe';
    $demoFile = $site['demo_file_name'] ?? 'admit_card.pdf';
    $demoAmount = $site['demo_amount'] ?? '4';
@endphp

<div id="epHeroShowcase" class="ep-hero-showcase" aria-label="{{ $brandName }} Live Counter Control Center">
    <style>
        .ep-hero-showcase {
            position: relative;
            background: #ffffff;
            border: 1px solid rgba(11, 59, 140, 0.14);
            border-radius: 22px;
            box-shadow:
                0 24px 54px -22px rgba(11, 59, 140, 0.24),
                0 8px 20px -10px rgba(25, 118, 255, 0.14);
            overflow: hidden;
        }
        .ep-hs-topbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding: 12px 18px;
            background: linear-gradient(90deg, #0B3B8C 0%, #1552ba 100%);
            color: #fff;
        }
        .ep-hs-dot-live {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: #22c55e;
            box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.25);
            animation: epPulseDot 1.8s ease-in-out infinite;
        }
        @keyframes epPulseDot {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.22); opacity: 0.78; }
        }
        .ep-hs-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 12px 16px 0;
            background: #f8faff;
            border-bottom: 1px solid #e4ecfb;
        }
        .ep-hs-tab {
            border: 1px solid transparent;
            background: transparent;
            color: #4b5563;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 8px 13px;
            border-radius: 10px 10px 0 0;
            border-bottom: 2px solid transparent;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .ep-hs-tab:hover {
            color: #0B3B8C;
            background: rgba(25, 118, 255, 0.06);
        }
        .ep-hs-tab.is-active {
            background: #ffffff;
            color: #0B3B8C;
            border-color: #e4ecfb;
            border-bottom-color: #FF6A00;
        }
        .ep-hs-tab.is-active i {
            color: #FF6A00;
        }
        .ep-hs-body {
            padding: 18px;
            min-height: 292px;
            background: #ffffff;
        }
        .ep-hs-panel {
            display: none;
            animation: epPanelFade 0.25s ease;
        }
        .ep-hs-panel.is-active {
            display: block;
        }
        @keyframes epPanelFade {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .ep-hs-kpi {
            background: #f8faff;
            border: 1px solid #e4ecfb;
            border-radius: 12px;
            padding: 10px 12px;
        }
        .ep-hs-job-row {
            background: #ffffff;
            border: 1px solid #e4ecfb;
            border-left: 3px solid #FF6A00;
            border-radius: 12px;
            padding: 11px 13px;
        }
        .ep-hs-progress-track {
            height: 5px;
            background: #e8f1ff;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 8px;
        }
        .ep-hs-progress-bar {
            height: 100%;
            width: 68%;
            background: linear-gradient(90deg, #1976FF, #FF6A00);
            border-radius: 999px;
            animation: epPrintSweep 2.4s ease-in-out infinite;
        }
        @keyframes epPrintSweep {
            0% { width: 22%; }
            60% { width: 88%; }
            100% { width: 22%; }
        }
        .ep-hs-passport-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 5px;
            background: #fff;
            border: 1px dashed #93b4f5;
            border-radius: 10px;
            padding: 8px;
        }
        .ep-hs-passport-slot {
            aspect-ratio: 3 / 3.6;
            border-radius: 5px;
            background: linear-gradient(160deg, #e8f1ff 0%, #cfe0ff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0B3B8C;
            font-size: 0.72rem;
        }
        .ep-hs-id-box {
            border: 1px solid #dbe6f7;
            border-radius: 10px;
            background: linear-gradient(135deg, #f8faff, #eef4ff);
            padding: 9px 12px;
        }
        .ep-hs-wave {
            display: inline-flex;
            align-items: flex-end;
            gap: 3px;
            height: 16px;
        }
        .ep-hs-wave span {
            width: 3px;
            background: #FF6A00;
            border-radius: 999px;
            height: 6px;
            transition: height 0.2s ease;
        }
        .ep-hs-wave.is-speaking span {
            animation: epVoiceWave 0.65s ease-in-out infinite alternate;
        }
        .ep-hs-wave.is-speaking span:nth-child(2) { animation-delay: 0.12s; }
        .ep-hs-wave.is-speaking span:nth-child(3) { animation-delay: 0.24s; }
        .ep-hs-wave.is-speaking span:nth-child(4) { animation-delay: 0.36s; }
        @keyframes epVoiceWave {
            from { height: 5px; }
            to { height: 16px; }
        }
        .ep-hs-play-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #FF6A00;
            color: #ffffff;
            border: 0;
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 0.72rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.2s ease, transform 0.15s ease;
        }
        .ep-hs-play-btn:hover {
            background: #e55f00;
            transform: translateY(-1px);
        }
        .ep-hs-play-btn.is-playing {
            background: #0B3B8C;
        }
    </style>

    {{-- Top Window Header --}}
    <div class="ep-hs-topbar">
        <div class="d-flex align-items-center gap-2 small fw-bold">
            <span class="ep-hs-dot-live"></span>
            <span>{{ $demoShop }}</span>
        </div>
        <span class="badge rounded-pill" style="background: rgba(255, 255, 255, 0.14); color: #e8f1ff; font-size: 0.68rem;">
            <i class="bi bi-pc-display me-1"></i>Agent Online
        </span>
    </div>

    {{-- Interactive Feature Switcher Tabs --}}
    <div class="ep-hs-tabs" role="tablist" aria-label="Shop Features Preview">
        <button type="button" class="ep-hs-tab is-active" data-hs-tab="0" role="tab" aria-selected="true">
            <i class="bi bi-speedometer2"></i><span>Live Counter</span>
        </button>
        <button type="button" class="ep-hs-tab" data-hs-tab="1" role="tab" aria-selected="false">
            <i class="bi bi-person-vcard"></i><span>Passport &amp; ID Studio</span>
        </button>
        <button type="button" class="ep-hs-tab" data-hs-tab="2" role="tab" aria-selected="false">
            <i class="bi bi-volume-up-fill"></i><span>Routing &amp; Voice</span>
        </button>
    </div>

    <div class="ep-hs-body">
        {{-- Panel 0: Live Counter & Earnings --}}
        <div class="ep-hs-panel is-active" data-hs-panel="0">
            <div class="row g-2 mb-3">
                <div class="col-4">
                    <div class="ep-hs-kpi">
                        <div class="text-muted" style="font-size: 0.68rem;">Today UPI</div>
                        <div class="fw-extrabold fs-6" style="color: #0B3B8C;">₹1,840</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="ep-hs-kpi">
                        <div class="text-muted" style="font-size: 0.68rem;">Cash Approved</div>
                        <div class="fw-extrabold fs-6 text-success">₹620</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="ep-hs-kpi">
                        <div class="text-muted" style="font-size: 0.68rem;">Commission</div>
                        <div class="fw-extrabold fs-6" style="color: #FF6A00;">0%</div>
                    </div>
                </div>
            </div>

            <div class="ep-hs-job-row mb-2">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="rounded-2 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                              style="width: 32px; height: 32px; background: #e8f1ff; color: #0B3B8C;">
                            <i class="bi bi-file-earmark-pdf-fill"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="fw-bold small text-dark text-truncate">{{ $demoFile }}</div>
                            <div class="text-muted" style="font-size: 0.7rem;">B&amp;W &bull; 2 Copies &bull; HP LaserJet 1020</div>
                        </div>
                    </div>
                    <div class="text-end flex-shrink-0">
                        <span class="badge bg-success-subtle text-success" style="font-size: 0.68rem;">UPI Paid ₹{{ $demoAmount }}</span>
                        <div class="text-primary fw-semibold mt-1" style="font-size: 0.66rem;">Printing Now...</div>
                    </div>
                </div>
                <div class="ep-hs-progress-track">
                    <div class="ep-hs-progress-bar"></div>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center px-2 pt-2 small text-muted" style="font-size: 0.74rem;">
                <span><i class="bi bi-shield-check text-success me-1"></i>Files auto-deleted after 24h</span>
                <span class="fw-semibold" style="color: #0B3B8C;">No Pendrive / WhatsApp</span>
            </div>
        </div>

        {{-- Panel 1: Passport Photo & Aadhaar/PAN Studio --}}
        <div class="ep-hs-panel" data-hs-panel="1">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-bold" style="color: #0B3B8C;">Customer Self-Service Photo &amp; ID Tool</span>
                <span class="badge rounded-pill" style="background: rgba(255, 106, 0, 0.12); color: #FF6A00; font-size: 0.68rem;">Zero Editing Needed</span>
            </div>
            <div class="row g-2 align-items-stretch mb-2">
                <div class="col-6">
                    <div class="p-2 rounded-3 border h-100" style="background: #f8faff;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold" style="font-size: 0.72rem; color: #0B3B8C;">8 Passport Sheet</span>
                            <span class="badge bg-white text-dark border" style="font-size: 0.62rem;">A4 Ready</span>
                        </div>
                        <div class="ep-hs-passport-grid">
                            @for($i = 0; $i < 8; $i++)
                                <div class="ep-hs-passport-slot"><i class="bi bi-person-fill"></i></div>
                            @endfor
                        </div>
                    </div>
                </div>
                <div class="col-6 d-flex flex-column gap-2">
                    <div class="ep-hs-id-box flex-grow-1 d-flex flex-column justify-content-between">
                        <div class="fw-bold" style="font-size: 0.72rem; color: #0B3B8C;">
                            <i class="bi bi-credit-card-2-front me-1 text-primary"></i>Aadhaar / PAN Sheet
                        </div>
                        <div class="my-2 d-flex gap-2">
                            <div class="flex-fill rounded border bg-white p-1 text-center" style="font-size: 0.62rem; color: #4b5563;">Front</div>
                            <div class="flex-fill rounded border bg-white p-1 text-center" style="font-size: 0.62rem; color: #4b5563;">Back</div>
                        </div>
                        <div class="text-success fw-semibold" style="font-size: 0.66rem;">
                            <i class="bi bi-check-circle-fill me-1"></i>1-Page Print Layout
                        </div>
                    </div>
                    <div class="p-2 rounded-3 border bg-white small text-muted" style="font-size: 0.68rem;">
                        <i class="bi bi-crop text-primary me-1"></i>Customer crops &amp; previews before paying
                    </div>
                </div>
            </div>
        </div>

        {{-- Panel 2: Smart Multi-Printer Routing & Hindi Voice Alerts --}}
        <div class="ep-hs-panel" data-hs-panel="2">
            <div class="mb-2 d-flex justify-content-between align-items-center">
                <span class="small fw-bold" style="color: #0B3B8C;">Smart Printer Routing</span>
                <span class="badge bg-success-subtle text-success" style="font-size: 0.68rem;">Auto Failover ON</span>
            </div>

            <div class="d-flex flex-column gap-2 mb-3">
                <div class="p-2 rounded-3 border bg-light d-flex justify-content-between align-items-center small" style="font-size: 0.76rem;">
                    <span><i class="bi bi-file-earmark-text text-dark me-1"></i>B&amp;W Docs &rarr; <strong>HP LaserJet 1020</strong></span>
                    <span class="badge bg-success">Online</span>
                </div>
                <div class="p-2 rounded-3 border bg-light d-flex justify-content-between align-items-center small" style="font-size: 0.76rem;">
                    <span><i class="bi bi-palette-fill text-primary me-1"></i>Color / Photo &rarr; <strong>Epson L3250</strong></span>
                    <span class="badge bg-success">Online</span>
                </div>
            </div>

            <div class="p-3 rounded-3 border" style="background: linear-gradient(135deg, #fff7ed 0%, #f8faff 100%); border-color: rgba(255, 106, 0, 0.25) !important;">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="fw-bold small" style="color: #FF6A00;"><i class="bi bi-megaphone-fill me-1"></i>Hindi Voice Alert</span>
                    <div class="d-inline-flex align-items-center gap-2">
                        <div id="epHsVoiceWave" class="ep-hs-wave" aria-hidden="true">
                            <span></span><span style="height: 11px;"></span><span style="height: 8px;"></span><span style="height: 12px;"></span>
                        </div>
                        <button type="button" id="epHsPlayVoiceBtn" class="ep-hs-play-btn" aria-label="Play voice alert sample">
                            <i class="bi bi-play-fill"></i><span>Play</span>
                        </button>
                    </div>
                </div>
                <div class="small fw-semibold text-dark" style="font-size: 0.82rem;">
                    &ldquo;Easy Print par ₹40, ऑनलाइन पेमेंट प्राप्त हुए।&rdquo;
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const root = document.getElementById('epHeroShowcase');
            if (!root) return;
            const tabs = Array.from(root.querySelectorAll('.ep-hs-tab'));
            const panels = Array.from(root.querySelectorAll('.ep-hs-panel'));
            if (!tabs.length) return;

            const playBtn = document.getElementById('epHsPlayVoiceBtn');
            const waveEl = document.getElementById('epHsVoiceWave');
            let idx = 0;
            let timer = null;
            let isSpeaking = false;

            const setPlayingState = (playing) => {
                isSpeaking = playing;
                if (waveEl) waveEl.classList.toggle('is-speaking', playing);
                if (playBtn) {
                    playBtn.classList.toggle('is-playing', playing);
                    playBtn.innerHTML = playing
                        ? '<i class="bi bi-stop-fill"></i><span>Stop</span>'
                        : '<i class="bi bi-play-fill"></i><span>Play</span>';
                }
            };

            const stopSpeech = () => {
                try {
                    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
                } catch (e) {}
                setPlayingState(false);
            };

            const pickBestVoice = (langPrefix) => {
                try {
                    const voices = window.speechSynthesis.getVoices() || [];
                    const exact = voices.filter(v => (v.lang || '').toLowerCase() === `${langPrefix}-in`);
                    const pool = exact.length ? exact : voices.filter(v => (v.lang || '').toLowerCase().startsWith(langPrefix));
                    if (!pool.length) return null;
                    return pool.find(v => /google|swara|madhur|neerja|natural|online/i.test(v.name || '')) || pool[0];
                } catch (e) {
                    return null;
                }
            };

            if ('speechSynthesis' in window && window.speechSynthesis.onvoiceschanged !== undefined) {
                window.speechSynthesis.onvoiceschanged = () => {
                    pickBestVoice('hi');
                    pickBestVoice('en');
                };
            }

            const playChime = () => {
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (!AudioCtx) return;
                    const ctx = new AudioCtx();
                    const now = ctx.currentTime;
                    [[880, 0, 0.14], [1174.66, 0.11, 0.18]].forEach(([freq, delay, dur]) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(freq, now + delay);
                        gain.gain.setValueAtTime(0.001, now + delay);
                        gain.gain.exponentialRampToValueAtTime(0.14, now + delay + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + delay + dur);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + delay);
                        osc.stop(now + delay + dur + 0.02);
                    });
                } catch (e) {}
            };

            const speakSample = () => {
                if (isSpeaking) {
                    stopSpeech();
                    startAuto();
                    return;
                }
                if (timer) clearInterval(timer);
                playChime();
                setPlayingState(true);

                try {
                    if (!('speechSynthesis' in window)) {
                        setTimeout(() => setPlayingState(false), 2000);
                        return;
                    }
                    window.speechSynthesis.cancel();
                    setTimeout(() => {
                        try {
                            const hiVoice = pickBestVoice('hi');
                            const enVoice = pickBestVoice('en');

                            if (hiVoice) {
                                const uBrand = new SpeechSynthesisUtterance('Easy Print');
                                if (enVoice) uBrand.voice = enVoice;
                                uBrand.lang = enVoice?.lang || 'en-IN';
                                uBrand.rate = 0.96;
                                uBrand.pitch = 1.02;

                                const uHindi = new SpeechSynthesisUtterance('पर 40 रुपये, ऑनलाइन पेमेंट प्राप्त हुए।');
                                uHindi.voice = hiVoice;
                                uHindi.lang = hiVoice.lang || 'hi-IN';
                                uHindi.rate = 0.98;
                                uHindi.pitch = 1.0;
                                uHindi.onend = () => { setPlayingState(false); startAuto(); };
                                uHindi.onerror = () => { setPlayingState(false); startAuto(); };

                                window.speechSynthesis.speak(uBrand);
                                window.speechSynthesis.speak(uHindi);
                            } else {
                                const uFallback = new SpeechSynthesisUtterance('Easy Print par 40 rupaye, online payment prapt hue.');
                                if (enVoice) uFallback.voice = enVoice;
                                uFallback.lang = enVoice?.lang || 'en-IN';
                                uFallback.rate = 0.95;
                                uFallback.onend = () => { setPlayingState(false); startAuto(); };
                                uFallback.onerror = () => { setPlayingState(false); startAuto(); };
                                window.speechSynthesis.speak(uFallback);
                            }
                        } catch (e) {
                            setPlayingState(false);
                        }
                    }, 220);
                } catch (e) {
                    setPlayingState(false);
                }
            };

            if (playBtn) {
                playBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    speakSample();
                });
            }

            const activate = (nextIdx) => {
                idx = nextIdx;
                tabs.forEach((t, i) => {
                    const active = i === idx;
                    t.classList.toggle('is-active', active);
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                panels.forEach((p, i) => p.classList.toggle('is-active', i === idx));
            };

            const startAuto = () => {
                if (timer) clearInterval(timer);
                if (isSpeaking) return;
                timer = setInterval(() => activate((idx + 1) % tabs.length), 4500);
            };

            tabs.forEach((tab, i) => {
                tab.addEventListener('click', () => {
                    if (isSpeaking && i !== 2) stopSpeech();
                    activate(i);
                    startAuto();
                });
            });

            root.addEventListener('mouseenter', () => { if (timer) clearInterval(timer); });
            root.addEventListener('mouseleave', startAuto);
            startAuto();
        })();
    </script>
</div>
