(function () {
    if (window.__idCardStudioInitialized) return;
    window.__idCardStudioInitialized = true;
    const frontInput = document.getElementById("idCardFrontInput");
    const backInput = document.getElementById("idCardBackInput");
    const idPreviewWrap = document.getElementById("idCardPreviewWrap");
    const idPreviewImg = document.getElementById("idCardPreviewImg");
    const idPreviewStatus = document.getElementById("idCardPreviewStatus");

    const frontStatusEl = document.getElementById('idCardFrontStatus');
    const backStatusEl = document.getElementById('idCardBackStatus');
    const recropFrontBtn = document.getElementById('idCardRecropFrontBtn');
    const recropBackBtn = document.getElementById('idCardRecropBackBtn');
    const cropBox = document.getElementById('idCardCropBox');
    const cropTitleEl = document.getElementById('idCardCropTitle');
    const cropRatioSel = document.getElementById('idCardCropRatio');
    const cropAutoDetectBtn = document.getElementById('idCardAutoDetectBtn');
    const cropDetectStatusEl = document.getElementById('idCardDetectStatus');
    const cropRotateBtn = document.getElementById('idCardRotateBtn');
    const cropCanvas = document.getElementById('idCardCropCanvas');
    const cropApplyBtn = document.getElementById('idCardCropApplyBtn');
    const cropSkipBtn = document.getElementById('idCardCropSkipBtn');

    const idCardState = {
        front: { img: null, rot: 0, file: null, cropNorm: null, quadNorm: null },
        back: { img: null, rot: 0, file: null, cropNorm: null, quadNorm: null },
        activeSide: null, // 'front' | 'back'
        draftNorm: null,
        draftQuad: null, // [{x,y}, {x,y}, {x,y}, {x,y}] clockwise [TL, TR, BR, BL]
        interaction: null,
        detectRunId: 0,
    };

    // 100% Offline, Instant (~40ms, 0 KB) Pure-JS Document Edge Detector + Homography Deskew
    function setDetectStatus(html, isVisible = true) {
        if (!cropDetectStatusEl) return;
        cropDetectStatusEl.innerHTML = html || '';
        cropDetectStatusEl.classList.toggle('d-none', !isVisible || !html);
    }

    // No external download needed; kept as no-op hook for tab listener compatibility
    window.preloadIdCardEdgeDetector = function () { return Promise.resolve(true); };

    function normBoxToQuad(box) {
        if (!box) return null;
        return [
            { x: box.x, y: box.y },
            { x: box.x + box.w, y: box.y },
            { x: box.x + box.w, y: box.y + box.h },
            { x: box.x, y: box.y + box.h },
        ];
    }

    function orderQuadClockwise(pts) {
        if (!Array.isArray(pts) || pts.length !== 4) return null;
        const sums = pts.map((p) => p.x + p.y);
        const diffs = pts.map((p) => p.y - p.x);
        const tl = pts[sums.indexOf(Math.min(...sums))];
        const br = pts[sums.indexOf(Math.max(...sums))];
        const tr = pts[diffs.indexOf(Math.min(...diffs))];
        const bl = pts[diffs.indexOf(Math.max(...diffs))];
        const uniq = new Set([tl, tr, br, bl]);
        if (uniq.size !== 4) return null;
        return [
            { x: Math.max(0, Math.min(1, tl.x)), y: Math.max(0, Math.min(1, tl.y)) },
            { x: Math.max(0, Math.min(1, tr.x)), y: Math.max(0, Math.min(1, tr.y)) },
            { x: Math.max(0, Math.min(1, br.x)), y: Math.max(0, Math.min(1, br.y)) },
            { x: Math.max(0, Math.min(1, bl.x)), y: Math.max(0, Math.min(1, bl.y)) },
        ];
    }

    function isPointInQuad(pt, quad) {
        let inside = false;
        for (let i = 0, j = quad.length - 1; i < quad.length; j = i++) {
            const xi = quad[i].x, yi = quad[i].y;
            const xj = quad[j].x, yj = quad[j].y;
            const intersect = ((yi > pt.y) !== (yj > pt.y))
                && (pt.x < ((xj - xi) * (pt.y - yi)) / ((yj - yi) || 1e-6) + xi);
            if (intersect) inside = !inside;
        }
        return inside;
    }

    function computeQuadArea(q) {
        let a = 0;
        for (let i = 0; i < 4; i++) {
            const j = (i + 1) % 4;
            a += q[i].x * q[j].y - q[j].x * q[i].y;
        }
        return Math.abs(a) * 0.5;
    }

    function convexHullPoints(points) {
        if (points.length <= 3) return points;
        const pts = points.slice().sort((a, b) => a.x === b.x ? a.y - b.y : a.x - b.x);
        const cross = (o, a, b) => (a.x - o.x) * (b.y - o.y) - (a.y - o.y) * (b.x - o.x);
        const lower = [];
        for (let i = 0; i < pts.length; i++) {
            while (lower.length >= 2 && cross(lower[lower.length - 2], lower[lower.length - 1], pts[i]) <= 0) {
                lower.pop();
            }
            lower.push(pts[i]);
        }
        const upper = [];
        for (let i = pts.length - 1; i >= 0; i--) {
            while (upper.length >= 2 && cross(upper[upper.length - 2], upper[upper.length - 1], pts[i]) <= 0) {
                upper.pop();
            }
            upper.push(pts[i]);
        }
        lower.pop();
        upper.pop();
        return lower.concat(upper);
    }

    function extractQuadFromHull(hull, w, h) {
        if (!hull || hull.length < 4) return null;
        // Fast extreme-point initialization
        let tl = hull[0], br = hull[0], tr = hull[0], bl = hull[0];
        let minSum = Infinity, maxSum = -Infinity, minDiff = Infinity, maxDiff = -Infinity;
        for (let i = 0; i < hull.length; i++) {
            const p = hull[i];
            const s = p.x + p.y;
            const d = p.y - p.x;
            if (s < minSum) { minSum = s; tl = p; }
            if (s > maxSum) { maxSum = s; br = p; }
            if (d < minDiff) { minDiff = d; tr = p; }
            if (d > maxDiff) { maxDiff = d; bl = p; }
        }
        const uniq = new Set([tl, tr, br, bl]);
        if (uniq.size === 4) {
            return orderQuadClockwise([
                { x: tl.x / w, y: tl.y / h },
                { x: tr.x / w, y: tr.y / h },
                { x: br.x / w, y: br.y / h },
                { x: bl.x / w, y: bl.y / h },
            ]);
        }
        return null;
    }

    // Fit a straight line y = m*x + b (horizontal=true) or x = m*y + b (horizontal=false) with outlier trimming
    function fitTrimmedLine(pts, horizontal) {
        if (!pts || pts.length < 6) return null;
        let active = pts.slice();
        let m = 0, b = 0;

        for (let iter = 0; iter < 3; iter++) {
            const n = active.length;
            if (n < 5) return null;
            let sumX = 0, sumY = 0, sumXX = 0, sumXY = 0;
            for (let i = 0; i < n; i++) {
                const u = horizontal ? active[i].x : active[i].y;
                const v = horizontal ? active[i].y : active[i].x;
                sumX += u;
                sumY += v;
                sumXX += u * u;
                sumXY += u * v;
            }
            const denom = n * sumXX - sumX * sumX;
            if (Math.abs(denom) < 1e-6) return null;
            m = (n * sumXY - sumX * sumY) / denom;
            b = (sumY - m * sumX) / n;

            // Robust trimming of finger/thumb bumps (keep closest 70% residuals)
            if (iter < 2) {
                const withRes = active.map((p) => {
                    const u = horizontal ? p.x : p.y;
                    const v = horizontal ? p.y : p.x;
                    return { p, res: Math.abs(v - (m * u + b)) };
                });
                withRes.sort((a, c) => a.res - c.res);
                const keep = Math.max(5, Math.floor(withRes.length * 0.72));
                active = withRes.slice(0, keep).map((o) => o.p);
            }
        }
        return { m, b, horizontal };
    }

    // Intersect horizontal line (y = m1*x + b1) with vertical line (x = m2*y + b2)
    function intersectHV(hLine, vLine) {
        if (!hLine || !vLine) return null;
        const denom = 1 - hLine.m * vLine.m;
        if (Math.abs(denom) < 1e-5) return null;
        const x = (vLine.m * hLine.b + vLine.b) / denom;
        const y = hLine.m * x + hLine.b;
        return { x, y };
    }

    function refineQuadByEdgeLines(boundaryPts, rawQuad, w, h) {
        if (!boundaryPts || boundaryPts.length < 30 || !rawQuad) return rawQuad;
        // Project boundary points into the 4 sides relative to rawQuad (trimming corner regions 12%-88%)
        const q = rawQuad.map((p) => ({ x: p.x * w, y: p.y * h }));
        const sides = [[], [], [], []]; // 0=top, 1=right, 2=bottom, 3=left
        const tolDist = Math.max(6, Math.min(w, h) * 0.085);

        for (let i = 0; i < boundaryPts.length; i++) {
            const pt = boundaryPts[i];
            let bestSide = -1;
            let bestDist = tolDist;

            for (let s = 0; s < 4; s++) {
                const a = q[s];
                const b = q[(s + 1) % 4];
                const dx = b.x - a.x;
                const dy = b.y - a.y;
                const lenSq = dx * dx + dy * dy;
                if (lenSq < 1) continue;
                const t = ((pt.x - a.x) * dx + (pt.y - a.y) * dy) / lenSq;
                if (t < 0.12 || t > 0.88) continue;
                const px = a.x + t * dx;
                const py = a.y + t * dy;
                const dist = Math.hypot(pt.x - px, pt.y - py);
                if (dist < bestDist) {
                    bestDist = dist;
                    bestSide = s;
                }
            }
            if (bestSide !== -1) sides[bestSide].push(pt);
        }

        const topL = fitTrimmedLine(sides[0], true);
        const rightL = fitTrimmedLine(sides[1], false);
        const botL = fitTrimmedLine(sides[2], true);
        const leftL = fitTrimmedLine(sides[3], false);

        if (!topL || !rightL || !botL || !leftL) return rawQuad;

        const tl = intersectHV(topL, leftL);
        const tr = intersectHV(topL, rightL);
        const br = intersectHV(botL, rightL);
        const bl = intersectHV(botL, leftL);
        if (!tl || !tr || !br || !bl) return rawQuad;

        // Sanity-check refined corners stay within image bounds (tiny 2% allowance then clamp)
        const maxAllow = 0.03;
        const norm = [tl, tr, br, bl].map((p) => ({ x: p.x / w, y: p.y / h }));
        const valid = norm.every((p) => p.x >= -maxAllow && p.x <= 1 + maxAllow && p.y >= -maxAllow && p.y <= 1 + maxAllow);
        if (!valid) return rawQuad;

        const clamped = orderQuadClockwise(norm);
        if (!clamped) return rawQuad;
        const area = computeQuadArea(clamped);
        return (area >= 0.055 && area <= 0.96) ? clamped : rawQuad;
    }

    // Sub-pixel accurate gradient snapping reusing precomputed Sobel buffers
    function snapQuadToGradientEdges(quadNorm, w, h, luma, gx, gy, bgLuma) {
        if (!quadNorm || quadNorm.length !== 4) return quadNorm;
        const q = quadNorm.map((p) => ({ x: p.x * w, y: p.y * h }));
        const cx = (q[0].x + q[1].x + q[2].x + q[3].x) * 0.25;
        const cy = (q[0].y + q[1].y + q[2].y + q[3].y) * 0.25;
        const cIdx = Math.max(0, Math.min(h - 1, cy | 0)) * w + Math.max(0, Math.min(w - 1, cx | 0));
        const polarity = luma[cIdx] >= bgLuma ? -1 : 1; // -1 for light card on darker background

        const searchIn = Math.max(6, Math.round(Math.min(w, h) * 0.08));
        const searchOut = Math.max(9, Math.round(Math.min(w, h) * 0.11));
        const minResp = 26;
        const lines = [];

        for (let s = 0; s < 4; s++) {
            const a = q[s];
            const b = q[(s + 1) % 4];
            const dx = b.x - a.x;
            const dy = b.y - a.y;
            const len = Math.hypot(dx, dy);
            if (len < 16) { lines.push(null); continue; }

            let nx = -dy / len;
            let ny = dx / len;
            const mx = (a.x + b.x) * 0.5;
            const my = (a.y + b.y) * 0.5;
            if ((mx - cx) * nx + (my - cy) * ny < 0) {
                nx = -nx;
                ny = -ny;
            }

            const samples = [];
            const numSamples = 24;
            for (let k = 0; k < numSamples; k++) {
                const t = 0.14 + (k / (numSamples - 1)) * 0.72;
                const bx = a.x + t * dx;
                const by = a.y + t * dy;

                let bestResp = minResp;
                let bestPt = null;
                for (let d = -searchIn; d <= searchOut; d++) {
                    const px = Math.round(bx + nx * d);
                    const py = Math.round(by + ny * d);
                    if (px < 1 || px >= w - 1 || py < 1 || py >= h - 1) continue;
                    const idx = py * w + px;
                    const resp = polarity * (gx[idx] * nx + gy[idx] * ny);
                    // Prefer strong physical border edges (slight gentle bias close to initial line to avoid jumping inside text)
                    const distPenalty = Math.abs(d) * 0.25;
                    const score = resp - distPenalty;
                    if (resp > minResp && score > bestResp) {
                        bestResp = score;
                        bestPt = { x: px, y: py };
                    }
                }
                if (bestPt) samples.push(bestPt);
            }

            const horizontal = (s === 0 || s === 2);
            lines.push(samples.length >= 8 ? fitTrimmedLine(samples, horizontal) : null);
        }

        const fallbackLine = (s, horizontal) => {
            const a = q[s], b = q[(s + 1) % 4];
            if (horizontal) {
                if (Math.abs(b.x - a.x) < 1e-4) return null;
                const m = (b.y - a.y) / (b.x - a.x);
                return { m, b: a.y - m * a.x, horizontal: true };
            } else {
                if (Math.abs(b.y - a.y) < 1e-4) return null;
                const m = (b.x - a.x) / (b.y - a.y);
                return { m, b: a.x - m * a.y, horizontal: false };
            }
        };

        const topL = lines[0] || fallbackLine(0, true);
        const rightL = lines[1] || fallbackLine(1, false);
        const botL = lines[2] || fallbackLine(2, true);
        const leftL = lines[3] || fallbackLine(3, false);
        if (!topL || !rightL || !botL || !leftL) return quadNorm;

        const tl = intersectHV(topL, leftL);
        const tr = intersectHV(topL, rightL);
        const br = intersectHV(botL, rightL);
        const bl = intersectHV(botL, leftL);
        if (!tl || !tr || !br || !bl) return quadNorm;

        const norm = [tl, tr, br, bl].map((p) => ({ x: p.x / w, y: p.y / h }));
        const valid = norm.every((p) => p.x >= -0.025 && p.x <= 1.025 && p.y >= -0.025 && p.y <= 1.025);
        if (!valid) return quadNorm;

        const ordered = orderQuadClockwise(norm);
        if (!ordered) return quadNorm;
        const area = computeQuadArea(ordered);
        const origArea = computeQuadArea(quadNorm);
        if (area < 0.05 || area > 0.96 || area > origArea * 1.48 || area < origArea * 0.55) {
            return quadNorm;
        }
        return ordered;
    }

    // Extract top N largest connected components (crucial when zoomed out & background has other bright blobs)
    function extractTopCardBoundaries(mask, w, h, maxCount = 5) {
        const total = w * h;
        const minArea = total * 0.05;
        const maxArea = total * 0.94;
        const visited = new Uint8Array(total);
        const queue = new Int32Array(total);
        const comps = [];

        for (let y = 2; y < h - 2; y++) {
            for (let x = 2; x < w - 2; x++) {
                const start = y * w + x;
                if (!mask[start] || visited[start]) continue;

                let head = 0, tail = 0;
                queue[tail++] = start;
                visited[start] = 1;
                const boundary = [];

                while (head < tail) {
                    const cur = queue[head++];
                    const cy = (cur / w) | 0;
                    const cx = cur - cy * w;
                    let isEdge = false;

                    const n0 = cur - 1, n1 = cur + 1, n2 = cur - w, n3 = cur + w;
                    if (cx > 0 && mask[n0]) { if (!visited[n0]) { visited[n0] = 1; queue[tail++] = n0; } } else isEdge = true;
                    if (cx < w - 1 && mask[n1]) { if (!visited[n1]) { visited[n1] = 1; queue[tail++] = n1; } } else isEdge = true;
                    if (cy > 0 && mask[n2]) { if (!visited[n2]) { visited[n2] = 1; queue[tail++] = n2; } } else isEdge = true;
                    if (cy < h - 1 && mask[n3]) { if (!visited[n3]) { visited[n3] = 1; queue[tail++] = n3; } } else isEdge = true;

                    if (isEdge) boundary.push({ x: cx, y: cy });
                }

                if (tail >= minArea && tail <= maxArea) {
                    comps.push({ size: tail, boundary });
                }
            }
        }
        comps.sort((a, b) => b.size - a.size);
        return comps.slice(0, maxCount);
    }

    // Score candidate quad using border sharpness, ID card aspect ratio (~1.585), rectangularity, and text detail
    function scoreCardQuad(quadNorm, w, h, mag) {
        const area = computeQuadArea(quadNorm);
        if (area < 0.055 || area > 0.94) return 0;

        const q = quadNorm.map((p) => ({ x: p.x * w, y: p.y * h }));
        const lens = [0, 1, 2, 3].map((s) => Math.hypot(q[(s + 1) % 4].x - q[s].x, q[(s + 1) % 4].y - q[s].y));
        const avgW = (lens[0] + lens[2]) * 0.5;
        const avgH = (lens[1] + lens[3]) * 0.5;
        if (avgW < 20 || avgH < 16) return 0;

        // 1. Aspect ratio score peaking near standard ID card (85.6:54 = 1.585) in landscape or portrait
        const aspect = avgW / avgH;
        const target = aspect >= 1 ? 1.585 : (1 / 1.585);
        const logDiff = Math.log(aspect / target);
        const aspectScore = Math.exp(-(logDiff * logDiff) / (0.36 * 0.36));
        if (aspect < 0.42 || aspect > 2.45) return 0;

        // 2. Rectangularity score (how close corners are to 90 degrees)
        let cosPenalty = 0;
        for (let s = 0; s < 4; s++) {
            const pPrev = q[(s + 3) % 4], pCur = q[s], pNext = q[(s + 1) % 4];
            const v1x = pPrev.x - pCur.x, v1y = pPrev.y - pCur.y;
            const v2x = pNext.x - pCur.x, v2y = pNext.y - pCur.y;
            const d1 = Math.hypot(v1x, v1y), d2 = Math.hypot(v2x, v2y);
            if (d1 < 1 || d2 < 1) return 0;
            const cosA = (v1x * v2x + v1y * v2y) / (d1 * d2);
            cosPenalty += Math.abs(cosA);
        }
        const rectScore = Math.max(0, 1 - cosPenalty * 0.42);

        // 3. Edge gradient support across all 4 borders (sharp in-focus card beats blurred white shirt!)
        let minSideEdge = Infinity;
        let totalEdge = 0;
        for (let s = 0; s < 4; s++) {
            const a = q[s], b = q[(s + 1) % 4];
            let sideSum = 0;
            const samples = 18;
            for (let k = 0; k < samples; k++) {
                const t = 0.14 + (k / (samples - 1)) * 0.72;
                const px = Math.max(1, Math.min(w - 2, Math.round(a.x + t * (b.x - a.x))));
                const py = Math.max(1, Math.min(h - 2, Math.round(a.y + t * (b.y - a.y))));
                // Local 3-pixel max tolerates slight 1px offset
                let localMax = 0;
                for (let oy = -1; oy <= 1; oy++) {
                    for (let ox = -1; ox <= 1; ox++) {
                        const mv = mag[(py + oy) * w + (px + ox)];
                        if (mv > localMax) localMax = mv;
                    }
                }
                sideSum += Math.min(260, localMax);
            }
            const sideMean = sideSum / samples;
            if (sideMean < minSideEdge) minSideEdge = sideMean;
            totalEdge += sideMean;
        }
        const meanEdge = totalEdge * 0.25;
        const edgeScore = (meanEdge * 0.6 + minSideEdge * 0.4) / 140;

        // 4. Interior sharpness density (printed text & QR code have strong detail vs blank blurred background)
        const minX = Math.max(2, Math.round(Math.min(...q.map((p) => p.x))));
        const maxX = Math.min(w - 3, Math.round(Math.max(...q.map((p) => p.x))));
        const minY = Math.max(2, Math.round(Math.min(...q.map((p) => p.y))));
        const maxY = Math.min(h - 3, Math.round(Math.max(...q.map((p) => p.y))));
        let detailHits = 0, detailTotal = 0;
        const stepX = Math.max(2, Math.round((maxX - minX) / 16));
        const stepY = Math.max(2, Math.round((maxY - minY) / 12));
        for (let y = minY; y <= maxY; y += stepY) {
            for (let x = minX; x <= maxX; x += stepX) {
                detailTotal++;
                if (mag[y * w + x] > 42) detailHits++;
            }
        }
        const interiorScore = detailTotal > 0 ? Math.min(1, (detailHits / detailTotal) * 2.8) : 0.4;

        // Composite quality score
        return edgeScore * (0.38 + 0.62 * aspectScore) * (0.55 + 0.45 * rectScore) * (0.72 + 0.28 * interiorScore) * Math.pow(area, 0.22);
    }

    function morphErode3(src, w, h) {
        const out = new Uint8Array(w * h);
        for (let y = 1; y < h - 1; y++) {
            const row = y * w;
            for (let x = 1; x < w - 1; x++) {
                if (src[row + x] && src[row + x - 1] && src[row + x + 1] && src[row - w + x] && src[row + w + x]) {
                    out[row + x] = 1;
                }
            }
        }
        return out;
    }

    function morphDilate3(src, w, h) {
        const out = new Uint8Array(w * h);
        for (let y = 1; y < h - 1; y++) {
            const row = y * w;
            for (let x = 1; x < w - 1; x++) {
                if (src[row + x] || src[row + x - 1] || src[row + x + 1] || src[row - w + x] || src[row + w + x]) {
                    out[row + x] = 1;
                }
            }
        }
        return out;
    }

    function isLikelySkinPixel(r, g, b) {
        // Warm human skin tone check (excludes white Aadhaar paper & blue/cyan PAN cards)
        return r > 85 && g > 38 && b > 18 && r > g && g >= b && (r - b) > 26 && (r - g) > 10;
    }

    function detectDocumentQuadFast(sourceCanvas) {
        const maxDim = 260;
        const scale = Math.min(1, maxDim / Math.max(sourceCanvas.width, sourceCanvas.height));
        const w = Math.max(48, Math.round(sourceCanvas.width * scale));
        const h = Math.max(48, Math.round(sourceCanvas.height * scale));
        const tmp = document.createElement('canvas');
        tmp.width = w;
        tmp.height = h;
        const tctx = tmp.getContext('2d', { willReadFrequently: true });
        tctx.drawImage(sourceCanvas, 0, 0, w, h);
        const imgData = tctx.getImageData(0, 0, w, h).data;
        const total = w * h;

        // 1. Precompute luma & Sobel gradients ONCE (shared by barrier masks, scorer, & edge snapper)
        const luma = new Float32Array(total);
        for (let i = 0; i < total; i++) {
            const p = i * 4;
            luma[i] = 0.299 * imgData[p] + 0.587 * imgData[p + 1] + 0.114 * imgData[p + 2];
        }
        const gx = new Float32Array(total);
        const gy = new Float32Array(total);
        const mag = new Float32Array(total);
        for (let y = 1; y < h - 1; y++) {
            const r = y * w;
            for (let x = 1; x < w - 1; x++) {
                const i = r + x;
                const vx = (luma[i - w + 1] + 2 * luma[i + 1] + luma[i + w + 1]) - (luma[i - w - 1] + 2 * luma[i - 1] + luma[i + w - 1]);
                const vy = (luma[i + w - 1] + 2 * luma[i + w] + luma[i + w + 1]) - (luma[i - w - 1] + 2 * luma[i - w] + luma[i - w + 1]);
                gx[i] = vx;
                gy[i] = vy;
                mag[i] = Math.hypot(vx, vy);
            }
        }

        // 2. Estimate background RGB median & variance from outer frame strip
        const brs = [], bgs = [], bbs = [];
        const pad = Math.max(2, Math.round(Math.min(w, h) * 0.03));
        const pushBg = (x, y) => {
            const idx = (y * w + x) * 4;
            brs.push(imgData[idx]);
            bgs.push(imgData[idx + 1]);
            bbs.push(imgData[idx + 2]);
        };
        for (let x = 0; x < w; x += 2) { pushBg(x, pad); pushBg(x, h - 1 - pad); }
        for (let y = 0; y < h; y += 2) { pushBg(pad, y); pushBg(w - 1 - pad, y); }
        brs.sort((a, b) => a - b);
        bgs.sort((a, b) => a - b);
        bbs.sort((a, b) => a - b);
        const mid = Math.floor(brs.length / 2);
        const bgR = brs[mid], bgG = bgs[mid], bgB = bbs[mid];
        const bgLuma = 0.299 * bgR + 0.587 * bgG + 0.114 * bgB;

        let bgSpreadSum = 0;
        for (let i = 0; i < brs.length; i++) {
            bgSpreadSum += Math.abs(brs[i] - bgR) + Math.abs(bgs[i] - bgG) + Math.abs(bbs[i] - bgB);
        }
        const bgSpread = bgSpreadSum / Math.max(1, brs.length);
        const colorThresh = Math.max(36, Math.min(130, bgSpread * 2.0 + 24));
        const whiteThresh = Math.min(198, Math.max(118, bgLuma + 20));
        const strictWhite = Math.min(220, Math.max(172, bgLuma + 48));

        // 3. Build 4 complementary candidate masks (handles zoomed-in, zoomed-out, white shirt bokeh, shadows & dark cards!)
        const maskBarrierCard = new Uint8Array(total);
        const maskCard = new Uint8Array(total);
        const maskBgBarrier = new Uint8Array(total);
        const maskAny = new Uint8Array(total);

        for (let y = 1; y < h - 1; y++) {
            const row = y * w;
            for (let x = 1; x < w - 1; x++) {
                const i = row + x;
                const p = i * 4;
                const r = imgData[p], g = imgData[p + 1], b = imgData[p + 2];
                const l = luma[i];
                const chroma = Math.max(r, g, b) - Math.min(r, g, b);
                const dist = Math.abs(r - bgR) + Math.abs(g - bgG) + Math.abs(b - bgB);
                const skin = isLikelySkinPixel(r, g, b);
                const m = mag[i];

                // Mask 1: High-bright card core with edge-barrier (prevents leaking into blurry white shirt!)
                if (!skin && l > strictWhite && chroma < 62 && m < 64) {
                    maskBarrierCard[i] = 1;
                }
                // Mask 2: Standard skin-filtered card mask (best for soft shadowed corners on desks)
                if (!skin && ((l > whiteThresh && chroma < 85) || (dist > colorThresh && l > bgLuma + 18))) {
                    maskCard[i] = 1;
                }
                // Mask 3: Skin-filtered bg-distance with edge barrier (best for blue PAN cards & noisy backgrounds)
                if (!skin && dist > colorThresh && m < 72) {
                    maskBgBarrier[i] = 1;
                }
                // Mask 4: Unconstrained bg-distance fallback (for dark-colored cards)
                if (dist > colorThresh) {
                    maskAny[i] = 1;
                }
            }
        }

        // 4. Evaluate top components from EVERY mask and pick the highest-scoring true card quad
        // Edge-gated closing: closes small text gaps inside the card without bridging across strong card borders
        const edgeGatedDilate = (src, barrierMag) => {
            const out = new Uint8Array(total);
            for (let y = 1; y < h - 1; y++) {
                const row = y * w;
                for (let x = 1; x < w - 1; x++) {
                    const i = row + x;
                    if (src[i] || (mag[i] < barrierMag && (src[i - 1] || src[i + 1] || src[i - w] || src[i + w]))) {
                        out[i] = 1;
                    }
                }
            }
            return out;
        };

        const candidateMasks = [
            edgeGatedDilate(maskBarrierCard, 56),
            morphDilate3(morphErode3(morphDilate3(maskCard, w, h), w, h), w, h),
            edgeGatedDilate(maskBgBarrier, 62),
            morphDilate3(maskAny, w, h),
        ];

        let bestQuad = null;
        let bestScore = 0;

        for (let mIdx = 0; mIdx < candidateMasks.length; mIdx++) {
            const comps = extractTopCardBoundaries(candidateMasks[mIdx], w, h, 4);
            for (let cIdx = 0; cIdx < comps.length; cIdx++) {
                const { boundary } = comps[cIdx];
                if (!boundary || boundary.length < 28) continue;

                const hull = convexHullPoints(boundary);
                const rawQuad = extractQuadFromHull(hull, w, h);
                if (!rawQuad) continue;

                const refined = refineQuadByEdgeLines(boundary, rawQuad, w, h);
                const snapped = snapQuadToGradientEdges(refined, w, h, luma, gx, gy, bgLuma);

                // Score both refined and snapped versions so a bad snap never beats a clean fit
                for (const candidate of [snapped, refined]) {
                    const qArea = computeQuadArea(candidate);
                    if (qArea < 0.055 || qArea > 0.94) continue;
                    const score = scoreCardQuad(candidate, w, h, mag);
                    if (score > bestScore) {
                        bestScore = score;
                        bestQuad = candidate;
                    }
                }
            }
        }

        return bestScore > 0.08 ? bestQuad : null;
    }

    // Solve 8x8 linear system (Gaussian elimination with partial pivoting) for exact perspective homography
    function solveLinearSystem8(A, b) {
        const n = 8;
        const M = A.map((row, i) => row.concat([b[i]]));
        for (let col = 0; col < n; col++) {
            let pivot = col;
            for (let r = col + 1; r < n; r++) {
                if (Math.abs(M[r][col]) > Math.abs(M[pivot][col])) pivot = r;
            }
            if (Math.abs(M[pivot][col]) < 1e-10) return null;
            if (pivot !== col) { const tmp = M[col]; M[col] = M[pivot]; M[pivot] = tmp; }
            const div = M[col][col];
            for (let c = col; c <= n; c++) M[col][c] /= div;
            for (let r = 0; r < n; r++) {
                if (r === col) continue;
                const factor = M[r][col];
                for (let c = col; c <= n; c++) M[r][c] -= factor * M[col][c];
            }
        }
        return M.map((row) => row[n]);
    }

    function warpPerspectivePureJs(srcCanvas, quadNorm) {
        const ordered = orderQuadClockwise(quadNorm) || quadNorm;
        const sw = srcCanvas.width;
        const sh = srcCanvas.height;
        const p0 = { x: ordered[0].x * sw, y: ordered[0].y * sh };
        const p1 = { x: ordered[1].x * sw, y: ordered[1].y * sh };
        const p2 = { x: ordered[2].x * sw, y: ordered[2].y * sh };
        const p3 = { x: ordered[3].x * sw, y: ordered[3].y * sh };

        const topW = Math.hypot(p1.x - p0.x, p1.y - p0.y);
        const botW = Math.hypot(p2.x - p3.x, p2.y - p3.y);
        const leftH = Math.hypot(p3.x - p0.x, p3.y - p0.y);
        const rightH = Math.hypot(p2.x - p1.x, p2.y - p1.y);

        let destW = Math.max(80, Math.round(Math.max(topW, botW)));
        let destH = Math.max(60, Math.round(Math.max(leftH, rightH)));
        const maxOut = 1400;
        if (Math.max(destW, destH) > maxOut) {
            const sc = maxOut / Math.max(destW, destH);
            destW = Math.round(destW * sc);
            destH = Math.round(destH * sc);
        }

        // Fast path: if nearly axis-aligned rectangle, use native drawImage directly (~5ms)
        const skew = Math.abs(p0.y - p1.y) + Math.abs(p3.y - p2.y) + Math.abs(p0.x - p3.x) + Math.abs(p1.x - p2.x);
        const out = document.createElement('canvas');
        out.width = destW;
        out.height = destH;
        const octx = out.getContext('2d');
        if (skew < 6) {
            const rx = Math.max(0, Math.round(Math.min(p0.x, p3.x)));
            const ry = Math.max(0, Math.round(Math.min(p0.y, p1.y)));
            const rw = Math.max(10, Math.min(sw - rx, Math.round(Math.max(p1.x, p2.x) - rx)));
            const rh = Math.max(10, Math.min(sh - ry, Math.round(Math.max(p2.y, p3.y) - ry)));
            octx.drawImage(srcCanvas, rx, ry, rw, rh, 0, 0, destW, destH);
            return out;
        }

        // Inverse homography: destination (dx, dy) -> source (sx, sy)
        const dPts = [[0, 0], [destW - 1, 0], [destW - 1, destH - 1], [0, destH - 1]];
        const sPts = [[p0.x, p0.y], [p1.x, p1.y], [p2.x, p2.y], [p3.x, p3.y]];
        const A = [], b = [];
        for (let i = 0; i < 4; i++) {
            const [x, y] = dPts[i];
            const [u, v] = sPts[i];
            A.push([x, y, 1, 0, 0, 0, -u * x, -u * y]);
            b.push(u);
            A.push([0, 0, 0, x, y, 1, -v * x, -v * y]);
            b.push(v);
        }
        const h = solveLinearSystem8(A, b);
        if (!h) return null;

        const sctx = srcCanvas.getContext('2d', { willReadFrequently: true });
        const srcData = sctx.getImageData(0, 0, sw, sh).data;
        const dstImg = octx.createImageData(destW, destH);
        const dstData = dstImg.data;
        const h0 = h[0], h1 = h[1], h2 = h[2], h3 = h[3], h4 = h[4], h5 = h[5], h6 = h[6], h7 = h[7];
        const maxX = sw - 2, maxY = sh - 2;

        for (let y = 0; y < destH; y++) {
            const yRow = y * destW;
            const h1y = h1 * y + h2;
            const h4y = h4 * y + h5;
            const h7y = h7 * y + 1;
            for (let x = 0; x < destW; x++) {
                const denom = h6 * x + h7y;
                const sx = (h0 * x + h1y) / denom;
                const sy = (h3 * x + h4y) / denom;
                const dIdx = (yRow + x) * 4;
                if (sx >= 0 && sx <= maxX && sy >= 0 && sy <= maxY) {
                    const x0 = sx | 0;
                    const y0 = sy | 0;
                    const fx = sx - x0;
                    const fy = sy - y0;
                    const w00 = (1 - fx) * (1 - fy);
                    const w10 = fx * (1 - fy);
                    const w01 = (1 - fx) * fy;
                    const w11 = fx * fy;
                    const i00 = (y0 * sw + x0) * 4;
                    const i10 = i00 + 4;
                    const i01 = i00 + sw * 4;
                    const i11 = i01 + 4;
                    dstData[dIdx] = (srcData[i00] * w00 + srcData[i10] * w10 + srcData[i01] * w01 + srcData[i11] * w11) | 0;
                    dstData[dIdx + 1] = (srcData[i00 + 1] * w00 + srcData[i10 + 1] * w10 + srcData[i01 + 1] * w01 + srcData[i11 + 1] * w11) | 0;
                    dstData[dIdx + 2] = (srcData[i00 + 2] * w00 + srcData[i10 + 2] * w10 + srcData[i01 + 2] * w01 + srcData[i11 + 2] * w11) | 0;
                    dstData[dIdx + 3] = 255;
                } else {
                    dstData[dIdx] = 255;
                    dstData[dIdx + 1] = 255;
                    dstData[dIdx + 2] = 255;
                    dstData[dIdx + 3] = 255;
                }
            }
        }
        octx.putImageData(dstImg, 0, 0);
        return out;
    }

    function runIdCardAutoDetect(sideKey) {
        const slot = idCardState[sideKey];
        if (!slot?.img || idCardState.activeSide !== sideKey) return;
        const runId = ++idCardState.detectRunId;

        const base = getRotatedIdSideCanvas(sideKey);
        const detected = detectDocumentQuadFast(base);
        if (runId !== idCardState.detectRunId || idCardState.activeSide !== sideKey) return;

        if (detected) {
            idCardState.draftQuad = detected;
            setDetectStatus('<span class="text-success fw-semibold"><i class="bi bi-stars me-1"></i>Edges auto-detected! Drag any corner dot to fine-tune.</span>');
        } else {
            setDetectStatus('<span class="text-muted"><i class="bi bi-sliders me-1"></i>Background looks similar to card — drag the 4 corner dots around your card.</span>');
        }
        drawIdCropCanvas();
    }

    window.resetIdCardFlow = function () {
        if (typeof window.clearSharedOrderAndSummary === 'function') {
            window.clearSharedOrderAndSummary();
        }
        idCardState.front = { img: null, rot: 0, file: null, cropNorm: null, quadNorm: null };
        idCardState.back = { img: null, rot: 0, file: null, cropNorm: null, quadNorm: null };
        idCardState.activeSide = null;
        idCardState.draftNorm = null;
        idCardState.draftQuad = null;
        idCardState.interaction = null;
        idCardState.detectRunId++;
        setDetectStatus('', false);
        if (frontInput) frontInput.value = '';
        if (backInput) backInput.value = '';
        if (frontStatusEl) frontStatusEl.textContent = '';
        if (backStatusEl) backStatusEl.textContent = '';
        recropFrontBtn?.classList.add('d-none');
        recropBackBtn?.classList.add('d-none');
        cropBox?.classList.add('d-none');
        idPreviewWrap?.classList.add('d-none');
        if (idPreviewImg) idPreviewImg.src = '';
        if (idPreviewStatus) idPreviewStatus.textContent = '';
        if (cropRatioSel) cropRatioSel.value = 'card';
    };

    function getRotatedIdSideCanvas(sideKey) {
        const slot = idCardState[sideKey];
        const tmp = document.createElement('canvas');
        if (!slot?.img) return tmp;
        const rot = slot.rot % 360;
        const swapped = rot === 90 || rot === 270;
        tmp.width = swapped ? slot.img.height : slot.img.width;
        tmp.height = swapped ? slot.img.width : slot.img.height;
        const ctx = tmp.getContext('2d');
        ctx.translate(tmp.width / 2, tmp.height / 2);
        ctx.rotate((rot * Math.PI) / 180);
        ctx.drawImage(slot.img, -slot.img.width / 2, -slot.img.height / 2);
        return tmp;
    }

    function getIdCropTargetRatio() {
        return cropRatioSel?.value === 'free' ? 0 : (85.6 / 54.0);
    }

    function makeDefaultIdCropNorm(w, h) {
        const ratio = getIdCropTargetRatio();
        if (!ratio) return { x: 0.05, y: 0.05, w: 0.9, h: 0.9 };
        let cw = w * 0.88;
        let ch = cw / ratio;
        if (ch > h * 0.88) {
            ch = h * 0.88;
            cw = ch * ratio;
        }
        const nw = cw / w;
        const nh = ch / h;
        return { x: (1 - nw) / 2, y: (1 - nh) / 2, w: nw, h: nh };
    }

    function drawIdCropCanvas() {
        const sideKey = idCardState.activeSide;
        if (!sideKey || !cropCanvas || !idCardState[sideKey]?.img) return;
        const base = getRotatedIdSideCanvas(sideKey);
        const maxDim = 900;
        const scale = Math.min(1, maxDim / Math.max(base.width, base.height));
        const cw = Math.max(1, Math.round(base.width * scale));
        const ch = Math.max(1, Math.round(base.height * scale));
        cropCanvas.width = cw;
        cropCanvas.height = ch;
        const ctx = cropCanvas.getContext('2d');
        ctx.drawImage(base, 0, 0, cw, ch);

        if (!idCardState.draftQuad) {
            const box = idCardState.draftNorm || makeDefaultIdCropNorm(cw, ch);
            idCardState.draftNorm = box;
            idCardState.draftQuad = normBoxToQuad(box);
        }
        const quad = idCardState.draftQuad;
        const pts = quad.map((p) => ({ x: p.x * cw, y: p.y * ch }));

        // Dim outside the 4-corner polygon using evenodd fill rule
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, 0, cw, ch);
        ctx.moveTo(pts[0].x, pts[0].y);
        ctx.lineTo(pts[1].x, pts[1].y);
        ctx.lineTo(pts[2].x, pts[2].y);
        ctx.lineTo(pts[3].x, pts[3].y);
        ctx.closePath();
        ctx.fillStyle = 'rgba(15, 23, 42, 0.52)';
        ctx.fill('evenodd');
        ctx.restore();

        // Crisp 4-edge selection outline
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(pts[0].x, pts[0].y);
        ctx.lineTo(pts[1].x, pts[1].y);
        ctx.lineTo(pts[2].x, pts[2].y);
        ctx.lineTo(pts[3].x, pts[3].y);
        ctx.closePath();
        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = 3;
        ctx.stroke();
        ctx.strokeStyle = '#1976FF';
        ctx.lineWidth = 1.75;
        ctx.stroke();
        ctx.restore();

        // Large touch-friendly draggable corner dots
        pts.forEach((p) => {
            ctx.beginPath();
            ctx.arc(p.x, p.y, 10, 0, Math.PI * 2);
            ctx.fillStyle = '#1976FF';
            ctx.fill();
            ctx.lineWidth = 2.5;
            ctx.strokeStyle = '#ffffff';
            ctx.stroke();
        });
    }

    function openIdCropperFor(sideKey, triggerAutoDetect = false) {
        const slot = idCardState[sideKey];
        if (!slot?.img) return;
        idCardState.activeSide = sideKey;
        const base = getRotatedIdSideCanvas(sideKey);
        const defBox = slot.cropNorm ? { ...slot.cropNorm } : makeDefaultIdCropNorm(base.width, base.height);
        idCardState.draftNorm = defBox;
        idCardState.draftQuad = slot.quadNorm
            ? slot.quadNorm.map((p) => ({ x: p.x, y: p.y }))
            : normBoxToQuad(defBox);
        if (cropTitleEl) {
            cropTitleEl.innerHTML = `<i class="bi bi-crop me-1"></i>Crop ${sideKey === 'front' ? '1. Front Side' : '2. Back Side'}`;
        }
        setDetectStatus('', false);
        cropBox?.classList.remove('d-none');
        drawIdCropCanvas();
        cropBox?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        if (triggerAutoDetect && !slot.quadNorm) {
            runIdCardAutoDetect(sideKey);
        }
    }

    async function exportCroppedIdFile(sideKey, fullImage = false) {
        const slot = idCardState[sideKey];
        if (!slot?.img) return null;
        const base = getRotatedIdSideCanvas(sideKey);
        const out = document.createElement('canvas');

        // 100% Offline Pure-JS Perspective Deskew (CamScanner style)
        if (!fullImage && slot.quadNorm && slot.quadNorm.length === 4) {
            try {
                const warped = warpPerspectivePureJs(base, slot.quadNorm);
                if (warped) {
                    return await new Promise((resolve) => {
                        warped.toBlob((blob) => {
                            resolve(new File([blob], `${sideKey}-id-card.jpg`, { type: 'image/jpeg' }));
                        }, 'image/jpeg', 0.94);
                    });
                }
            } catch (warpErr) {
                // Fall through safely to bounding-box crop
            }
        }

        // Safe rectangular bounding-box fallback (from quad bounds or cropNorm)
        let norm = (!fullImage && slot.cropNorm) ? slot.cropNorm : { x: 0, y: 0, w: 1, h: 1 };
        if (!fullImage && slot.quadNorm && slot.quadNorm.length === 4) {
            const xs = slot.quadNorm.map((p) => p.x);
            const ys = slot.quadNorm.map((p) => p.y);
            const minX = Math.max(0, Math.min(...xs));
            const minY = Math.max(0, Math.min(...ys));
            const maxX = Math.min(1, Math.max(...xs));
            const maxY = Math.min(1, Math.max(...ys));
            norm = { x: minX, y: minY, w: Math.max(0.05, maxX - minX), h: Math.max(0.05, maxY - minY) };
        }
        const sx = Math.max(0, Math.round(norm.x * base.width));
        const sy = Math.max(0, Math.round(norm.y * base.height));
        const sw = Math.max(10, Math.min(base.width - sx, Math.round(norm.w * base.width)));
        const sh = Math.max(10, Math.min(base.height - sy, Math.round(norm.h * base.height)));

        out.width = sw;
        out.height = sh;
        out.getContext('2d').drawImage(base, sx, sy, sw, sh, 0, 0, sw, sh);

        return new Promise((resolve) => {
            out.toBlob((blob) => {
                resolve(new File([blob], `${sideKey}-id-card.jpg`, { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.94);
        });
    }

    function getSelectedIdCardLayout() {
        const checked = document.querySelector('input[name="idCardLayout"]:checked');
        return checked && checked.value === 'vertical' ? 'vertical' : 'horizontal';
    }

    async function refreshIdCardPreview() {
        if (!idCardState.front.file) return;
        const hasBack = !!idCardState.back.file;
        const layout = getSelectedIdCardLayout();
        if (idPreviewStatus) {
            idPreviewStatus.textContent = hasBack
                ? `Generating ${layout} A4 sheet (Front + Back) & calculating price...`
                : 'Generating single-side A4 sheet (top center) & calculating price...';
        }
        const fd = new FormData();
        fd.append('shop_slug', shopSlug);
        fd.append('front_image', idCardState.front.file);
        if (hasBack) {
            fd.append('back_image', idCardState.back.file);
        }
        fd.append('layout', layout);
        window.showPortalLoader?.('Please Wait...', hasBack ? `Generating A4 ${layout} sheet (Front + Back)...` : 'Generating A4 sheet (Front Side)...');
        try {
            const res = await fetch(`${API_BASE}/documents/upload-id-card`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: fd,
            });
            const data = await parseApiJsonSafely(res, 'Could not generate preview.');
            if (res.ok && data.success && data.data) {
                uploadedDocId = data.data.id;
                uploadedDocToken = data.data.upload_token || null;
                idPreviewImg.src = data.data.preview_url;
                const titleEl = document.getElementById('idCardPreviewTitle');
                if (titleEl) {
                    const label = hasBack
                        ? `A4 ${layout === 'vertical' ? 'Vertical' : 'Horizontal'} Sheet Preview (Front + Back)`
                        : 'A4 Sheet Preview (Front Side — Top Center)';
                    titleEl.innerHTML = `<i class="bi bi-check-circle me-1"></i>${label}`;
                }
                idPreviewWrap.classList.remove('d-none');
                idPreviewStatus.innerHTML = hasBack
                    ? '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>A4 sheet ready for Pay &amp; Print!</span>'
                    : '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>1-side A4 sheet ready! You can Pay &amp; Print now or upload <strong>2. Back Side</strong> too.</span>';
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
                if (typeof calculatePrice === 'function') await calculatePrice();
            } else {
                idPreviewStatus.textContent = data.message || 'Could not generate preview.';
            }
        } catch (e) {
            idPreviewStatus.textContent = 'Network error generating preview.';
        } finally {
            window.hidePortalLoader?.();
        }
    }

    document.querySelectorAll('input[name="idCardLayout"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (idCardState.front.file) {
                refreshIdCardPreview();
            }
        });
    });

    async function handleIdSideUpload(sideKey, inputEl) {
        const raw = inputEl?.files?.[0];
        if (!raw) return;
        const statusTarget = sideKey === 'front' ? frontStatusEl : backStatusEl;
        if (statusTarget) statusTarget.textContent = 'Loading image...';

        let file;
        try {
            file = await window.normalizeUploadImageFile(raw);
        } catch (convErr) {
            if (statusTarget) {
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = convErr?.message || 'Invalid image.';
                statusTarget.replaceChildren(errSpan);
            }
            return;
        }

        const idLimitMb = getActiveUploadLimitMb('id_card');
        if (file.size > idLimitMb * 1024 * 1024) {
            if (statusTarget) statusTarget.innerHTML = `<span class="text-danger">File exceeds the maximum upload limit of ${idLimitMb} MB for Aadhar / PAN mode.</span>`;
            if (inputEl) inputEl.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                idCardState[sideKey] = { img, rot: 0, file: null, cropNorm: null, quadNorm: null };
                (sideKey === 'front' ? recropFrontBtn : recropBackBtn)?.classList.remove('d-none');
                if (statusTarget) statusTarget.innerHTML = '<span class="text-primary fw-semibold">Ready to crop below</span>';
                openIdCropperFor(sideKey, true);
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(file);
    }

    async function commitIdCrop(fullImage) {
        const sideKey = idCardState.activeSide;
        if (!sideKey) return;
        if (fullImage) {
            idCardState[sideKey].cropNorm = null;
            idCardState[sideKey].quadNorm = null;
        } else if (idCardState.draftQuad && idCardState.draftQuad.length === 4) {
            idCardState[sideKey].quadNorm = idCardState.draftQuad.map((p) => ({ x: p.x, y: p.y }));
            const xs = idCardState.draftQuad.map((p) => p.x);
            const ys = idCardState.draftQuad.map((p) => p.y);
            const minX = Math.max(0, Math.min(...xs));
            const minY = Math.max(0, Math.min(...ys));
            idCardState[sideKey].cropNorm = {
                x: minX,
                y: minY,
                w: Math.max(0.05, Math.min(1, Math.max(...xs)) - minX),
                h: Math.max(0.05, Math.min(1, Math.max(...ys)) - minY),
            };
        } else if (idCardState.draftNorm) {
            idCardState[sideKey].cropNorm = { ...idCardState.draftNorm };
        }
        idCardState.detectRunId++;
        setDetectStatus('', false);
        idCardState[sideKey].file = await exportCroppedIdFile(sideKey, fullImage);
        cropBox?.classList.add('d-none');
        idCardState.activeSide = null;

        const statusTarget = sideKey === 'front' ? frontStatusEl : backStatusEl;
        if (statusTarget) {
            statusTarget.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>${fullImage ? 'Full image ready' : 'Cropped & ready'}</span>`;
        }

        if (idCardState.front.file) {
            await refreshIdCardPreview();
        } else if (sideKey === 'back' && !idCardState.front.file && idPreviewStatus) {
            idPreviewStatus.innerHTML = '<span class="text-primary">Back cropped! Please upload <strong>1. Front Side</strong> to generate the A4 sheet.</span>';
        }
    }

    // Pointer drag & corner-resize events for ID Card cropper
    if (cropCanvas) {
        const getCanvasNorm = (e) => {
            const r = cropCanvas.getBoundingClientRect();
            return {
                x: Math.max(0, Math.min(1, (e.clientX - r.left) / Math.max(1, r.width))),
                y: Math.max(0, Math.min(1, (e.clientY - r.top) / Math.max(1, r.height))),
            };
        };

        cropCanvas.addEventListener('pointerdown', (e) => {
            if (!idCardState.activeSide || !idCardState.draftQuad) return;
            cropCanvas.setPointerCapture(e.pointerId);
            const p = getCanvasNorm(e);
            const quad = idCardState.draftQuad;
            const tol = 0.085;

            let nearestIdx = -1;
            let nearestDist = tol;
            quad.forEach((pt, idx) => {
                const d = Math.hypot(p.x - pt.x, p.y - pt.y);
                if (d < nearestDist) {
                    nearestDist = d;
                    nearestIdx = idx;
                }
            });

            if (nearestIdx !== -1) {
                idCardState.interaction = {
                    mode: 'corner',
                    cornerIdx: nearestIdx,
                    startX: p.x,
                    startY: p.y,
                    origQuad: quad.map((pt) => ({ x: pt.x, y: pt.y })),
                };
            } else if (isPointInQuad(p, quad)) {
                idCardState.interaction = {
                    mode: 'move',
                    startX: p.x,
                    startY: p.y,
                    origQuad: quad.map((pt) => ({ x: pt.x, y: pt.y })),
                };
            }
        });

        cropCanvas.addEventListener('pointermove', (e) => {
            if (!idCardState.interaction) return;
            const p = getCanvasNorm(e);
            const it = idCardState.interaction;

            if (it.mode === 'corner') {
                const next = it.origQuad.map((pt) => ({ x: pt.x, y: pt.y }));
                next[it.cornerIdx] = {
                    x: Math.max(0, Math.min(1, p.x)),
                    y: Math.max(0, Math.min(1, p.y)),
                };
                idCardState.draftQuad = next;
            } else if (it.mode === 'move') {
                let dx = p.x - it.startX;
                let dy = p.y - it.startY;
                const xs = it.origQuad.map((pt) => pt.x);
                const ys = it.origQuad.map((pt) => pt.y);
                dx = Math.max(-Math.min(...xs), Math.min(1 - Math.max(...xs), dx));
                dy = Math.max(-Math.min(...ys), Math.min(1 - Math.max(...ys), dy));
                idCardState.draftQuad = it.origQuad.map((pt) => ({ x: pt.x + dx, y: pt.y + dy }));
            }
            drawIdCropCanvas();
        });

        cropCanvas.addEventListener('pointerup', () => {
            idCardState.interaction = null;
        });
        cropCanvas.addEventListener('pointercancel', () => {
            idCardState.interaction = null;
        });
    }

    cropRatioSel?.addEventListener('change', () => {
        if (!idCardState.activeSide) return;
        const base = getRotatedIdSideCanvas(idCardState.activeSide);
        const defBox = makeDefaultIdCropNorm(base.width, base.height);
        idCardState.draftNorm = defBox;
        idCardState.draftQuad = normBoxToQuad(defBox);
        drawIdCropCanvas();
    });
    cropAutoDetectBtn?.addEventListener('click', () => {
        if (!idCardState.activeSide) return;
        runIdCardAutoDetect(idCardState.activeSide);
    });
    cropRotateBtn?.addEventListener('click', () => {
        if (!idCardState.activeSide) return;
        idCardState[idCardState.activeSide].rot = (idCardState[idCardState.activeSide].rot + 90) % 360;
        idCardState[idCardState.activeSide].quadNorm = null;
        idCardState[idCardState.activeSide].cropNorm = null;
        const base = getRotatedIdSideCanvas(idCardState.activeSide);
        const defBox = makeDefaultIdCropNorm(base.width, base.height);
        idCardState.draftNorm = defBox;
        idCardState.draftQuad = normBoxToQuad(defBox);
        drawIdCropCanvas();
        runIdCardAutoDetect(idCardState.activeSide);
    });
    cropApplyBtn?.addEventListener('click', () => commitIdCrop(false));
    cropSkipBtn?.addEventListener('click', () => commitIdCrop(true));
    recropFrontBtn?.addEventListener('click', () => openIdCropperFor('front'));
    recropBackBtn?.addEventListener('click', () => openIdCropperFor('back'));

    frontInput?.addEventListener('change', () => handleIdSideUpload('front', frontInput));
    backInput?.addEventListener('change', () => handleIdSideUpload('back', backInput));
})();
