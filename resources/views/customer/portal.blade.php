<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $shop->name }} – Scan. Upload. Pay. Print.</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #f1f5f9;
            color: #0f172a;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            padding-bottom: 48px;
        }
        .cool-topbar {
            background: radial-gradient(circle at 85% 15%, rgba(56, 189, 248, 0.25), transparent 40%),
                        linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #4338ca 100%);
            color: #fff;
            padding: 18px 0 38px;
            border-bottom-left-radius: 28px;
            border-bottom-right-radius: 28px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.22);
        }
        .shop-avatar {
            width: 48px; height: 48px; border-radius: 14px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            backdrop-filter: blur(10px);
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.4rem; color: #fff; flex-shrink: 0;
        }
        .glass-pill {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.24);
            backdrop-filter: blur(10px);
            color: #fff;
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .step-strip {
            display: flex; gap: 8px; margin-top: 14px; flex-wrap: wrap;
        }
        .step-chip {
            background: rgba(15, 23, 42, 0.35);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 0.74rem;
            color: #e2e8f0;
        }
        .md-sheet {
            max-width: 580px;
            margin: -22px auto 0;
            padding: 0 14px;
        }
        .md-card {
            background: #fff;
            border-radius: 18px;
            border: 1px solid rgba(226, 232, 240, 0.8);
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
            padding: 20px;
            margin-bottom: 16px;
        }
        .upload-zone {
            border: 2px dashed #cbd5e1;
            border-radius: 14px;
            padding: 24px 16px;
            text-align: center;
            background: #f8fafc;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .upload-zone:hover { border-color: #4338ca; background: #eef2ff; }
        .mode-btn {
            border: 2px solid #e2e8f0;
            border-radius: 14px;
            padding: 13px 10px;
            background: #fff;
            cursor: pointer;
            transition: all 0.18s ease;
            text-align: center;
            width: 100%;
        }
        .mode-btn.active {
            border-color: #4338ca;
            background: #eef2ff;
            box-shadow: 0 4px 12px rgba(67, 56, 202, 0.16);
        }
        .studio-canvas-wrap {
            background: #e2e8f0;
            border-radius: 12px;
            padding: 12px;
            text-align: center;
            overflow: hidden;
        }
        #studioCanvas {
            max-width: 100%;
            max-height: 320px;
            background: #fff;
            border-radius: 6px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.14);
        }
        .btn-pay {
            background: linear-gradient(135deg, #059669, #10b981);
            border: 0;
            color: #fff;
            font-weight: 700;
            border-radius: 14px;
            padding: 14px;
            font-size: 1rem;
            box-shadow: 0 6px 18px rgba(16, 185, 129, 0.3);
        }
        .btn-pay:disabled { background: #94a3b8; box-shadow: none; }
    </style>
</head>
<body>

<header class="cool-topbar">
    <div class="container" style="max-width: 580px;">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="d-flex align-items-center gap-3">
                <span class="shop-avatar"><i class="bi bi-printer-fill"></i></span>
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small fw-semibold text-info">PrintKaro Express</span>
                        <span class="badge bg-success-subtle text-success rounded-pill" style="font-size: 0.68rem;">● Ready</span>
                    </div>
                    <h4 class="fw-bold mb-0">{{ $shop->name }}</h4>
                    <div class="small opacity-75"><i class="bi bi-geo-alt-fill me-1"></i>{{ $shop->city }}, {{ $shop->state }}</div>
                </div>
            </div>
            <span class="glass-pill flex-shrink-0">
                <i class="bi bi-shield-check me-1"></i>Max {{ $shop->settings?->max_file_size_mb ?? 25 }}MB
            </span>
        </div>
        <div class="step-strip">
            <span class="step-chip">1. Upload</span>
            <span class="step-chip">2. Crop / Passport Auto-Fill</span>
            <span class="step-chip">3. Pay &amp; Print</span>
        </div>
    </div>
</header>

<div class="md-sheet">
    <!-- Step 1: Upload -->
    <div class="md-card">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill bg-primary">1</span>
                <h6 class="fw-bold mb-0">Upload Document or Photo</h6>
            </div>
            <span class="small text-muted">PDF, JPG, PNG</span>
        </div>

        <label for="docFile" class="upload-zone d-block mb-0">
            <i class="bi bi-cloud-arrow-up fs-1 text-primary d-block mb-1"></i>
            <div class="fw-semibold">Tap to choose PDF or Photo</div>
            <div class="small text-muted">Private storage &bull; Auto-deleted after printing</div>
            <input type="file" id="docFile" class="d-none" accept=".pdf,.jpg,.jpeg,.png">
        </label>

        <div id="uploadStatus" class="small mt-2"></div>

        <div id="docPreviewBox" class="mt-3 d-none p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center">
            <div class="text-truncate me-2">
                <div class="fw-semibold text-truncate" id="docName"></div>
                <div class="small text-muted">Pages: <strong id="docPages">1</strong></div>
            </div>
            <a id="docPreviewLink" href="#" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill flex-shrink-0">
                <i class="bi bi-eye me-1"></i>Preview
            </a>
        </div>
    </div>

    <!-- Step 1.5: Photo & Passport Auto-Fill Studio (for JPG/PNG) -->
    <div class="md-card d-none" id="editStudioCard">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill bg-indigo" style="background:#4338ca;">Edit</span>
                <h6 class="fw-bold mb-0">Photo &amp; Passport Sheet Studio</h6>
            </div>
            <button type="button" class="btn btn-link btn-sm text-decoration-none p-0" onclick="resetStudio()">Reset</button>
        </div>
        <p class="small text-muted mb-3">Auto-crop your photo or auto-fill an A4 page with Passport-size copies before printing.</p>

        <div class="studio-canvas-wrap mb-3">
            <canvas id="studioCanvas" style="touch-action: none;"></canvas>
        </div>
        <div id="cropHint" class="alert alert-info py-1 px-2 small d-none mb-2">
            Drag on the photo to select crop area, then click <strong>Apply Crop</strong>.
        </div>

        <div class="row g-2 mb-3">
            <div class="col-4">
                <button type="button" id="manualCropBtn" class="btn btn-outline-dark btn-sm w-100" onclick="startManualCrop()">
                    <i class="bi bi-crop me-1"></i> Manual Crop
                </button>
            </div>
            <div class="col-4 d-none" id="applyCropWrap">
                <button type="button" class="btn btn-success btn-sm w-100" onclick="applyManualCrop()">
                    <i class="bi bi-check-lg me-1"></i> Apply Crop
                </button>
            </div>
            <div class="col-4">
                <button type="button" class="btn btn-outline-dark btn-sm w-100" onclick="applyAutoCrop()">
                    <i class="bi bi-magic me-1"></i> Auto-Crop
                </button>
            </div>
            <div class="col-4">
                <button type="button" class="btn btn-outline-dark btn-sm w-100" onclick="rotateImage()">
                    <i class="bi bi-arrow-clockwise me-1"></i> Rotate 90°
                </button>
            </div>
            <div class="col-12">
                <select id="passportCount" class="form-select form-select-sm" onchange="onPassportCountChange()">
                    <option value="0" selected>Single Photo (No Grid)</option>
                    <option value="6">Passport Sheet: 6 Photos (A4)</option>
                    <option value="12">Passport Sheet: 12 Photos (A4)</option>
                    <option value="20">Passport Sheet: 20 Photos (A4)</option>
                    <option value="30">Passport Auto-Fill Full A4 (30 Photos)</option>
                </select>
            </div>
        </div>

        <button type="button" id="applyEditBtn" class="btn btn-primary btn-sm w-100 fw-semibold" onclick="saveEditedImage()">
            <i class="bi bi-check2-circle me-1"></i> Use This Edited Image for Print
        </button>
        <div id="studioStatus" class="small mt-2"></div>
    </div>

    <!-- Step 2: Print Mode (Only B&W or Color) & Simple Options -->
    <div class="md-card">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill bg-primary">2</span>
            <h6 class="fw-bold mb-0">Choose Print Mode</h6>
        </div>

        <input type="hidden" id="printMode" value="bw">
        <div class="row g-2 mb-3">
            <div class="col-6">
                <button type="button" class="mode-btn active" data-mode="bw" onclick="selectMode('bw')">
                    <i class="bi bi-file-earmark-text fs-4 d-block mb-1 text-dark"></i>
                    <div class="fw-bold small">Black &amp; White</div>
                </button>
            </div>
            <div class="col-6">
                <button type="button" class="mode-btn" data-mode="color" onclick="selectMode('color')">
                    <i class="bi bi-palette-fill fs-4 d-block mb-1 text-primary"></i>
                    <div class="fw-bold small">Color</div>
                </button>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Sides</label>
                <select id="printSide" class="form-select config-input">
                    <option value="single">Single Side</option>
                    <option value="double" @disabled(($duplexAvailability ?? 'unavailable') === 'unavailable')>Double Side {{ ($duplexAvailability ?? 'unavailable') === 'unavailable' ? '(Unavailable)' : '' }}</option>
                </select>
                <div class="mt-1" style="font-size: 0.72rem;">
                    @if(($duplexAvailability ?? 'unavailable') === 'automatic')
                        <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Double-Side Available &bull; Automatic Duplex ({{ $duplexEta }})</span>
                    @elseif(($duplexAvailability ?? 'unavailable') === 'manual')
                        <span class="text-primary fw-semibold"><i class="bi bi-arrow-repeat me-1"></i>Double-Side Available &bull; Manual Duplex ({{ $duplexEta }})</span>
                    @else
                        <span class="text-muted"><i class="bi bi-info-circle me-1"></i>Double-Side Printing Unavailable</span>
                    @endif
                </div>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Paper Size</label>
                <select id="paperSize" class="form-select config-input">
                    <option value="A4">A4</option>
                    <option value="A3">A3</option>
                    <option value="Legal">Legal</option>
                    <option value="Letter">Letter</option>
                </select>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Copies</label>
                <div class="input-group">
                    <button type="button" class="btn btn-outline-secondary" onclick="stepCopies(-1)">-</button>
                    <input type="number" id="copies" class="form-control text-center config-input" value="1" min="1" max="{{ $shop->settings?->max_copies ?? 50 }}">
                    <button type="button" class="btn btn-outline-secondary" onclick="stepCopies(1)">+</button>
                </div>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Orientation</label>
                <select id="orientation" class="form-select config-input" onchange="drawStudioPreview()">
                    <option value="portrait">Portrait</option>
                    <option value="landscape">Landscape</option>
                    <option value="auto">Auto</option>
                </select>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Pages</label>
                <input type="text" id="pageRange" class="form-control config-input" value="all" placeholder="all or 1-3">
            </div>
            <div class="col-12 mt-2">
                <input type="text" id="couponCode" class="form-control form-control-sm config-input" placeholder="Coupon Code (Optional)">
            </div>
        </div>
    </div>

    <!-- Step 3: Summary & Choose Your Payment Method -->
    @php
        $onlineEnabled = (bool) ($shop->settings?->online_payment_enabled ?? true);
        $cashEnabled = (bool) ($shop->settings?->cash_payment_enabled ?? false);
        $defaultPayMode = $onlineEnabled ? 'online' : ($cashEnabled ? 'cash' : '');
    @endphp
    <div class="md-card" id="checkoutCard">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill bg-primary">3</span>
            <h6 class="fw-bold mb-0">Choose Your Payment Method</h6>
        </div>

        @if(!$onlineEnabled && !$cashEnabled)
            <div class="alert alert-danger small mb-0">
                <i class="bi bi-exclamation-octagon-fill me-1"></i>
                <strong>Checkout Unavailable:</strong> This shop has not enabled Online or Cash payment yet. Please contact the counter staff.
            </div>
        @else
            <input type="hidden" id="selectedPaymentMode" value="{{ $defaultPayMode }}">
            <div class="row g-2 mb-3">
                @if($onlineEnabled)
                    <div class="{{ $cashEnabled ? 'col-6' : 'col-12' }}">
                        <button type="button" class="mode-btn {{ $defaultPayMode === 'online' ? 'active' : '' }}" data-paymode="online" onclick="selectPaymentMode('online')">
                            <i class="bi bi-credit-card-2-front fs-4 d-block mb-1 text-primary"></i>
                            <div class="fw-bold small">Online Payment</div>
                            <div class="text-muted" style="font-size: 0.72rem;">Pay securely online &bull; Auto-print after payment</div>
                        </button>
                    </div>
                @endif
                @if($cashEnabled)
                    <div class="{{ $onlineEnabled ? 'col-6' : 'col-12' }}">
                        <button type="button" class="mode-btn {{ $defaultPayMode === 'cash' ? 'active' : '' }}" data-paymode="cash" onclick="selectPaymentMode('cash')">
                            <i class="bi bi-cash-coin fs-4 d-block mb-1 text-success"></i>
                            <div class="fw-bold small">Cash Payment</div>
                            <div class="text-muted" style="font-size: 0.72rem;">Get Print Code &bull; Pay at counter</div>
                        </button>
                    </div>
                @endif
            </div>

            @if(!($gatewayEnabled ?? true) && $onlineEnabled)
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-exclamation-circle me-1"></i>
                    Online payment gateway is currently disabled by administrator.{{ $cashEnabled ? ' Please select Cash Payment.' : '' }}
                </div>
            @endif
            <div id="priceError" class="alert alert-danger small d-none"></div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Selected Pages &times; Copies</span>
                <span id="summarySides">-</span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Physical Sheets</span>
                <span id="summarySheets">-</span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-2">
                <span>Discount / Tax</span>
                <span id="summaryExtras">-</span>
            </div>
            <hr class="my-2">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold">Payment Amount</span>
                <span class="fw-bold fs-4 text-primary" id="summaryTotal">₹0.00</span>
            </div>
            <button type="button" id="payNowBtn" class="btn btn-pay w-100" disabled>
                <i class="bi bi-lock-fill me-1"></i> Pay &amp; Print Now
            </button>
        @endif
    </div>

    <!-- Cash Order Confirmation Screen -->
    <div class="md-card d-none text-center" id="cashConfirmationCard">
        <div class="badge bg-warning text-dark px-3 py-2 rounded-pill mb-2">AWAITING SHOPKEEPER APPROVAL</div>
        <h5 class="fw-bold mb-1">YOUR PRINT ORDER IS SUBMITTED</h5>
        <p class="small text-muted mb-3">Show this Print Code to the shopkeeper and pay at the counter.</p>
        <div class="p-3 rounded-4 bg-light border border-2 border-dark mb-3">
            <div class="small text-uppercase text-muted fw-bold">Your Print Code</div>
            <div class="display-5 fw-bold text-dark my-1 user-select-all" id="cashPrintCode">PK-000000</div>
            <button type="button" class="btn btn-outline-dark btn-sm rounded-pill mt-1" onclick="copyCashPrintCode()">
                <i class="bi bi-clipboard me-1"></i> Copy Print Code
            </button>
        </div>
        <div class="text-start small bg-light rounded-3 p-3 mb-3 d-grid gap-1">
            <div class="d-flex justify-content-between"><span class="text-muted">Order ID</span><strong id="cashOrderNumber"></strong></div>
            <div class="d-flex justify-content-between"><span class="text-muted">Shop</span><strong>{{ $shop->name }}</strong></div>
            <div class="d-flex justify-content-between"><span class="text-muted">Payment Method</span><strong>Cash (Counter)</strong></div>
            <div class="d-flex justify-content-between"><span class="text-muted">Total Amount</span><strong id="cashTotalAmount"></strong></div>
        </div>
        <p class="small text-muted mb-3">
            Your document has been submitted successfully. Please show your Print Code to the shopkeeper and pay at the counter. Printing will start only after the shopkeeper reviews your document, receives the cash payment, and approves the order.
        </p>
        <a href="#" id="cashTrackBtn" class="btn btn-primary w-100 fw-bold rounded-pill py-2">
            <i class="bi bi-geo-alt me-1"></i> Track Order Status
        </a>
    </div>
</div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
const shopSlug = @json($shop->slug);
const API_BASE = @json(url('/api/v1'));
let uploadedDocId = null;
let originalImage = null;
let rotationDeg = 0;
let autoCropped = false;
let manualCropNorm = null; // {x, y, w, h} normalized 0..1 on rotated image
let cropMode = false;
let dragStart = null;
let dragCurrent = null;

function selectMode(mode) {
    document.getElementById('printMode').value = mode;
    document.querySelectorAll('.mode-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.mode === mode);
    });
    calculatePrice();
}

function stepCopies(delta) {
    const el = document.getElementById('copies');
    const max = parseInt(el.max || '50', 10);
    const next = Math.max(1, Math.min(max, (parseInt(el.value || '1', 10) + delta)));
    el.value = next;
    calculatePrice();
}

function getWorkingImageCanvas() {
    const tmp = document.createElement('canvas');
    const ctx = tmp.getContext('2d');
    const w = originalImage.width;
    const h = originalImage.height;
    const rotated = (rotationDeg % 180 !== 0);
    tmp.width = rotated ? h : w;
    tmp.height = rotated ? w : h;

    ctx.save();
    ctx.translate(tmp.width / 2, tmp.height / 2);
    ctx.rotate((rotationDeg * Math.PI) / 180);
    ctx.drawImage(originalImage, -w / 2, -h / 2);
    ctx.restore();

    if (manualCropNorm) {
        const sx = Math.round(manualCropNorm.x * tmp.width);
        const sy = Math.round(manualCropNorm.y * tmp.height);
        const cw = Math.max(10, Math.round(manualCropNorm.w * tmp.width));
        const ch = Math.max(10, Math.round(manualCropNorm.h * tmp.height));
        const mc = document.createElement('canvas');
        mc.width = cw;
        mc.height = ch;
        mc.getContext('2d').drawImage(tmp, sx, sy, cw, ch, 0, 0, cw, ch);
        return mc;
    }

    if (!autoCropped) return tmp;

    // Auto-crop to 3.5 : 4.5 passport aspect ratio centered
    const targetRatio = 3.5 / 4.5;
    let cw = tmp.width, ch = tmp.height;
    if (cw / ch > targetRatio) {
        cw = Math.round(ch * targetRatio);
    } else {
        ch = Math.round(cw / targetRatio);
    }
    const sx = Math.round((tmp.width - cw) / 2);
    const sy = Math.round((tmp.height - ch) / 2);

    const cropped = document.createElement('canvas');
    cropped.width = cw;
    cropped.height = ch;
    cropped.getContext('2d').drawImage(tmp, sx, sy, cw, ch, 0, 0, cw, ch);
    return cropped;
}

function drawStudioPreview() {
    if (!originalImage) return;
    const canvas = document.getElementById('studioCanvas');
    const ctx = canvas.getContext('2d');
    const src = getWorkingImageCanvas();

    const count = parseInt(document.getElementById('passportCount').value || '0', 10);
    if (cropMode || count === 0) {
        canvas.width = src.width;
        canvas.height = src.height;
        ctx.drawImage(src, 0, 0);
        if (cropMode && dragStart && dragCurrent) {
            const x = Math.min(dragStart.x, dragCurrent.x);
            const y = Math.min(dragStart.y, dragCurrent.y);
            const w = Math.abs(dragCurrent.x - dragStart.x);
            const h = Math.abs(dragCurrent.y - dragStart.y);
            ctx.fillStyle = 'rgba(15, 23, 42, 0.45)';
            ctx.fillRect(0, 0, canvas.width, y);
            ctx.fillRect(0, y + h, canvas.width, canvas.height - (y + h));
            ctx.fillRect(0, y, x, h);
            ctx.fillRect(x + w, y, canvas.width - (x + w), h);
            ctx.strokeStyle = '#4f46e5';
            ctx.lineWidth = Math.max(3, canvas.width * 0.004);
            ctx.strokeRect(x, y, w, h);
        }
        return;
    }

    const orient = document.getElementById('orientation')?.value || 'portrait';
    const isLandscape = orient === 'landscape';
    const A4_W = isLandscape ? 1754 : 1240;
    const A4_H = isLandscape ? 1240 : 1754;
    canvas.width = A4_W;
    canvas.height = A4_H;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, A4_W, A4_H);

    const cols = isLandscape ? 7 : 5;
    const marginX = 45, marginY = 45, gap = 22;
    const cellW = Math.floor((A4_W - marginX * 2 - gap * (cols - 1)) / cols);
    const cellH = Math.round(cellW * (4.5 / 3.5));

    for (let i = 0; i < count; i++) {
        const r = Math.floor(i / cols);
        const c = i % cols;
        const x = marginX + c * (cellW + gap);
        const y = marginY + r * (cellH + gap);
        if (y + cellH > A4_H - 20) break;

        ctx.drawImage(src, x, y, cellW, cellH);
        ctx.strokeStyle = '#cbd5e1';
        ctx.lineWidth = 2;
        ctx.strokeRect(x, y, cellW, cellH);
    }
}

