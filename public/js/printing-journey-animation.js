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

        // Live self-healing scroll sync (never stalls after tab switch, minimize, or resize)
        let targetP = 0;
        let currentP = 0;
        let rafId = null;

        function computeScrollProgress() {
            const rect = pinContainer.getBoundingClientRect();
            const stageH = stage.offsetHeight || global.innerHeight || 1;
            const total = Math.max(1, pinContainer.offsetHeight - stageH);
            return clamp01(-rect.top / total);
        }

        function tick() {
            rafId = null;
            const diff = targetP - currentP;
            if (Math.abs(diff) <= 0.0005) {
                currentP = targetP;
                applyScrollProgress(currentP);
                return;
            }
            currentP += diff * 0.28;
            applyScrollProgress(currentP);
            rafId = global.requestAnimationFrame(tick);
        }

        function onScroll() {
            targetP = computeScrollProgress();
            if (rafId === null) {
                rafId = global.requestAnimationFrame(tick);
            }
        }

        function syncImmediate() {
            if (rafId !== null) {
                global.cancelAnimationFrame(rafId);
                rafId = null;
            }
            targetP = computeScrollProgress();
            currentP = targetP;
            applyScrollProgress(currentP);
        }

        syncImmediate();

        global.addEventListener('scroll', onScroll, { passive: true });
        global.addEventListener('wheel', onScroll, { passive: true });
        global.addEventListener('touchmove', onScroll, { passive: true });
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
