(function (global) {
    'use strict';

    function clamp01(v) {
        return Math.max(0, Math.min(1, v));
    }

    function lerp(a, b, t) {
        return a + (b - a) * clamp01(t);
    }

    function smoothstep(edge0, edge1, x) {
        const t = clamp01((x - edge0) / (edge1 - edge0));
        return t * t * (3 - 2 * t);
    }

    function initPrintingJourney() {
        const pinContainer = document.getElementById('pj3dPinContainer');
        const stage = document.getElementById('pj3dStage');
        const fallback = document.getElementById('pj3dFallback');
        const heroAnchor = document.getElementById('epHero3dAnchor');
        const targetSlot = document.getElementById('pj3dTargetSlot');
        const flightPortal = document.getElementById('pj3dFlightPortal');
        const viewport = document.getElementById('pj3dViewport');

        const standee = document.getElementById('pj3dStandee');
        const scanLaser = document.getElementById('pj3dScanLaser');
        const phoneLaser = document.getElementById('pj3dPhoneLaser');
        const scanBadge = document.getElementById('pj3dScanBadge');
        const doc = document.getElementById('pj3dDoc');
        const phone = document.getElementById('pj3dPhone');
        const uploadBar = document.getElementById('pj3dUploadBar');
        const uploadPct = document.getElementById('pj3dUploadPct');
        const paySpinner = document.getElementById('pj3dPaySpinner');
        const payCheck = document.getElementById('pj3dPayCheck');
        const printer = document.getElementById('pj3dPrinter');
        const printedSheet = document.getElementById('pj3dPrintedSheet');

        const progressFill = document.getElementById('pj3dProgressFill');
        const steps = Array.from(document.querySelectorAll('[data-pj-step]'));
        const dots = Array.from(document.querySelectorAll('[data-pj-dot]'));
        const uis = Array.from(document.querySelectorAll('[data-pj-ui]'));

        if (!pinContainer || !stage || !phone || !standee || !printer) return;

        if (flightPortal && flightPortal.parentNode !== document.body) {
            document.body.appendChild(flightPortal);
        }

        const reducedMotion = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reducedMotion) {
            stage.classList.add('d-none');
            if (fallback) fallback.classList.remove('d-none');
            return;
        }

        function setScreenUI(p) {
            let uiIdx = 0;
            if (p >= 0.74) uiIdx = 3;
            else if (p >= 0.49) uiIdx = 2;
            else if (p >= 0.24) uiIdx = 1;
            uis.forEach((el, idx) => el.classList.toggle('is-visible', idx === uiIdx));

            let stepIdx = 0;
            if (p >= 0.84) stepIdx = 4;
            else if (p >= 0.66) stepIdx = 3;
            else if (p >= 0.48) stepIdx = 2;
            else if (p >= 0.24) stepIdx = 1;
            steps.forEach((el, idx) => el.classList.toggle('is-active', idx === stepIdx));
            dots.forEach((el, idx) => el.classList.toggle('is-active', idx === stepIdx));

            if (progressFill) {
                progressFill.style.width = `${Math.round(p * 100)}%`;
            }
        }

        function applyScrollProgress(rawP) {
            const p = clamp01(rawP);
            const isMobile = global.innerWidth < 992;

            // 1. QR Standee (Scene 1 visible -> exits smoothly at p=0.28)
            const standeeOut = smoothstep(0.20, 0.30, p);
            const standeeX = lerp(isMobile ? 105 : 112, isMobile ? 185 : 220, standeeOut);
            const standeeY = lerp(20, 54, standeeOut);
            const standeeRotY = lerp(-18, -42, standeeOut);
            const standeeScale = lerp(1, 0.45, standeeOut);
            standee.style.opacity = String(clamp01(1 - standeeOut * 1.1));
            standee.style.transform = `translate3d(${standeeX}px, ${standeeY}px, ${lerp(40, -140, standeeOut)}px) rotateY(${standeeRotY}deg) scale(${standeeScale})`;

            const scanSweep = smoothstep(0.02, 0.20, p);
            const scanY = Math.round(lerp(14, 78, scanSweep));
            if (scanLaser) scanLaser.style.top = `${scanY}px`;
            if (phoneLaser) phoneLaser.style.top = `${Math.round(lerp(8, 96, scanSweep))}px`;
            if (scanBadge) {
                scanBadge.textContent = p >= 0.16 ? 'Shop QR Verified ✓' : 'Aligning Shop QR...';
            }

            // 2. Smartphone (Scene 1..3 center stage -> shifts left in Scene 4..5)
            const toUpload = smoothstep(0.18, 0.30, p);
            const toPrint = smoothstep(0.68, 0.82, p);
            const phoneX = lerp(lerp(isMobile ? -78 : -68, 0, toUpload), isMobile ? -88 : -138, toPrint);
            const phoneY = lerp(0, 12, toPrint);
            const phoneZ = lerp(lerp(40, 80, toUpload), -80, toPrint);
            const phoneRotY = lerp(lerp(12, -8, smoothstep(0.24, 0.65, p)), 18, toPrint);
            const phoneRotX = lerp(4, -3, toUpload) * (1 - toPrint);
            const phoneScale = lerp(1, isMobile ? 0.72 : 0.78, toPrint);
            phone.style.transform = `translate3d(${phoneX}px, ${phoneY}px, ${phoneZ}px) rotateY(${phoneRotY}deg) rotateX(${phoneRotX}deg) scale(${phoneScale})`;

            // 3. Floating PDF Document (Scene 2 arcs into Smartphone)
            const docIn = smoothstep(0.22, 0.30, p);
            const docOut = smoothstep(0.38, 0.48, p);
            const docOpacity = clamp01(docIn * (1 - docOut));
            const docX = lerp(isMobile ? -110 : -155, 0, docOut);
            const docY = lerp(-36, 10, docOut);
            const docZ = lerp(110, 20, docOut);
            const docScale = lerp(0.85, 0.28, docOut) * docIn;
            doc.style.opacity = String(docOpacity);
            doc.style.transform = `translate3d(${docX}px, ${docY}px, ${docZ}px) rotateZ(${lerp(-10, 0, docOut)}deg) scale(${Math.max(0.01, docScale)})`;

            const pct = Math.round(smoothstep(0.26, 0.46, p) * 100);
            if (uploadBar) uploadBar.style.width = `${pct}%`;
            if (uploadPct) uploadPct.textContent = pct >= 100 ? 'Upload Complete ✓' : `Uploading ${pct}%`;

            // 4. Payment Checkmark
            const paid = p >= 0.58;
            if (paySpinner) paySpinner.classList.toggle('d-none', paid);
            if (payCheck) payCheck.classList.toggle('d-none', !paid);

            // 5. Studio Desktop Laser Printer + Emerging Page
            const printerIn = smoothstep(0.66, 0.80, p);
            const printerX = lerp(90, isMobile ? 42 : 64, printerIn);
            const printerY = lerp(50, 14, printerIn);
            const printerZ = lerp(-120, 40, printerIn);
            const printerScale = lerp(0.75, 1.0, printerIn);
            printer.style.opacity = String(printerIn);
            printer.style.transform = `translate3d(${printerX}px, ${printerY}px, ${printerZ}px) rotateY(${lerp(-12, -4, printerIn)}deg) scale(${Math.max(0.01, printerScale)})`;

            if (printedSheet) {
                const printOut = smoothstep(0.76, 0.96, p);
                printedSheet.style.opacity = String(printOut > 0.04 ? 1 : 0);
                printedSheet.style.transform = `translate3d(0, ${lerp(-18, 22, printOut)}px, ${lerp(0, 38, printOut)}px) rotateX(${lerp(55, 22, printOut)}deg) scale(${lerp(0.85, 1.05, printOut)})`;
            }

            setScreenUI(p);
        }

        // Apply live ambient diorama pose in Hero Section 1 and blend smoothly into Section 2 Step 0 (Scan)
        function applyHeroPoseAndBlend(flightT, timeSec) {
            const isMobile = global.innerWidth < 992;
            const storyMix = smoothstep(0.18, 0.94, flightT);

            const bob = Math.sin(timeSec * 1.9);
            const sway = Math.sin(timeSec * 1.15);
            const laserSweep = (Math.sin(timeSec * 2.2) + 1) * 0.5;

            // Hero Pose targets (Standee + Phone + Floating PDF)
            const heroStandeeX = isMobile ? 118 : 132;
            const heroStandeeY = 18 + bob * 4;
            const heroPhoneX = isMobile ? -48 : -38;
            const heroPhoneY = -6 - bob * 5;
            const heroPhoneRotY = 11 + sway * 3.5;

            // Section 2 Pose 0 (Scan) targets
            const sec2StandeeX = isMobile ? 105 : 112;
            const sec2PhoneX = isMobile ? -78 : -68;

            // Blend Standee
            standee.style.opacity = '1';
            standee.style.transform = `translate3d(${lerp(heroStandeeX, sec2StandeeX, storyMix)}px, ${lerp(heroStandeeY, 20, storyMix)}px, ${lerp(48, 40, storyMix)}px) rotateY(${lerp(-22 + sway * 2, -18, storyMix)}deg) scale(${lerp(0.95, 1, storyMix)})`;

            const liveScanY = Math.round(lerp(16, 78, lerp(laserSweep, 0, storyMix)));
            if (scanLaser) scanLaser.style.top = `${liveScanY}px`;
            if (phoneLaser) phoneLaser.style.top = `${Math.round(lerp(12, 92, lerp(laserSweep, 0, storyMix)))}px`;

            // Blend Phone
            phone.style.transform = `translate3d(${lerp(heroPhoneX, sec2PhoneX, storyMix)}px, ${lerp(heroPhoneY, 0, storyMix)}px, ${lerp(66, 40, storyMix)}px) rotateY(${lerp(heroPhoneRotY, 12, storyMix)}deg) rotateX(${lerp(3, 4, storyMix)}deg) scale(${lerp(0.90, 1, storyMix)})`;

            // Floating PDF peeking & hovering in Hero -> gently fades into Section 2 Step 1 readiness
            const docOpacity = lerp(0.96, 0, smoothstep(0.15, 0.72, flightT));
            doc.style.opacity = String(docOpacity);
            doc.style.transform = `translate3d(${lerp(isMobile ? -136 : -168, -140, storyMix)}px, ${lerp(-58 + bob * 6, -36, storyMix)}px, ${lerp(105, 80, storyMix)}px) rotateZ(${lerp(-9 + sway * 2, -10, storyMix)}deg) scale(${lerp(0.80, 0.55, storyMix)})`;

            // Keep Desktop Printer hidden in 1st Hero section; it enters at Section 2 Print step
            printer.style.opacity = '0';
            printer.style.transform = 'translate3d(90px, 50px, -120px) rotateY(-12deg) scale(0.75)';

            if (printedSheet) {
                printedSheet.style.opacity = '0';
                printedSheet.style.transform = 'translate3d(0, -18px, 0) rotateX(55deg) scale(0.85)';
            }

            // Cycle phone screen lightly while parked in Hero; lock back to UI 0 cleanly before Section 2 Step 01
            if (storyMix < 0.25) {
                const phase = (timeSec % 6.0) / 6.0;
                const heroUi = phase < 0.40 ? 0 : (phase < 0.75 ? 1 : 2);
                uis.forEach((el, idx) => el.classList.toggle('is-visible', idx === heroUi));
                if (scanBadge) scanBadge.textContent = phase > 0.20 ? 'Shop QR Verified ✓' : 'Scanning Shop QR...';
                if (uploadBar) uploadBar.style.width = '100%';
                if (uploadPct) uploadPct.textContent = 'Upload Complete ✓';
                if (paySpinner) paySpinner.classList.add('d-none');
                if (payCheck) payCheck.classList.remove('d-none');
            } else {
                uis.forEach((el, idx) => el.classList.toggle('is-visible', idx === 0));
                if (scanBadge) scanBadge.textContent = 'Aligning Shop QR...';
                if (uploadBar) uploadBar.style.width = '0%';
                if (paySpinner) paySpinner.classList.remove('d-none');
                if (payCheck) payCheck.classList.add('d-none');
            }

            steps.forEach((el, idx) => el.classList.toggle('is-active', idx === 0));
            dots.forEach((el, idx) => el.classList.toggle('is-active', idx === 0));
            if (progressFill) progressFill.style.width = '0%';
        }

        function computeScrollProgress() {
            const rect = pinContainer.getBoundingClientRect();
            const stageH = stage.offsetHeight || global.innerHeight || 1;
            const total = Math.max(1, pinContainer.offsetHeight - stageH);
            return clamp01(-rect.top / total);
        }

        function computeFlightProgress() {
            if (!heroAnchor || !targetSlot || !flightPortal || !viewport) return 1;
            const sy = global.scrollY || global.pageYOffset || 0;
            const pinRect = pinContainer.getBoundingClientRect();
            if (pinRect.top <= 0) return 1;
            const totalFlightDist = Math.max(1, pinRect.top + sy);
            return clamp01(sy / totalFlightDist);
        }

        function syncViewportPlacement(flightT) {
            if (!heroAnchor || !targetSlot || !flightPortal || !viewport) return;

            if (flightT >= 1) {
                if (viewport.parentNode !== targetSlot) {
                    targetSlot.appendChild(viewport);
                    viewport.style.position = '';
                    viewport.style.left = '';
                    viewport.style.top = '';
                    viewport.style.width = '';
                    viewport.style.height = '';
                    viewport.style.margin = '';
                    viewport.style.transform = '';
                    viewport.style.transformOrigin = '';
                }
                return;
            }

            if (viewport.parentNode !== flightPortal) {
                flightPortal.appendChild(viewport);
            }

            const isMobile = global.innerWidth < 992;
            const heroRect = heroAnchor.getBoundingClientRect();
            const sec2Rect = targetSlot.getBoundingClientRect();
            const eased = 0.52 * flightT + 0.48 * smoothstep(0, 1, flightT);

            const heroCx = heroRect.left + heroRect.width / 2;
            const heroCy = heroRect.top + heroRect.height / 2;
            const sec2Cx = sec2Rect.left + sec2Rect.width / 2;
            const sec2Cy = sec2Rect.top + sec2Rect.height / 2;

            const heroScale = isMobile
                ? (global.innerWidth <= 420 ? 0.56 : 0.62)
                : Math.min(1, heroRect.width / 560);
            const sec2Scale = isMobile
                ? (global.innerWidth <= 420 ? 0.54 : 0.58)
                : Math.min(1, sec2Rect.width / 560);

            const curCx = lerp(heroCx, sec2Cx, eased);
            const curCy = lerp(heroCy, sec2Cy, eased);
            const curScale = lerp(heroScale, sec2Scale, eased);

            viewport.style.position = 'fixed';
            viewport.style.left = `${curCx}px`;
            viewport.style.top = `${curCy}px`;
            viewport.style.width = '560px';
            viewport.style.height = '440px';
            viewport.style.margin = '0';
            viewport.style.transformOrigin = 'center center';
            viewport.style.transform = `translate(-50%, -50%) scale(${curScale})`;
        }

        // Unified live frame loop: handles ambient Hero animation, smooth flight into Section 2, and damped scroll scrub
        let targetP = 0;
        let currentP = 0;
        let rafId = null;
        const startTs = global.performance ? global.performance.now() : Date.now();

        function loop(nowTs) {
            rafId = null;
            const t = ((nowTs || Date.now()) - startTs) / 1000;
            const flightT = computeFlightProgress();

            syncViewportPlacement(flightT);

            if (flightT < 1) {
                currentP = 0;
                targetP = 0;
                applyHeroPoseAndBlend(flightT, t);
                rafId = global.requestAnimationFrame(loop);
                return;
            }

            targetP = computeScrollProgress();
            const diff = targetP - currentP;
            if (Math.abs(diff) <= 0.0005) {
                currentP = targetP;
                applyScrollProgress(currentP);
                return;
            }
            currentP += diff * 0.28;
            applyScrollProgress(currentP);
            rafId = global.requestAnimationFrame(loop);
        }

        function ensureLoop() {
            if (rafId === null) {
                rafId = global.requestAnimationFrame(loop);
            }
        }

        function syncImmediate() {
            if (rafId !== null) {
                global.cancelAnimationFrame(rafId);
                rafId = null;
            }
            const nowTs = global.performance ? global.performance.now() : Date.now();
            const flightT = computeFlightProgress();
            syncViewportPlacement(flightT);
            if (flightT < 1) {
                currentP = 0;
                targetP = 0;
                applyHeroPoseAndBlend(flightT, (nowTs - startTs) / 1000);
                ensureLoop();
            } else {
                targetP = computeScrollProgress();
                currentP = targetP;
                applyScrollProgress(currentP);
            }
        }

        syncImmediate();

        global.addEventListener('scroll', ensureLoop, { passive: true });
        global.addEventListener('wheel', ensureLoop, { passive: true });
        global.addEventListener('touchmove', ensureLoop, { passive: true });
        global.addEventListener('resize', syncImmediate, { passive: true });
        global.addEventListener('orientationchange', syncImmediate);
        global.addEventListener('pageshow', syncImmediate);
        global.addEventListener('focus', syncImmediate);
        global.addEventListener('load', syncImmediate);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                syncImmediate();
            }
        });

        if (global.ResizeObserver) {
            const ro = new global.ResizeObserver(() => syncImmediate());
            ro.observe(pinContainer);
            ro.observe(stage);
            if (heroAnchor) ro.observe(heroAnchor);
            if (targetSlot) ro.observe(targetSlot);
        }

        global.addEventListener('pagehide', () => {
            if (rafId !== null) {
                global.cancelAnimationFrame(rafId);
                rafId = null;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPrintingJourney);
    } else {
        initPrintingJourney();
    }
})(window);