function startManualCrop() {
    cropMode = true;
    manualCropNorm = null;
    autoCropped = false;
    dragStart = null;
    dragCurrent = null;
    document.getElementById('cropHint').classList.remove('d-none');
    document.getElementById('applyCropWrap').classList.remove('d-none');
    document.getElementById('manualCropBtn').classList.add('d-none');
    drawStudioPreview();
}

function applyManualCrop() {
    const canvas = document.getElementById('studioCanvas');
    if (dragStart && dragCurrent) {
        const x = Math.min(dragStart.x, dragCurrent.x);
        const y = Math.min(dragStart.y, dragCurrent.y);
        const w = Math.abs(dragCurrent.x - dragStart.x);
        const h = Math.abs(dragCurrent.y - dragStart.y);
        if (w > 15 && h > 15) {
            manualCropNorm = {
                x: x / canvas.width,
                y: y / canvas.height,
                w: w / canvas.width,
                h: h / canvas.height,
            };
        }
    }
    cropMode = false;
    document.getElementById('cropHint').classList.add('d-none');
    document.getElementById('applyCropWrap').classList.add('d-none');
    document.getElementById('manualCropBtn').classList.remove('d-none');
    drawStudioPreview();
}

function onPassportCountChange() {
    cropMode = false;
    document.getElementById('cropHint').classList.add('d-none');
    document.getElementById('applyCropWrap').classList.add('d-none');
    document.getElementById('manualCropBtn').classList.remove('d-none');
    const count = parseInt(document.getElementById('passportCount').value || '0', 10);
    if (count > 0) {
        if (!manualCropNorm) autoCropped = true;
        selectMode('color');
    }
    drawStudioPreview();
}

