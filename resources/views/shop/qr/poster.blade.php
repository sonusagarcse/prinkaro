<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>A4 QR Poster – {{ $shop->name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #eef2f9;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            margin: 0;
            padding: 20px 12px 40px;
        }
        .poster-toolbar {
            max-width: 640px;
            margin: 0 auto 18px;
        }
        /* True A4 proportions matching 724x1024 (210mm x 297mm) */
        .poster-stage {
            position: relative;
            width: 100%;
            max-width: 620px;
            aspect-ratio: 724 / 1024;
            margin: 0 auto;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 24px 60px -20px rgba(11, 59, 140, 0.35);
            background: #ffffff;
            container-type: inline-size;
        }
        .poster-bg {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            user-select: none;
            -webkit-user-drag: none;
        }
        .poster-shop-name-slot {
            position: absolute;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 2%;
            text-align: center;
            overflow: hidden;
        }
        .poster-shop-name-text {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            font-weight: 800;
            color: #0b2d6b;
            line-height: 1.12;
            letter-spacing: -0.015em;
            white-space: nowrap;
            display: inline-block;
            max-width: 100%;
            font-size: 4.5cqi;
        }
        .poster-qr-slot {
            position: absolute;
            aspect-ratio: 1 / 1;
            transform: translate(-50%, -50%);
            display: flex;
            align-items: center;
            justify-content: center;
            background: #ffffff;
            border-radius: 6px;
        }
        .poster-qr-slot svg {
            width: 100%;
            height: 100%;
            display: block;
            shape-rendering: crispEdges;
        }
        @page {
            size: A4 portrait;
            margin: 0;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            html, body {
                width: 210mm !important;
                height: 297mm !important;
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
                overflow: hidden !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .poster-stage {
                width: 210mm !important;
                height: 297mm !important;
                max-width: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                margin: 0 !important;
                page-break-after: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="poster-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <a href="{{ $backUrl ?? route('shop.qr.index', ['template' => $activeTemplate['key']]) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i>{{ $backLabel ?? 'Back to QR Settings' }}
        </a>
        <div class="d-flex flex-wrap align-items-center gap-1 bg-white border rounded-pill p-1 shadow-sm">
            @foreach($templates as $tpl)
                @php
                    $tplHref = !empty($posterUrlBase)
                        ? ($posterUrlBase . (str_contains($posterUrlBase, '?') ? '&' : '?') . 'template=' . urlencode($tpl['key']))
                        : route('shop.qr.poster', ['template' => $tpl['key']]);
                @endphp
                <a href="{{ $tplHref }}"
                   class="btn btn-sm rounded-pill px-3 fw-semibold {{ $tpl['key'] === $activeTemplate['key'] ? 'btn-primary' : 'btn-light text-dark' }}">
                    {{ $tpl['name'] }}
                </a>
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" id="downloadPosterBtn" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-download me-1"></i>Download A4 PNG
            </button>
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-printer-fill me-1"></i>Print A4 / Save PDF
            </button>
        </div>
    </div>

    @php
        $sn = $activeTemplate['shop_name'];
        $qrPos = $activeTemplate['qr'];
    @endphp
    <div class="poster-stage" id="qrPosterCanvasCard" style="aspect-ratio: {{ $activeTemplate['aspect'] }};">
        <img id="posterBgImg" src="{{ asset($activeTemplate['image']) }}" alt="{{ $brandName ?? 'EazyPrynt' }} A4 Counter QR Poster – {{ $activeTemplate['name'] }}" class="poster-bg">

        <div class="poster-shop-name-slot" id="posterShopNameSlot" title="{{ $shop->name }}"
             style="left: {{ $sn['left'] }}%; top: {{ $sn['top'] }}%; width: {{ $sn['width'] }}%; height: {{ $sn['height'] }}%;">
            <span class="poster-shop-name-text" id="posterShopNameText" style="color: {{ $sn['color'] }};">{{ $shop->name }}</span>
        </div>

        <div class="poster-qr-slot" aria-label="QR Code for {{ $shop->name }}"
             style="left: {{ $qrPos['center_x'] }}%; top: {{ $qrPos['center_y'] }}%; width: {{ $qrPos['size'] }}%; border-radius: {{ $qrPos['radius'] }}px;">
            {!! $qrSvg !!}
        </div>
    </div>

    <script>
        (function () {
            const slot = document.getElementById('posterShopNameSlot');
            const nameEl = document.getElementById('posterShopNameText');
            const btn = document.getElementById('downloadPosterBtn');

            const fitLiveShopName = () => {
                if (!slot || !nameEl) return;
                const maxW = slot.clientWidth * 0.94;
                const maxH = slot.clientHeight * 0.90;
                if (maxW <= 0 || maxH <= 0) return;

                // Step 1: Try clean 1-line bold fit
                nameEl.style.whiteSpace = 'nowrap';
                nameEl.style.wordBreak = 'normal';
                let size = Math.max(18, Math.round(slot.clientHeight * 0.62));
                const minSingleLine = Math.max(12, Math.round(slot.clientHeight * 0.34));

                while (size >= minSingleLine) {
                    nameEl.style.fontSize = size + 'px';
                    if (nameEl.scrollWidth <= maxW && nameEl.scrollHeight <= maxH) {
                        return;
                    }
                    size -= 1;
                }

                // Step 2: Very long shop name -> wrap cleanly onto 2 centered lines without ellipsis
                nameEl.style.whiteSpace = 'normal';
                nameEl.style.wordBreak = 'break-word';
                size = Math.max(11, Math.round(slot.clientHeight * 0.36));
                while (size >= 9) {
                    nameEl.style.fontSize = size + 'px';
                    if (nameEl.scrollWidth <= maxW && nameEl.scrollHeight <= maxH) {
                        return;
                    }
                    size -= 0.5;
                }
            };

            fitLiveShopName();
            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(fitLiveShopName);
            }
            window.addEventListener('resize', fitLiveShopName);
            window.addEventListener('beforeprint', fitLiveShopName);
            window.addEventListener('afterprint', fitLiveShopName);

            if (!btn) return;

            const shopName = @json($shop->name);
            const fileSlug = @json($shop->slug);
            const tplConfig = @json($activeTemplate);
            const bgSrc = @json(asset($activeTemplate['image']));
            const qrPngSrc = @json($qrPngDataUri);

            const loadImage = (src) => new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = reject;
                img.src = src;
            });

            const wrapTwoLines = (ctx, text, maxW) => {
                const words = String(text || '').trim().split(/\s+/);
                if (words.length <= 1) return [text];
                let bestSplit = [text];
                let bestMaxW = Infinity;
                for (let i = 1; i < words.length; i++) {
                    const line1 = words.slice(0, i).join(' ');
                    const line2 = words.slice(i).join(' ');
                    const wMax = Math.max(ctx.measureText(line1).width, ctx.measureText(line2).width);
                    if (wMax < bestMaxW) {
                        bestMaxW = wMax;
                        bestSplit = [line1, line2];
                    }
                }
                return bestMaxW <= maxW ? bestSplit : bestSplit;
            };

            btn.addEventListener('click', async () => {
                btn.disabled = true;
                const origHtml = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Generating A4...';

                try {
                    if (document.fonts && document.fonts.ready) {
                        await document.fonts.ready;
                    }

                    const [bgImg, qrImg] = await Promise.all([loadImage(bgSrc), loadImage(qrPngSrc)]);
                    // Standard A4 print resolution (~212 DPI): 1754 x 2480 (exact 724:1024 = 210:297 A4)
                    const w = Number(tplConfig.width) || 1754;
                    const h = Number(tplConfig.height) || 2480;

                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');

                    ctx.drawImage(bgImg, 0, 0, w, h);

                    // Fill QR area cleanly using this poster template's specific coordinates
                    const qrSize = Math.round(w * (Number(tplConfig.qr.size) / 100));
                    const qrCenterX = w * (Number(tplConfig.qr.center_x) / 100);
                    const qrCenterY = h * (Number(tplConfig.qr.center_y) / 100);
                    const qrX = Math.round(qrCenterX - qrSize / 2);
                    const qrY = Math.round(qrCenterY - qrSize / 2);

                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(qrX, qrY, qrSize, qrSize);
                    ctx.imageSmoothingEnabled = false;
                    ctx.drawImage(qrImg, qrX, qrY, qrSize, qrSize);
                    ctx.imageSmoothingEnabled = true;

                    // Draw bold dynamic shop name in this poster template's own shop-name box
                    const snCfg = tplConfig.shop_name;
                    const slotLeft = w * (Number(snCfg.left) / 100);
                    const slotWidth = w * (Number(snCfg.width) / 100);
                    const slotHeight = h * (Number(snCfg.height) / 100);
                    const slotCenterX = slotLeft + slotWidth / 2;
                    const slotCenterY = h * ((Number(snCfg.top) + Number(snCfg.height) / 2) / 100);
                    const maxTextW = slotWidth * 0.92;

                    ctx.fillStyle = snCfg.color || '#0b2d6b';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';

                    let fontSize = Math.round(slotHeight * 0.62);
                    const minSingle = Math.round(slotHeight * 0.35);
                    let fittedSingle = false;

                    while (fontSize >= minSingle) {
                        ctx.font = `800 ${fontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
                        if (ctx.measureText(shopName).width <= maxTextW) {
                            fittedSingle = true;
                            break;
                        }
                        fontSize -= 2;
                    }

                    if (fittedSingle) {
                        ctx.fillText(shopName, slotCenterX, slotCenterY + 2, maxTextW);
                    } else {
                        let wrapSize = Math.round(slotHeight * 0.36);
                        let lines = [shopName];
                        while (wrapSize >= 20) {
                            ctx.font = `800 ${wrapSize}px "Plus Jakarta Sans", Arial, sans-serif`;
                            lines = wrapTwoLines(ctx, shopName, maxTextW);
                            const widest = Math.max(...lines.map(l => ctx.measureText(l).width));
                            if (widest <= maxTextW) break;
                            wrapSize -= 2;
                        }
                        const lineGap = wrapSize * 1.12;
                        const startY = slotCenterY - ((lines.length - 1) * lineGap) / 2;
                        lines.forEach((line, idx) => {
                            ctx.fillText(line, slotCenterX, startY + idx * lineGap, maxTextW);
                        });
                    }

                    const link = document.createElement('a');
                    link.download = `${fileSlug}-${tplConfig.key}-a4-qr-poster.png`;
                    link.href = canvas.toDataURL('image/png');
                    link.click();
                } catch (e) {
                    alert('Could not generate A4 poster PNG cleanly. Please use Print A4 / Save PDF instead.');
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            });
        })();
    </script>
</body>
</html>
