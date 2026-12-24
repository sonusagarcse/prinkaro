{{-- Self-contained Christmas Festive Module (safe to disable via config/festive.php or remove anytime) --}}
<style>
    /* Festive Fairy Lights Garland */
    .pk-xmas-garland {
        position: relative;
        width: 100%;
        background: linear-gradient(90deg, #7f1d1d 0%, #991b1b 32%, #14532d 68%, #0f3d24 100%);
        color: #fff;
        font-size: 0.82rem;
        z-index: 1045;
        border-bottom: 1px solid rgba(254, 240, 138, 0.28);
        overflow: hidden;
    }
    .pk-xmas-garland * {
        box-sizing: border-box;
    }
    .pk-xmas-lights {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 6px;
        padding: 0 10px;
        height: 10px;
        pointer-events: none;
        opacity: 0.95;
        overflow: hidden;
    }
    .pk-xmas-bulb {
        width: 7px;
        height: 9px;
        flex-shrink: 0;
        border-radius: 50% 50% 45% 45%;
        display: inline-block;
        animation: pkXmasTwinkle 1.8s ease-in-out infinite alternate;
    }
    .pk-xmas-bulb:nth-child(4n+1) { background: #fde047; box-shadow: 0 0 8px #fde047; animation-delay: 0s; }
    .pk-xmas-bulb:nth-child(4n+2) { background: #fb7185; box-shadow: 0 0 8px #fb7185; animation-delay: 0.45s; }
    .pk-xmas-bulb:nth-child(4n+3) { background: #4ade80; box-shadow: 0 0 8px #4ade80; animation-delay: 0.9s; }
    .pk-xmas-bulb:nth-child(4n+4) { background: #60a5fa; box-shadow: 0 0 8px #60a5fa; animation-delay: 1.35s; }

    .pk-xmas-inner {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 6px 10px;
        padding: 6px 42px 8px 14px;
        text-align: center;
        line-height: 1.35;
        position: relative;
    }
    .pk-xmas-pill {
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(254, 240, 138, 0.45);
        color: #fef08a;
        font-weight: 700;
        font-size: 0.68rem;
        padding: 2px 9px;
        border-radius: 999px;
        letter-spacing: 0.04em;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .pk-xmas-msg {
        min-width: 0;
        word-break: break-word;
    }
    .pk-xmas-close {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: rgba(255, 255, 255, 0.16);
        border: 0;
        color: #fff;
        width: 24px;
        height: 24px;
        border-radius: 999px;
        font-size: 14px;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .pk-xmas-close:hover {
        background: rgba(255, 255, 255, 0.28);
    }

    @media (max-width: 640px) {
        .pk-xmas-garland {
            font-size: 0.74rem;
        }
        .pk-xmas-bulb:nth-child(n+17) {
            display: none;
        }
        .pk-xmas-inner {
            flex-direction: column;
            align-items: center;
            gap: 4px;
            padding: 6px 38px 8px 14px;
        }
        .pk-xmas-pill {
            font-size: 0.64rem;
            padding: 2px 8px;
        }
        .pk-xmas-close {
            top: 8px;
            right: 8px;
            transform: none;
            width: 22px;
            height: 22px;
            font-size: 13px;
        }
    }

    /* Santa Cap Badge on Brand Logo / Portal Avatar */
    .pk-xmas-hat-host {
        position: relative !important;
        overflow: visible !important;
    }
    .pk-xmas-hat {
        position: absolute;
        top: -11px;
        left: -9px;
        width: 26px;
        height: 22px;
        pointer-events: none;
        transform: rotate(-18deg);
        z-index: 5;
        filter: drop-shadow(0 2px 3px rgba(0, 0, 0, 0.2));
    }

    /* Non-blocking Canvas Snowfall */
    #pkChristmasSnow {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        z-index: 1060;
    }

    @keyframes pkXmasTwinkle {
        0% { opacity: 0.5; transform: scale(0.92); }
        100% { opacity: 1; transform: scale(1.08); }
    }

    @media (prefers-reduced-motion: reduce) {
        .pk-xmas-bulb { animation: none; }
        #pkChristmasSnow { display: none !important; }
    }
</style>

<canvas id="pkChristmasSnow" aria-hidden="true"></canvas>

<script>
(function initChristmasFestiveModule() {
    if (window.__pkChristmasLoaded) return;
    window.__pkChristmasLoaded = true;

    const STORAGE_KEY = 'pk_xmas_2026_dismissed';
    const pkNavbar = document.getElementById('pkNavbar');

    // 1. Insert Festive Garland Banner at very top (unless dismissed this session)
    if (!sessionStorage.getItem(STORAGE_KEY)) {
        const banner = document.createElement('div');
        banner.className = 'pk-xmas-garland';
        banner.setAttribute('role', 'region');
        banner.setAttribute('aria-label', 'Christmas Greeting');
        if (pkNavbar) {
            banner.style.marginTop = '-10px';
            banner.style.marginBottom = '6px';
        }

        const lights = document.createElement('div');
        lights.className = 'pk-xmas-lights';
        const bulbCount = window.innerWidth < 640 ? 16 : 32;
        for (let i = 0; i < bulbCount; i++) {
            const bulb = document.createElement('span');
            bulb.className = 'pk-xmas-bulb';
            lights.appendChild(bulb);
        }

        const inner = document.createElement('div');
        inner.className = 'pk-xmas-inner';

        const pill = document.createElement('span');
        pill.className = 'pk-xmas-pill';
        pill.textContent = 'MERRY CHRISTMAS';

        const text = document.createElement('span');
        text.className = 'pk-xmas-msg';
        text.innerHTML = 'Warm holiday wishes from <strong>{{ e($brandName ?? "EazyPrynt") }}</strong> — fast QR printing &amp; zero queues all season! 🎄✨';

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'pk-xmas-close';
        closeBtn.setAttribute('aria-label', 'Close holiday banner');
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', function () {
            sessionStorage.setItem(STORAGE_KEY, '1');
            banner.remove();
        });

        inner.appendChild(pill);
        inner.appendChild(text);
        inner.appendChild(closeBtn);
        banner.appendChild(lights);
        banner.appendChild(inner);
        if (pkNavbar) {
            pkNavbar.insertBefore(banner, pkNavbar.firstChild);
        } else {
            document.body.insertBefore(banner, document.body.firstChild);
        }
    }

    // 2. Attach Mini Santa Hat SVG gently on Public Navbar Logo or Customer Portal Shop Avatar
    const santaSvg = '<svg class="pk-xmas-hat" viewBox="0 0 36 30" aria-hidden="true">'
        + '<path d="M5 21 C8 9, 19 3, 30 9 C24 12, 22 16, 23 21 Z" fill="#dc2626"/>'
        + '<circle cx="31" cy="10" r="3.6" fill="#ffffff"/>'
        + '<rect x="3" y="19" width="22" height="5.5" rx="2.7" fill="#ffffff"/>'
        + '</svg>';

    const hatHost = document.querySelector('header.cool-topbar .shop-avatar')
        || document.querySelector('#pkNavbar .navbar-brand .brand-mark')
        || document.querySelector('#pkNavbar .navbar-brand')
        || document.querySelector('nav.nav-stone .navbar-brand .brand-mark')
        || document.querySelector('nav.nav-stone .navbar-brand');

    if (hatHost && !hatHost.querySelector('.pk-xmas-hat')) {
        hatHost.classList.add('pk-xmas-hat-host');
        hatHost.insertAdjacentHTML('afterbegin', santaSvg);
    }

    // 3. Lightweight 60fps Click-Through Snowfall (respects prefers-reduced-motion)
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const canvas = document.getElementById('pkChristmasSnow');
    if (prefersReduced || !canvas || !canvas.getContext) return;

    const ctx = canvas.getContext('2d');
    let width = 0;
    let height = 0;
    const isMobile = window.innerWidth < 768;
    const flakeCount = isMobile ? 24 : 46;
    const flakes = [];

    function resize() {
        width = canvas.width = window.innerWidth;
        height = canvas.height = window.innerHeight;
    }

    function makeFlake(randomY) {
        return {
            x: Math.random() * width,
            y: randomY ? Math.random() * height : -10,
            r: 1.5 + Math.random() * 2.8,
            speedY: 0.45 + Math.random() * 0.95,
            drift: (Math.random() - 0.5) * 0.4,
            phase: Math.random() * Math.PI * 2,
            alpha: 0.35 + Math.random() * 0.45,
        };
    }

    resize();
    for (let i = 0; i < flakeCount; i++) {
        flakes.push(makeFlake(true));
    }

    window.addEventListener('resize', resize, { passive: true });

    let paused = false;
    document.addEventListener('visibilitychange', function () {
        paused = document.hidden;
    });

    function tick() {
        if (!paused) {
            ctx.clearRect(0, 0, width, height);
            for (let i = 0; i < flakes.length; i++) {
                const f = flakes[i];
                f.phase += 0.015;
                f.y += f.speedY;
                f.x += f.drift + Math.sin(f.phase) * 0.28;

                if (f.y > height + 10) {
                    flakes[i] = makeFlake(false);
                    continue;
                }
                if (f.x > width + 8) f.x = -8;
                if (f.x < -8) f.x = width + 8;

                ctx.beginPath();
                ctx.arc(f.x, f.y, f.r + 0.8, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(147, 197, 253, ' + (f.alpha * 0.45) + ')';
                ctx.fill();

                ctx.beginPath();
                ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(255, 255, 255, ' + f.alpha + ')';
                ctx.fill();
            }
        }
        requestAnimationFrame(tick);
    }

    requestAnimationFrame(tick);
})();
</script>