function applyAutoCrop() {
    cropMode = false;
    manualCropNorm = null;
    autoCropped = true;
    drawStudioPreview();
}

function rotateImage() {
    rotationDeg = (rotationDeg + 90) % 360;
    manualCropNorm = null;
    drawStudioPreview();
}

function resetStudio() {
    rotationDeg = 0;
    autoCropped = false;
    manualCropNorm = null;
    cropMode = false;
    document.getElementById('cropHint').classList.add('d-none');
    document.getElementById('applyCropWrap').classList.add('d-none');
    document.getElementById('manualCropBtn').classList.remove('d-none');
    document.getElementById('passportCount').value = '0';
    drawStudioPreview();
}

(function bindCropEvents() {
    const canvas = document.getElementById('studioCanvas');
    const getPos = (e) => {
        const rect = canvas.getBoundingClientRect();
        const pt = e.touches ? e.touches[0] : e;
        return {
            x: Math.max(0, Math.min(canvas.width, (pt.clientX - rect.left) * (canvas.width / rect.width))),
            y: Math.max(0, Math.min(canvas.height, (pt.clientY - rect.top) * (canvas.height / rect.height))),
        };
    };
    const onDown = (e) => { if (!cropMode) return; dragStart = getPos(e); dragCurrent = dragStart; drawStudioPreview(); };
    const onMove = (e) => { if (!cropMode || !dragStart) return; dragCurrent = getPos(e); drawStudioPreview(); };
    const onUp = () => { if (!cropMode) return; };
    canvas.addEventListener('mousedown', onDown);
    canvas.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onUp);
    canvas.addEventListener('touchstart', onDown, { passive: true });
    canvas.addEventListener('touchmove', onMove, { passive: true });
    window.addEventListener('touchend', onUp);
})();

