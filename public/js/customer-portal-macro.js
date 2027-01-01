if (!window.__macroPrintInitialized) {
window.__macroPrintInitialized = true;
// Isolated Macro Print Module (Multi-Photo Auto A4 Page Packing)
(function () {
    const inputEl = document.getElementById('macroPrintImagesInput');
    const perPageEl = document.getElementById('macroPerPageSelect');
    const borderToggleEl = document.getElementById('macroBorderToggle');
    const thumbsRow = document.getElementById('macroThumbsRow');
    const estimateBadge = document.getElementById('macroPageEstimateBadge');
    const clearBtn = document.getElementById('macroClearBtn');
    const generateBtn = document.getElementById('macroGenerateBtn');
    const previewLink = document.getElementById('macroPdfPreviewLink');
    const statusEl = document.getElementById('macroPrintStatus');

    if (!inputEl) return;

    // Each entry: { file: File, rotationDeg: 0 | 90 | 180 | 270 }
    let selectedFiles = [];
    let _macroRebuildTimer = null;
    let _macroBuildSeq = 0;

    function scheduleMacroRebuild(delayMs = 450) {
        if (_macroRebuildTimer) clearTimeout(_macroRebuildTimer);
        _macroRebuildTimer = setTimeout(() => {
            _macroRebuildTimer = null;
            buildAndUploadMacroPdf();
        }, delayMs);
    }

    function renderSelectedState() {
        const perPage = parseInt(perPageEl?.value || '4', 10) || 4;
        const count = selectedFiles.length;
        const estPages = count > 0 ? Math.ceil(count / perPage) : 0;
        if (estimateBadge) {
            estimateBadge.textContent = count > 0 ? `${count} item(s) → ${estPages} A4 page(s)` : '0 items';
        }
        if (thumbsRow) {
            thumbsRow.innerHTML = '';
            thumbsRow.classList.toggle('d-none', count === 0);
            selectedFiles.forEach((entry, idx) => {
                const file = entry.file;
                const rot = Number(entry.rotationDeg || 0) % 360;
                const wrap = document.createElement('div');
                wrap.className = 'position-relative border rounded overflow-hidden bg-light';
                wrap.style.cssText = 'width:68px;height:68px;';
                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.alt = file.name;
                img.style.cssText = `width:100%;height:100%;object-fit:cover;transition:transform 0.2s ease;transform:rotate(${rot}deg);`;
                img.onload = () => URL.revokeObjectURL(img.src);
                img.onerror = () => URL.revokeObjectURL(img.src);

                const rotateBtn = document.createElement('button');
                rotateBtn.type = 'button';
                rotateBtn.className = 'btn btn-dark bg-opacity-75 text-white btn-sm position-absolute top-0 start-0 p-0 d-flex align-items-center justify-content-center border-0 macro-rotate-thumb-btn';
                rotateBtn.style.cssText = 'width:20px;height:20px;line-height:1;font-size:10px;border-radius:0 0 6px 0;';
                rotateBtn.setAttribute('aria-label', 'Rotate photo 90 degrees');
                rotateBtn.title = 'Rotate 90°';
                rotateBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
                rotateBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    entry.rotationDeg = (Number(entry.rotationDeg || 0) + 90) % 360;
                    img.style.transform = `rotate(${entry.rotationDeg}deg)`;
                    scheduleMacroRebuild(450);
                });

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 p-0 d-flex align-items-center justify-content-center macro-remove-thumb-btn';
                removeBtn.style.cssText = 'width:20px;height:20px;line-height:1;font-size:11px;border-radius:0 0 0 6px;';
                removeBtn.setAttribute('aria-label', 'Remove photo');
                removeBtn.title = 'Remove photo';
                removeBtn.innerHTML = '<i class="bi bi-x"></i>';
                removeBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    if (_macroRebuildTimer) {
                        clearTimeout(_macroRebuildTimer);
                        _macroRebuildTimer = null;
                    }
                    selectedFiles.splice(idx, 1);
                    renderSelectedState();
                    if (selectedFiles.length > 0) {
                        await buildAndUploadMacroPdf();
                    } else {
                        uploadedDocId = null;
                        uploadedDocToken = null;
                        previewLink?.classList.add('d-none');
                        document.getElementById('macroPdfPreviewWrap')?.classList.add('d-none');
                        if (statusEl) statusEl.textContent = '';
                    }
                });

                const pageTag = document.createElement('span');
                pageTag.className = 'badge bg-dark bg-opacity-75 position-absolute bottom-0 start-0';
                pageTag.style.fontSize = '9px';
                pageTag.textContent = `P${Math.floor(idx / perPage) + 1}`;
                wrap.appendChild(img);
                wrap.appendChild(rotateBtn);
                wrap.appendChild(removeBtn);
                wrap.appendChild(pageTag);
                thumbsRow.appendChild(wrap);
            });
        }
        clearBtn?.classList.toggle('d-none', count === 0);
        generateBtn?.classList.toggle('d-none', count === 0);
    }

    async function renderMacroPdfInlinePreview(previewUrl, totalPagesCount) {
        const wrap = document.getElementById('macroPdfPreviewWrap');
        const pagesEl = document.getElementById('macroPdfPreviewPages');
        const titleEl = document.getElementById('macroPdfPreviewTitle');
        if (!wrap || !pagesEl || !previewUrl) return;

        wrap.classList.remove('d-none');
        if (titleEl) {
            titleEl.innerHTML = `<i class="bi bi-file-earmark-pdf-fill me-1"></i>Generated A4 PDF Preview (${totalPagesCount || 1} page${(totalPagesCount || 1) > 1 ? 's' : ''})`;
        }
        pagesEl.innerHTML = '<div class="small text-muted py-3"><span class="spinner-border spinner-border-sm me-1"></span>Rendering PDF preview...</div>';

        try {
            const pdfjsLib = await ensurePdfJsLoaded();
            const pdf = await pdfjsLib.getDocument({ url: previewUrl, withCredentials: false }).promise;
            pagesEl.innerHTML = '';
            const pageCount = pdf.numPages || 1;
            const maxPreviewPages = Math.min(pageCount, 12);

            for (let p = 1; p <= maxPreviewPages; p++) {
                const page = await pdf.getPage(p);
                const baseVp = page.getViewport({ scale: 1 });
                const targetW = pageCount === 1 ? 260 : 185;
                const scale = targetW / baseVp.width;
                const vp = page.getViewport({ scale });

                const card = document.createElement('div');
                card.className = 'bg-white border rounded-2 p-1 shadow-sm text-center';

                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(vp.width);
                canvas.height = Math.ceil(vp.height);
                canvas.style.maxWidth = '100%';
                canvas.style.height = 'auto';
                canvas.className = 'rounded-1 d-block';

                const label = document.createElement('div');
                label.className = 'text-muted fw-semibold mt-1';
                label.style.fontSize = '0.68rem';
                label.textContent = `Page ${p} / ${pageCount}`;

                card.appendChild(canvas);
                card.appendChild(label);
                pagesEl.appendChild(card);

                await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
            }
            if (pageCount > maxPreviewPages) {
                const moreNote = document.createElement('div');
                moreNote.className = 'w-100 text-center small text-muted mt-1';
                moreNote.textContent = `+${pageCount - maxPreviewPages} more page(s). Click "Preview A4 PDF" to view all.`;
                pagesEl.appendChild(moreNote);
            }
        } catch (err) {
            pagesEl.innerHTML = '';
            const iframe = document.createElement('iframe');
            iframe.src = previewUrl;
            iframe.title = 'Generated A4 PDF Preview';
            iframe.className = 'w-100 rounded border bg-white';
            iframe.style.height = '320px';
            pagesEl.appendChild(iframe);
        }
    }

    async function buildAndUploadMacroPdf() {
        if (selectedFiles.length === 0) return;
        if (typeof window.ensurePortalOnline === 'function' && !window.ensurePortalOnline(statusEl)) {
            return;
        }
        const mySeq = ++_macroBuildSeq;
        const perPage = parseInt(perPageEl?.value || '4', 10) || 4;
        const showBorder = borderToggleEl ? borderToggleEl.checked : true;
        const maxSide = perPage <= 2 ? 1800 : 1400;
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-primary">Optimizing photos &amp; preparing A4 pages...</span>';
        }
        previewLink?.classList.add('d-none');

        const BATCH_SIZE = 12; // Stays safely under PHP's default max_file_uploads = 20 on every host
        const totalFiles = selectedFiles.length;
        const batchTotal = Math.ceil(totalFiles / BATCH_SIZE);
        const useBatched = batchTotal > 1;
        const batchId = useBatched
            ? `mp-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`
            : null;

        window.showPortalLoader?.('Please Wait...', `Creating your PDF from ${totalFiles} image(s)...`);
        try {
            let res = null;
            let data = null;

            for (let b = 0; b < batchTotal; b++) {
                if (mySeq !== _macroBuildSeq) return;
                const start = b * BATCH_SIZE;
                const chunk = selectedFiles.slice(start, start + BATCH_SIZE);
                const fd = new FormData();
                fd.append('shop_slug', shopSlug);
                fd.append('per_page', String(perPage));
                fd.append('show_border', showBorder ? '1' : '0');
                if (useBatched) {
                    fd.append('batch_id', batchId);
                    fd.append('batch_index', String(b));
                    fd.append('batch_total', String(batchTotal));
                    const sentSoFar = Math.min(totalFiles, start + chunk.length);
                    const pct = Math.max(5, Math.min(92, Math.round((sentSoFar / totalFiles) * 90)));
                    window.setPortalLoaderProgress?.(
                        b === batchTotal - 1 ? null : pct,
                        b === batchTotal - 1 ? `Generating A4 PDF (${totalFiles} photos)...` : `Uploading batch ${b + 1} of ${batchTotal} (${sentSoFar}/${totalFiles} photos)...`,
                        b === batchTotal - 1 ? 'Combining all photos at 300 DPI' : 'Sending optimized photos safely in batches'
                    );
                }

                for (const entry of chunk) {
                    let normalized = await window.normalizeUploadImageFile(entry.file);
                    if (typeof window.optimizeUploadImageFile === 'function') {
                        normalized = await window.optimizeUploadImageFile(normalized, {
                            maxSide,
                            quality: 0.92,
                            skipMaxBytes: 450 * 1024,
                            rotationDeg: Number(entry.rotationDeg || 0) % 360,
                        });
                    }
                    fd.append('images[]', normalized);
                }

                res = await fetch(`${API_BASE}/documents/upload-macro-print`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: fd,
                });
                data = await parseApiJsonSafely(res, 'Could not generate Macro Print PDF.');
                if (!res.ok || !data.success) {
                    break;
                }
            }

            if (mySeq !== _macroBuildSeq) return;
            if (res && res.ok && data && data.success && data.data) {
                uploadedDocId = data.data.id;
                uploadedDocToken = data.data.upload_token || null;
                if (previewLink && data.data.preview_url) {
                    previewLink.href = data.data.preview_url;
                    previewLink.classList.remove('d-none');
                }
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
                if (statusEl) {
                    statusEl.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>${data.data.photo_count} photos packed onto ${data.data.page_count} A4 page(s). Ready to Pay &amp; Print!</span>`;
                }
                if (data.data.preview_url) {
                    await renderMacroPdfInlinePreview(data.data.preview_url, data.data.page_count);
                }
                if (typeof calculatePrice === 'function') await calculatePrice();
            } else if (statusEl) {
                document.getElementById('macroPdfPreviewWrap')?.classList.add('d-none');
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = (data && data.message) || 'Could not generate Macro Print PDF.';
                statusEl.replaceChildren(errSpan);
            }
        } catch (err) {
            if (mySeq !== _macroBuildSeq) return;
            if (statusEl) {
                document.getElementById('macroPdfPreviewWrap')?.classList.add('d-none');
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = err?.message || 'Network error generating Macro Print PDF.';
                statusEl.replaceChildren(errSpan);
            }
        } finally {
            if (mySeq === _macroBuildSeq) {
                window.hidePortalLoader?.();
            }
        }
    }

    async function ensurePdfJsLoaded() {
        if (window.pdfjsLib) return window.pdfjsLib;
        await new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
            s.onload = resolve;
            s.onerror = () => reject(new Error('Could not load PDF renderer library.'));
            document.head.appendChild(s);
        });
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        return window.pdfjsLib;
    }

    async function extractPdfPagesAsImages(pdfFile, maxRemaining) {
        const pdfjsLib = await ensurePdfJsLoaded();
        const buf = await pdfFile.arrayBuffer();
        const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
        const total = Math.min(pdf.numPages, Math.max(1, maxRemaining));
        const baseName = (pdfFile.name || 'document').replace(/\.pdf$/i, '');
        const pageFiles = [];

        for (let p = 1; p <= total; p++) {
            if (statusEl) {
                statusEl.innerHTML = `<span class="text-primary">Rendering PDF page ${p} of ${total}...</span>`;
            }
            const page = await pdf.getPage(p);
            const baseVp = page.getViewport({ scale: 1 });
            const scale = Math.min(3.0, Math.max(1.8, 2000 / Math.max(1, baseVp.width)));
            const vp = page.getViewport({ scale });

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(vp.width));
            canvas.height = Math.max(1, Math.round(vp.height));
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            await page.render({ canvasContext: ctx, viewport: vp }).promise;

            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.95));
            if (blob) {
                pageFiles.push(new File([blob], `${baseName}-p${p}.jpg`, { type: 'image/jpeg' }));
            }
        }
        return pageFiles;
    }

    inputEl.addEventListener('change', async () => {
        const picked = Array.from(inputEl.files || []);
        if (!picked.length) return;
        inputEl.value = '';

        const maxMacroItems = 48;
        const macroLimitMb = getActiveUploadLimitMb('macro_print');
        const skippedTooLarge = [];
        window.showPortalLoader?.('Please Wait...', 'Reading selected photos / PDF pages...');
        try {
            for (const f of picked) {
                if (selectedFiles.length >= maxMacroItems) break;
                const isPdf = (f.type || '').toLowerCase() === 'application/pdf' || /\.pdf$/i.test(f.name || '');
                if (isPdf) {
                    const remaining = maxMacroItems - selectedFiles.length;
                    window.updatePortalLoaderText?.('Please Wait...', `Extracting pages from ${f.name}...`);
                    const pageImgs = await extractPdfPagesAsImages(f, remaining);
                    pageImgs.forEach((pf) => {
                        if (selectedFiles.length < maxMacroItems) {
                            selectedFiles.push({ file: pf, rotationDeg: 0 });
                        }
                    });
                } else if (f.size > macroLimitMb * 1024 * 1024) {
                    skippedTooLarge.push(f.name);
                } else {
                    selectedFiles.push({ file: f, rotationDeg: 0 });
                }
            }
        } catch (err) {
            if (statusEl) {
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = err?.message || 'Could not read selected PDF/image.';
                statusEl.replaceChildren(errSpan);
            }
        } finally {
            window.hidePortalLoader?.();
        }

        renderSelectedState();
        if (skippedTooLarge.length > 0 && statusEl) {
            statusEl.innerHTML = `<span class="text-danger">Skipped ${skippedTooLarge.length} file(s) exceeding ${macroLimitMb} MB Macro Print limit.</span>`;
        }
        if (selectedFiles.length > 0) {
            await buildAndUploadMacroPdf();
        }
    });

    perPageEl?.addEventListener('change', async () => {
        renderSelectedState();
        if (selectedFiles.length > 0) {
            await buildAndUploadMacroPdf();
        }
    });

    borderToggleEl?.addEventListener('change', async () => {
        if (selectedFiles.length > 0) {
            await buildAndUploadMacroPdf();
        }
    });

    generateBtn?.addEventListener('click', buildAndUploadMacroPdf);

    window.resetMacroPrintFlow = function () {
        if (_macroRebuildTimer) {
            clearTimeout(_macroRebuildTimer);
            _macroRebuildTimer = null;
        }
        _macroBuildSeq++;
        selectedFiles = [];
        if (inputEl) inputEl.value = '';
        previewLink?.classList.add('d-none');
        if (previewLink) previewLink.href = '#';
        const pWrap = document.getElementById('macroPdfPreviewWrap');
        const pPages = document.getElementById('macroPdfPreviewPages');
        if (pWrap) pWrap.classList.add('d-none');
        if (pPages) pPages.innerHTML = '';
        if (statusEl) statusEl.textContent = '';
        renderSelectedState();
    };

    clearBtn?.addEventListener('click', window.resetMacroPrintFlow);
})();
}