async function saveEditedImage() {
    const canvas = document.getElementById('studioCanvas');
    const btn = document.getElementById('applyEditBtn');
    const st = document.getElementById('studioStatus');
    btn.disabled = true;
    st.innerHTML = '<span class="text-primary">Saving edited print sheet...</span>';

    canvas.toBlob(async (blob) => {
        try {
            const formData = new FormData();
            formData.append('shop_slug', shopSlug);
            formData.append('file', blob, 'edited-print-sheet.png');

            const res = await fetch(`${API_BASE}/documents/upload`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData,
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                st.innerHTML = `<span class="text-danger">${data.message || 'Save failed'}</span>`;
                btn.disabled = false;
                return;
            }
            uploadedDocId = data.data.id;
            document.getElementById('docName').textContent = data.data.original_name;
            document.getElementById('docPreviewLink').href = data.data.preview_url;
            st.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Edited file ready for Pay &amp; Print!</span>';
            await calculatePrice();
        } catch (err) {
            st.innerHTML = `<span class="text-danger">Error: ${err.message}</span>`;
        } finally {
            btn.disabled = false;
        }
    }, 'image/png');
}

document.getElementById('docFile').addEventListener('change', async (e) => {
    const file = e.target.files[0];
    if (!file) return;

    const status = document.getElementById('uploadStatus');
    status.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Uploading &amp; inspecting document...</span>';

    // Load into Photo Studio if image
    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                originalImage = img;
                rotationDeg = 0;
                autoCropped = false;
                document.getElementById('passportCount').value = '0';
                document.getElementById('editStudioCard').classList.remove('d-none');
                drawStudioPreview();
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(file);
    } else {
        document.getElementById('editStudioCard').classList.add('d-none');
        originalImage = null;
    }

    const formData = new FormData();
    formData.append('shop_slug', shopSlug);
    formData.append('file', file);

    try {
        const res = await fetch(`${API_BASE}/documents/upload`, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: formData,
        });
        const data = await res.json();

        if (!res.ok || !data.success) {
            status.innerHTML = `<span class="text-danger">${data.message || 'Upload failed'}</span>`;
            return;
        }

        uploadedDocId = data.data.id;
        status.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Document ready!</span>';
        document.getElementById('docName').textContent = data.data.original_name;
        document.getElementById('docPages').textContent = data.data.page_count;
        document.getElementById('docPreviewLink').href = data.data.preview_url;
        document.getElementById('docPreviewBox').classList.remove('d-none');

        await calculatePrice();
    } catch (err) {
        status.innerHTML = `<span class="text-danger">Upload error: ${err.message}</span>`;
    }
});

document.querySelectorAll('.config-input').forEach(el => {
    el.addEventListener('change', calculatePrice);
});

async function calculatePrice() {
    if (!uploadedDocId) return;
    const errBox = document.getElementById('priceError');
    errBox.classList.add('d-none');

    const payload = {
        shop_slug: shopSlug,
        document_id: uploadedDocId,
        paper_size: document.getElementById('paperSize').value,
        print_mode: document.getElementById('printMode').value,
        print_side: document.getElementById('printSide').value,
        orientation: document.getElementById('orientation').value,
        copies: parseInt(document.getElementById('copies').value || '1', 10),
        page_range: document.getElementById('pageRange').value || 'all',
        coupon_code: document.getElementById('couponCode').value || null,
    };

    try {
        const res = await fetch(`${API_BASE}/orders/calculate`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (!res.ok || !data.success) {
            errBox.textContent = data.message || 'Unable to calculate price.';
            errBox.classList.remove('d-none');
            return;
        }

        const d = data.data;
        document.getElementById('summarySides').textContent = `${d.selected_pages}p × ${d.copies} (${d.printed_sides_count} sides)`;
        document.getElementById('summarySheets').textContent = `${d.sheets_count} sheet(s)`;
        document.getElementById('summaryExtras').textContent = `-₹${d.discount_amount.toFixed(2)} / +₹${d.tax_amount.toFixed(2)} tax`;
        document.getElementById('summaryTotal').textContent = `₹${d.total_amount.toFixed(2)}`;
        const payBtn = document.getElementById('payNowBtn');
        if (payBtn) {
            payBtn.disabled = false;
            updatePayButtonLabel();
        }
    } catch (err) {
        errBox.textContent = 'Price calculation error.';
        errBox.classList.remove('d-none');
    }
}

function selectPaymentMode(mode) {
    const input = document.getElementById('selectedPaymentMode');
    if (input) input.value = mode;
    document.querySelectorAll('[data-paymode]').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.paymode === mode);
    });
    updatePayButtonLabel();
}

function updatePayButtonLabel() {
    const payBtn = document.getElementById('payNowBtn');
    const modeInput = document.getElementById('selectedPaymentMode');
    if (!payBtn || !modeInput) return;
    const mode = modeInput.value;

    if (mode === 'cash') {
        payBtn.innerHTML = '<i class="bi bi-upc-scan me-1"></i> Get Print Code &amp; Pay Cash at Counter';
    } else {
        payBtn.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Pay Online &amp; Print Now';
    }
}

function copyCashPrintCode() {
    const code = document.getElementById('cashPrintCode')?.textContent || '';
    if (code) navigator.clipboard?.writeText(code);
}

const payNowBtnEl = document.getElementById('payNowBtn');
if (payNowBtnEl) payNowBtnEl.addEventListener('click', async () => {
    if (!uploadedDocId) return;
    const btn = document.getElementById('payNowBtn');
    const errBox = document.getElementById('priceError');
    const paymentMode = document.getElementById('selectedPaymentMode')?.value || 'online';
    btn.disabled = true;
    errBox.classList.add('d-none');

    const payload = {
        shop_slug: shopSlug,
        document_id: uploadedDocId,
        paper_size: document.getElementById('paperSize').value,
        print_mode: document.getElementById('printMode').value,
        print_side: document.getElementById('printSide').value,
        orientation: document.getElementById('orientation').value,
        copies: parseInt(document.getElementById('copies').value || '1', 10),
        page_range: document.getElementById('pageRange').value || 'all',
        coupon_code: document.getElementById('couponCode').value || null,
        payment_mode: paymentMode,
    };

    const res = await fetch(`${API_BASE}/orders`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
    });
    const json = await res.json();

    if (!res.ok || !json.success) {
        errBox.textContent = json.message || 'Could not initiate order.';
        errBox.classList.remove('d-none');
        btn.disabled = false;
        return;
    }

    const d = json.data;
    if (d.payment_mode === 'cash') {
        document.getElementById('checkoutCard').classList.add('d-none');
        document.getElementById('cashPrintCode').textContent = d.print_code;
        document.getElementById('cashOrderNumber').textContent = d.order_number;
        document.getElementById('cashTotalAmount').textContent = `₹${Number(d.total_amount).toFixed(2)}`;
        document.getElementById('cashTrackBtn').href = d.tracking_url;
        document.getElementById('cashConfirmationCard').classList.remove('d-none');
        return;
    }

    const rzp = new Razorpay({
        key: d.razorpay_key_id,
        amount: d.amount_paise,
        currency: d.currency,
        name: 'PrintKaro',
        description: `Order ${d.order_number}`,
        order_id: d.razorpay_order_id,
        handler: async function (response) {
            const verifyRes = await fetch(`${API_BASE}/payments/verify`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(response),
            });
            const verifyJson = await verifyRes.json();
            if (verifyRes.ok && verifyJson.success) {
                window.location.href = verifyJson.data.tracking_url;
            } else {
                errBox.textContent = verifyJson.message || 'Payment verification failed.';
                errBox.classList.remove('d-none');
            }
        }
    });
    rzp.open();
    btn.disabled = false;
});
</script>
</body>
</html>
