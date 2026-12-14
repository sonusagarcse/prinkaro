<!DOCTYPE html>
<html lang="en">
@php
    $shopLocation = collect([$shop->city, $shop->state])->filter()->implode(', ');
    $shopTitle = $shop->name . ($shopLocation ? " ({$shopLocation})" : '') . ' – Online QR Print, Passport Photo & ID Sheet';
    $shopDesc = "Upload PDFs, Passport Photos, or Aadhaar/PAN sheets at {$shop->name}" . ($shopLocation ? " in {$shopLocation}" : '') . ". Instant price calculator, UPI/Cash payment & quick pickup.";
@endphp
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $shopTitle }}</title>
    @include('partials.seo-head', [
        'seoTitle' => $shopTitle,
        'seoDescription' => $shopDesc,
        'seoKeywords' => "{$shop->name}, online print {$shop->city}, xerox {$shop->city}, passport photo print, QR printout",
        'seoCanonical' => route('customer.portal', $shop->slug),
    ])
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'LocalBusiness',
        'name' => $shop->name,
        'description' => $shopDesc,
        'url' => route('customer.portal', $shop->slug),
        'telephone' => $shop->mobile ?: null,
        'priceRange' => '₹',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $shop->address,
            'addressLocality' => $shop->city,
            'addressRegion' => $shop->state,
            'postalCode' => $shop->pin_code,
            'addressCountry' => 'IN',
        ],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    @if(!empty($brandFaviconUrl))
        <link rel="icon" href="{{ $brandFaviconUrl }}">
    @endif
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
            background: radial-gradient(circle at 50% 35%, #1e293b, #0f172a);
            border-radius: 14px;
            padding: 14px;
            text-align: center;
            overflow: hidden;
            position: relative;
        }
        #studioCanvas {
            max-width: 100%;
            max-height: 360px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.35);
            user-select: none;
            -webkit-user-select: none;
        }
        .studio-toolbar-btn {
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.74rem;
            white-space: nowrap;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            padding: 0 8px;
        }
        .btn-pay {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, rgba(5, 150, 105, 0.92), rgba(16, 185, 129, 0.9));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.38);
            color: #fff;
            font-weight: 700;
            border-radius: 14px;
            padding: 14px;
            font-size: 1rem;
            box-shadow: 0 12px 28px -6px rgba(16, 185, 129, 0.48), inset 0 1px 1px rgba(255, 255, 255, 0.55);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-pay:not(:disabled):hover {
            transform: translateY(-1px);
            color: #fff;
            box-shadow: 0 16px 34px -6px rgba(16, 185, 129, 0.6), inset 0 1px 2px rgba(255, 255, 255, 0.65);
        }
        .btn-pay:not(:disabled)::after {
            content: '';
            position: absolute;
            top: -20%;
            bottom: -20%;
            left: -60%;
            width: 45%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.42), transparent);
            transform: skewX(-22deg);
            animation: payGlassSweep 2.8s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes payGlassSweep {
            0% { left: -60%; }
            55%, 100% { left: 130%; }
        }
        .btn-pay:disabled { background: #94a3b8; border-color: transparent; box-shadow: none; }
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
                        <span class="small fw-semibold text-info">{{ $brandName ?? "EazyPrynt" }} Express</span>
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
    @php
        $passportEnabled = (bool) ($shop->settings?->passport_photo_enabled ?? true);
        $passportCfg = $shop->settings ? $shop->settings->effectivePassportConfig() : \App\Models\ShopSetting::defaultPassportConfig();
    @endphp

    <!-- Top-Level Mode Selector (horizontally scrollable) -->
    <div class="md-card mb-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small fw-bold text-muted text-uppercase" style="letter-spacing: 0.04em;">Select Print Mode</span>
            <span class="small text-muted"><i class="bi bi-arrows-expand-horizontal me-1"></i>Scroll for more</span>
        </div>
        <div class="d-flex flex-nowrap overflow-auto gap-2 pb-1" id="topPrintModeTabs" style="scrollbar-width: thin;">
            <button type="button" class="btn btn-primary py-2 px-3 small fw-semibold mode-tab-btn active flex-shrink-0" style="min-width: 118px;" data-mode="standard">
                <i class="bi bi-file-earmark-pdf d-block fs-5 mb-1"></i>
                PDF / Image
            </button>
            @if($passportEnabled)
            <button type="button" class="btn btn-outline-primary py-2 px-3 small fw-semibold mode-tab-btn flex-shrink-0" style="min-width: 124px;" data-mode="passport_photo">
                <i class="bi bi-person-bounding-box d-block fs-5 mb-1"></i>
                Passport Photo
            </button>
            @endif
            <button type="button" class="btn btn-outline-primary py-2 px-3 small fw-semibold mode-tab-btn flex-shrink-0" style="min-width: 118px;" data-mode="id_card">
                <i class="bi bi-credit-card-2-front d-block fs-5 mb-1"></i>
                Aadhar / PAN
            </button>
            <button type="button" class="btn btn-outline-primary py-2 px-3 small fw-semibold mode-tab-btn flex-shrink-0" style="min-width: 124px;" data-mode="macro_print">
                <i class="bi bi-grid-3x3-gap d-block fs-5 mb-1"></i>
                Macro Print
            </button>
        </div>
    </div>

    <!-- Macro Print Studio (Separate Module: Multi-Photo / PDF Pages Auto A4 Page Packing) -->
    <div class="md-card mb-3 d-none" id="macroPrintStudioCard">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary rounded-circle" style="width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;">1</span>
                <span class="fw-bold">Macro Print (Photos / PDF Pages Auto-Fit on A4)</span>
            </div>
            <span class="badge bg-primary-subtle text-primary" id="macroPageEstimateBadge">0 items</span>
        </div>
        <p class="small text-muted mb-3">Multiple photos ya multi-page PDF (e.g. 5 pages) select karein — sabhi selected items dropdown count ke hisaab se A4 pages par compactly fit ho jayenge.</p>
        <div class="row g-2 mb-3 align-items-end">
            <div class="col-md-7">
                <label class="form-label small fw-semibold">Select Photos or PDF (PDF, JPG, PNG, WEBP, HEIC)</label>
                <input type="file" id="macroPrintImagesInput" class="form-control form-control-sm" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif">
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Items per A4 Page</label>
                <select id="macroPerPageSelect" class="form-select form-select-sm">
                    <option value="2">Large Layout (2 / A4 Page)</option>
                    <option value="4" selected>Auto Grid (4 / A4 Page)</option>
                    <option value="6">Compact Grid (6 / A4 Page)</option>
                    <option value="8">Dense Grid (8 / A4 Page)</option>
                    <option value="10">Mini Grid (10 / A4 Page)</option>
                    <option value="12">Micro Grid (12 / A4 Page)</option>
                </select>
            </div>
        </div>
        <div id="macroThumbsRow" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
            <div class="d-flex gap-2">
                <button type="button" id="macroClearBtn" class="btn btn-outline-secondary btn-sm d-none">Clear Photos</button>
                <button type="button" id="macroGenerateBtn" class="btn btn-primary btn-sm d-none">
                    <i class="bi bi-magic me-1"></i>Prepare A4 PDF
                </button>
            </div>
            <a id="macroPdfPreviewLink" href="#" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill d-none">
                <i class="bi bi-eye me-1"></i>Preview A4 PDF
            </a>
        </div>
        <div id="macroPrintStatus" class="small text-muted"></div>
    </div>

    <!-- Aadhar / PAN Card (Front + Back Horizontal A4) -->
    <div class="md-card mb-3 d-none" id="idCardStudioCard">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary rounded-circle" style="width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;">1</span>
                <span class="fw-bold">Aadhar / PAN Card (Front &amp; Back on 1 A4 Sheet)</span>
            </div>
        </div>
        <p class="small text-muted mb-3">1. Upload Front image &amp; crop it, then 2. Upload Back image &amp; crop it. Both will be placed horizontally on a single A4 sheet.</p>
        <div class="row g-2 mb-3">
            <div class="col-12 col-sm-6">
                <label class="form-label small fw-semibold d-flex justify-content-between align-items-center">
                    <span>1. Front Side</span>
                    <button type="button" id="idCardRecropFrontBtn" class="btn btn-outline-primary btn-sm py-0 px-2 d-none" style="font-size: 0.7rem;">
                        <i class="bi bi-crop me-1"></i>Crop Front
                    </button>
                </label>
                <input type="file" id="idCardFrontInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.heic,.heif">
                <div id="idCardFrontStatus" class="small text-muted mt-1"></div>
            </div>
            <div class="col-12 col-sm-6">
                <label class="form-label small fw-semibold d-flex justify-content-between align-items-center">
                    <span>2. Back Side</span>
                    <button type="button" id="idCardRecropBackBtn" class="btn btn-outline-primary btn-sm py-0 px-2 d-none" style="font-size: 0.7rem;">
                        <i class="bi bi-crop me-1"></i>Crop Back
                    </button>
                </label>
                <input type="file" id="idCardBackInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.heic,.heif">
                <div id="idCardBackStatus" class="small text-muted mt-1"></div>
            </div>
        </div>

        <!-- Inline Front / Back Cropper -->
        <div id="idCardCropBox" class="d-none border rounded-3 p-3 bg-light mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="small fw-bold text-primary" id="idCardCropTitle">
                    <i class="bi bi-crop me-1"></i>Crop Front Side
                </span>
                <div class="d-flex flex-wrap gap-1 align-items-center">
                    <select id="idCardCropRatio" class="form-select form-select-sm" style="width: auto; font-size: 0.74rem;">
                        <option value="card" selected>ID Card (85.6:54)</option>
                        <option value="free">Free Crop</option>
                    </select>
                    <button type="button" id="idCardRotateBtn" class="btn btn-outline-secondary btn-sm py-1 px-2" style="font-size: 0.74rem;">
                        <i class="bi bi-arrow-clockwise me-1"></i>Rotate
                    </button>
                </div>
            </div>
            <div class="text-center bg-white border rounded p-2 mb-2">
                <canvas id="idCardCropCanvas" class="img-fluid rounded" style="max-height: 300px; touch-action: none; cursor: crosshair;"></canvas>
                <div class="text-muted mt-1" style="font-size: 0.72rem;">Drag inside box to move, drag corners to resize, or drag outside to draw new crop.</div>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="idCardCropApplyBtn" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i>Apply Crop
                </button>
                <button type="button" id="idCardCropSkipBtn" class="btn btn-outline-secondary btn-sm">
                    Use Full Image
                </button>
            </div>
        </div>

        <div id="idCardPreviewWrap" class="d-none text-center border rounded p-2 bg-light mb-2">
            <div class="small fw-semibold text-success mb-1"><i class="bi bi-check-circle me-1"></i>A4 Horizontal Sheet Preview (Front + Back)</div>
            <img id="idCardPreviewImg" src="" alt="A4 ID Card Preview" class="img-fluid rounded shadow-sm" style="max-height: 260px;">
        </div>
        <div id="idCardPreviewStatus" class="small text-muted"></div>
    </div>

    <!-- Step 1: Upload -->
    <div class="md-card" id="standardUploadCard">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill bg-primary">1</span>
                <h6 class="fw-bold mb-0">Upload Document or Photo</h6>
            </div>
            <span class="small text-muted">PDF, JPG, PNG, WEBP, HEIC</span>
        </div>

        <label for="docFile" class="upload-zone d-block mb-0">
            <i class="bi bi-cloud-arrow-up fs-1 text-primary d-block mb-1"></i>
            <div class="fw-semibold">Tap to choose PDF(s) or Photo(s)</div>
            <div class="small text-muted">Select 1 or multiple files &bull; Private storage &bull; Auto-deleted after printing</div>
            <input type="file" id="docFile" class="d-none" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif">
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
        <div id="multiDocList" class="mt-2 d-none d-grid gap-2"></div>
    </div>

    <!-- Step 1.5: Photo & Passport Auto-Fill Studio (for JPG/PNG) -->
    <div class="md-card d-none" id="editStudioCard">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill" style="background:#4338ca;">Studio</span>
                <h6 class="fw-bold mb-0">Photo &amp; Passport Sheet Studio</h6>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="resetStudio()">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
            </button>
        </div>
        <p class="small text-muted mb-2">Precision crop, adjust lighting, or auto-fill an A4 Passport Sheet without distortion.</p>

        <div class="studio-canvas-wrap mb-2">
            <canvas id="studioCanvas" style="touch-action: none;"></canvas>
            <div id="cropDimBadge" class="badge bg-dark bg-opacity-75 position-absolute bottom-0 end-0 m-3 d-none" style="font-size: 0.72rem;"></div>
        </div>

        <div id="cropControlsBar" class="border rounded-3 p-2 mb-2 bg-light d-none">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="small fw-semibold text-muted">Ratio:</span>
                    <select id="cropAspectSelect" class="form-select form-select-sm" style="width: auto;" onchange="onCropAspectChange()">
                        <option value="free" selected>Free Crop</option>
                        <option value="passport">Passport ({{ (float) ($passportCfg['photo_width_mm'] ?? 35) }}×{{ (float) ($passportCfg['photo_height_mm'] ?? 45) }}mm)</option>
                        <option value="square">Square (1:1)</option>
                        <option value="photo46">Photo (4×6)</option>
                    </select>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cancelManualCrop()">Cancel</button>
                    <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="applyManualCrop()">
                        <i class="bi bi-check-lg me-1"></i> Apply Crop
                    </button>
                </div>
            </div>
            <div class="text-muted mt-1" style="font-size: 0.72rem;">Drag corners/edges to resize or drag inside to reposition.</div>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-6 col-sm-3">
                <button type="button" id="manualCropBtn" class="btn btn-outline-dark btn-sm w-100 studio-toolbar-btn" onclick="startManualCrop()">
                    <i class="bi bi-crop"></i><span>Crop</span>
                </button>
            </div>
            <div class="col-6 col-sm-3">
                <button type="button" class="btn btn-outline-dark btn-sm w-100 studio-toolbar-btn" onclick="applyAutoCrop()">
                    <i class="bi bi-magic"></i><span>Passport Crop</span>
                </button>
            </div>
            <div class="col-6 col-sm-3">
                <button type="button" class="btn btn-outline-dark btn-sm w-100 studio-toolbar-btn" onclick="rotateImage()">
                    <i class="bi bi-arrow-clockwise"></i><span>Rotate 90°</span>
                </button>
            </div>
            <div class="col-6 col-sm-3">
                <button type="button" class="btn btn-outline-dark btn-sm w-100 studio-toolbar-btn" onclick="flipImage()">
                    <i class="bi bi-symmetry-vertical"></i><span>Flip</span>
                </button>
            </div>
        </div>

        <div id="passportBgToolRow" class="mb-3 p-2 px-3 rounded-3 bg-light border">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="small fw-semibold text-muted"><i class="bi bi-person-bounding-box me-1 text-primary"></i>Photo Background</span>
                <span id="passportBgStatus" class="small text-muted">Original</span>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button type="button" class="btn btn-dark btn-sm rounded-pill px-3 passport-bg-btn active" data-bg="" onclick="applyPassportBg('')">
                    Original
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-1 passport-bg-btn" data-bg="#ffffff" onclick="applyPassportBg('#ffffff')">
                    <span class="rounded-circle border d-inline-block" style="width:12px;height:12px;background:#ffffff;"></span>
                    White
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-1 passport-bg-btn" data-bg="#1d6fd6" onclick="applyPassportBg('#1d6fd6')">
                    <span class="rounded-circle border d-inline-block" style="width:12px;height:12px;background:#1d6fd6;"></span>
                    Passport Blue
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-1 passport-bg-btn" data-bg="#60a5fa" onclick="applyPassportBg('#60a5fa')">
                    <span class="rounded-circle border d-inline-block" style="width:12px;height:12px;background:#60a5fa;"></span>
                    Light Blue
                </button>
                <label class="btn btn-outline-secondary btn-sm rounded-pill px-2 mb-0 d-inline-flex align-items-center gap-1" title="Custom Background Color" style="cursor:pointer;">
                    <input type="color" id="passportBgCustomColor" value="#1d6fd6" class="border-0 p-0 bg-transparent" style="width:18px;height:18px;cursor:pointer;" onchange="applyPassportBg(this.value)">
                    <span class="small">Custom</span>
                </label>
            </div>
        </div>

        <div class="row g-3 mb-3 p-3 rounded-3 bg-light border mx-0">
            <div class="col-6">
                <label class="form-label mb-1 d-flex justify-content-between" style="font-size: 0.75rem;">
                    <span class="fw-semibold text-muted">Brightness</span>
                    <span id="brightnessVal" class="fw-bold text-primary">100%</span>
                </label>
                <input type="range" id="studioBrightness" class="form-range mb-0" min="70" max="140" value="100" oninput="onAdjustmentChange()">
            </div>
            <div class="col-6">
                <label class="form-label mb-1 d-flex justify-content-between" style="font-size: 0.75rem;">
                    <span class="fw-semibold text-muted">Contrast</span>
                    <span id="contrastVal" class="fw-bold text-primary">100%</span>
                </label>
                <input type="range" id="studioContrast" class="form-range mb-0" min="75" max="140" value="100" oninput="onAdjustmentChange()">
            </div>
        </div>

        <div class="row g-2 mb-3 align-items-end p-3 rounded-3 bg-light border mx-0 d-none" id="passportGridControlsRow">
            <div class="col-8">
                <label for="passportCount" class="form-label mb-1 fw-semibold text-muted" style="font-size: 0.74rem;">Photos Per Sheet</label>
                <select id="passportCount" class="form-select form-select-sm" onchange="onPassportCountChange()">
                    <option value="0" selected>Single Photo (No Grid)</option>
                    @foreach(($passportCfg['counts_by_size'] ?? ['A4' => [2,4,6,9]]) as $pSize => $pCounts)
                        @if(in_array($pSize, $passportCfg['enabled_sizes'] ?? ['A4', 'A3'], true))
                            @foreach((array) $pCounts as $pCount)
                                <option value="{{ (int) $pCount }}" data-paper="{{ $pSize }}">
                                    Passport Sheet: {{ (int) $pCount }} Photos ({{ $pSize }})
                                </option>
                            @endforeach
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="col-4">
                <div class="form-check form-switch d-flex align-items-center justify-content-end gap-2 bg-white border rounded-2 px-2" style="height: 31px;">
                    <input class="form-check-input m-0" type="checkbox" id="passportCutBorder" checked onchange="drawStudioPreview()">
                    <label class="form-check-label fw-semibold" for="passportCutBorder" style="font-size: 0.73rem;">Cut Border</label>
                </div>
            </div>
            <div class="col-12 mt-2 pt-2 border-top">
                <div class="row g-2">
                    <div class="col-sm-6">
                        <input type="text" id="passportNameInput" maxlength="40" class="form-control form-control-sm" placeholder="Name on Photo (Optional)" oninput="drawStudioPreview()">
                    </div>
                    <div class="col-sm-6">
                        <input type="text" id="passportDobInput" maxlength="25" class="form-control form-control-sm" placeholder="DOB e.g. 15-08-2002 (Optional)" oninput="drawStudioPreview()">
                    </div>
                </div>
                <div class="text-muted mt-1" style="font-size: 0.7rem;">Add Name, DOB, or both to print in a clean white strip at the bottom of each photo.</div>
            </div>
        </div>

        <button type="button" id="applyEditBtn" class="btn btn-primary btn-sm w-100 fw-semibold py-2" onclick="saveEditedImage()">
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
                <label class="form-label small fw-semibold text-muted">Print Sides</label>
                @php
                    $allowSingle = (bool) ($shop->settings?->allow_single_side ?? true);
                    $allowDouble = (bool) ($shop->settings?->allow_double_side ?? true);
                    $allowOverride = (bool) ($shop->settings?->allow_customer_duplex_override ?? true);
                    $duplexOk = $allowDouble && (($duplexAvailability ?? 'unavailable') !== 'unavailable');
                @endphp
                <select id="printSide" class="form-select config-input" onchange="onPrintSideChange()">
                    @if($allowSingle)
                        <option value="single">Single Side – Print on one side</option>
                    @endif
                    <option value="double" @disabled(!$duplexOk)>
                        Double Side – Print on both sides {{ !$duplexOk ? '(Unavailable)' : '' }}
                    </option>
                </select>
                @if($allowOverride)
                    <div id="advancedDuplexWrap" class="mt-2 d-none">
                        <button type="button" id="advancedDuplexToggleBtn" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" onclick="toggleAdvancedDuplex()" aria-expanded="false" aria-controls="advancedDuplexBox">
                            <i class="bi bi-sliders me-1"></i>Advanced Flip Settings
                            <i id="advancedDuplexChevron" class="bi bi-chevron-down ms-1" style="font-size: 0.72rem;"></i>
                        </button>
                        <div class="d-none mt-1" id="advancedDuplexBox">
                            <select id="duplexEdgeSelect" class="form-select form-select-sm config-input">
                                <option value="">Automatic (Recommended)</option>
                                <option value="long_edge">Flip on Long Edge – Book Style</option>
                                <option value="short_edge">Flip on Short Edge – Calendar Style</option>
                            </select>
                        </div>
                    </div>
                @endif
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
                    @foreach(\App\Models\PricingRule::PAPER_SIZES as $sizeKey => $sizeLabel)
                        <option value="{{ $sizeKey }}">{{ $sizeLabel }}</option>
                    @endforeach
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
            <div class="col-6" id="pdfOnlyPageRange">
                <label class="form-label small fw-semibold text-muted">Pages</label>
                <input type="text" id="pageRange" class="form-control config-input" value="all" placeholder="all or 1-3">
            </div>
            <div class="col-12 mt-2" id="mixedColorSplitWrap">
                <div class="p-2 rounded-3 bg-light border">
                    <div class="form-check form-switch mb-0 d-flex align-items-center justify-content-between">
                        <div>
                            <input class="form-check-input" type="checkbox" id="mixedColorToggle" onchange="onMixedColorToggle()">
                            <label class="form-check-label small fw-semibold ms-1" for="mixedColorToggle">
                                Mix Color &amp; B&amp;W Pages <span class="text-muted fw-normal">(e.g. Page 1 Color, rest B&amp;W)</span>
                            </label>
                        </div>
                    </div>
                    <div id="mixedColorBox" class="d-none mt-2 pt-2 border-top">
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="setMixedColorPreset('1')">
                                1st Page Color
                            </button>
                            <input type="text" id="colorPagesInput" class="form-control form-control-sm config-input flex-grow-1" style="min-width: 140px;" placeholder="Color pages e.g. 1 or 1,3-4">
                        </div>
                        <div class="form-text mt-1 mb-0" style="font-size: 0.72rem;">Selected pages will print in <strong>Color</strong> and remaining pages in <strong>B&amp;W</strong>.</div>
                        <div id="mixedColorSummary" class="small text-primary fw-semibold mt-1 d-none"></div>
                    </div>
                </div>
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
        $isAgentOffline = (bool) ($agentOffline ?? false);
        $onlineAvailable = $onlineEnabled && ($gatewayEnabled ?? true) && !$isAgentOffline;
        $defaultPayMode = $onlineAvailable ? 'online' : ($cashEnabled ? 'cash' : ($onlineEnabled ? 'online' : ''));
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
                        <button type="button"
                                id="onlinePayModeBtn"
                                class="mode-btn position-relative h-100 {{ $defaultPayMode === 'online' ? 'active' : '' }}"
                                data-paymode="online"
                                @disabled($isAgentOffline)
                                onclick="selectPaymentMode('online')">
                            <span class="position-absolute top-0 end-0 m-2 badge rounded-pill shadow-sm" style="background: {{ $isAgentOffline ? '#64748b' : '#FF6A00' }}; color: #fff; font-size: 0.6rem; letter-spacing: 0.04em;">
                                <i class="bi {{ $isAgentOffline ? 'bi-wifi-off' : 'bi-lightning-charge-fill' }} me-1"></i>{{ $isAgentOffline ? 'OFFLINE' : 'FAST' }}
                            </span>
                            <i class="bi bi-credit-card-2-front fs-4 d-block mb-1 {{ $isAgentOffline ? 'text-muted' : 'text-primary' }}"></i>
                            <div class="fw-bold small">Online Payment</div>
                            <div class="text-muted" style="font-size: 0.72rem;">{{ $isAgentOffline ? 'Paused while counter PC is offline' : 'Pay securely online • Auto-print after payment' }}</div>
                        </button>
                    </div>
                @endif
                @if($cashEnabled)
                    <div class="{{ $onlineEnabled ? 'col-6' : 'col-12' }}">
                        <button type="button" class="mode-btn h-100 {{ $defaultPayMode === 'cash' ? 'active' : '' }}" data-paymode="cash" onclick="selectPaymentMode('cash')">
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
            @elseif($isAgentOffline && $onlineEnabled)
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-pc-display-horizontal me-1"></i>
                    <strong>Counter Print Agent Offline:</strong> Online payment is temporarily paused so your payment is not held up while the shop PC is off.{{ $cashEnabled ? ' Please select Cash Payment at counter.' : ' Please ask the shopkeeper to start EazyPrynt Agent.' }}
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
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
const shopSlug = @json($shop->slug);
const API_BASE = @json(url('/api/v1'));
window.activeTopPrintMode = window.activeTopPrintMode || 'pdf';
let uploadedDocId = null;
let uploadedDocToken = null;
let originalImage = null;
let rotationDeg = 0;
let flipH = false;
let brightnessPct = 100;
let contrastPct = 100;
let autoCropped = false;
let manualCropNorm = null; // {x, y, w, h} normalized 0..1 on transformed image
let cropMode = false;
let draftCrop = null; // {x, y, w, h} normalized 0..1 while editing crop
let cropInteraction = null; // { type: 'move'|'new'|'nw'|'n'|'ne'|'e'|'se'|'s'|'sw'|'w', startX, startY, orig }
let passportBgColor = '';
let bgForegroundCanvas = null;
let bgMaskKey = '';
let bgSegInstance = null;
let bgSegQueue = Promise.resolve();
let bgSegPendingResolve = null;
let studioEditsDirty = false;
let rmbgModuleCache = null;
let rmbgModelCache = null;
let rmbgProcessorCache = null;

function onPrintSideChange() {
    const side = document.getElementById('printSide')?.value || 'single';
    const adv = document.getElementById('advancedDuplexWrap');
    if (adv) adv.classList.toggle('d-none', side !== 'double');
}

function toggleAdvancedDuplex() {
    const box = document.getElementById('advancedDuplexBox');
    const btn = document.getElementById('advancedDuplexToggleBtn');
    const chev = document.getElementById('advancedDuplexChevron');
    if (!box) return;
    const willOpen = box.classList.contains('d-none');
    box.classList.toggle('d-none', !willOpen);
    if (btn) btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    if (chev) {
        chev.classList.toggle('bi-chevron-down', !willOpen);
        chev.classList.toggle('bi-chevron-up', willOpen);
    }
}

document.addEventListener('DOMContentLoaded', onPrintSideChange);

function selectMode(mode) {
    document.getElementById('printMode').value = mode;
    document.querySelectorAll('.mode-btn[data-mode]').forEach(btn => {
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

function getRawOrientedCanvas() {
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
    if (flipH) ctx.scale(-1, 1);
    ctx.drawImage(originalImage, -w / 2, -h / 2);
    ctx.restore();
    return tmp;
}

function getTransformedBaseCanvas() {
    const tmp = document.createElement('canvas');
    const ctx = tmp.getContext('2d');
    const w = originalImage.width;
    const h = originalImage.height;
    const rotated = (rotationDeg % 180 !== 0);
    tmp.width = rotated ? h : w;
    tmp.height = rotated ? w : h;

    if (passportBgColor && bgForegroundCanvas) {
        // Fill crisp solid passport background and draw clean cutout foreground on top
        ctx.fillStyle = passportBgColor;
        ctx.fillRect(0, 0, tmp.width, tmp.height);
        ctx.save();
        ctx.filter = `brightness(${brightnessPct}%) contrast(${contrastPct}%)`;
        ctx.drawImage(bgForegroundCanvas, 0, 0, tmp.width, tmp.height);
        ctx.restore();
        return tmp;
    }

    ctx.save();
    ctx.filter = `brightness(${brightnessPct}%) contrast(${contrastPct}%)`;
    ctx.translate(tmp.width / 2, tmp.height / 2);
    ctx.rotate((rotationDeg * Math.PI) / 180);
    if (flipH) ctx.scale(-1, 1);
    ctx.drawImage(originalImage, -w / 2, -h / 2);
    ctx.restore();
    return tmp;
}

async function ensureSelfieSegmentationLoaded() {
    if (bgSegInstance) return bgSegInstance;
    if (!window.SelfieSegmentation) {
        await new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation/selfie_segmentation.js';
            s.crossOrigin = 'anonymous';
            s.onload = resolve;
            s.onerror = () => reject(new Error('Could not load background AI model.'));
            document.head.appendChild(s);
        });
    }
    const seg = new window.SelfieSegmentation({
        locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation/${file}`,
    });
    seg.setOptions({ modelSelection: 1 });
    seg.onResults((results) => {
        if (bgSegPendingResolve) {
            const r = bgSegPendingResolve;
            bgSegPendingResolve = null;
            r(results);
        }
    });
    bgSegInstance = seg;
    return bgSegInstance;
}

function updatePassportBgButtonsUI(colorHex) {
    document.querySelectorAll('.passport-bg-btn').forEach((btn) => {
        const isMatch = (btn.dataset.bg || '').toLowerCase() === String(colorHex || '').toLowerCase();
        btn.classList.toggle('btn-dark', isMatch);
        btn.classList.toggle('active', isMatch);
        btn.classList.toggle('btn-outline-secondary', !isMatch);
    });
}

async function computeForegroundViaRmbg14(rawCanvas, statusEl) {
    if (!rmbgModuleCache) {
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Loading RMBG-1.4 engine...</span>';
        }
        rmbgModuleCache = await import('https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.4.0/+esm');
        rmbgModuleCache.env.allowLocalModels = false;
    }

    const { AutoModel, AutoProcessor, RawImage } = rmbgModuleCache;

    if (!rmbgModelCache || !rmbgProcessorCache) {
        const progressMap = new Map();
        const [model, processor] = await Promise.all([
            AutoModel.from_pretrained('briaai/RMBG-1.4', {
                config: { model_type: 'custom' },
                dtype: 'q8',
                progress_callback: (info) => {
                    if (!statusEl || !info) return;
                    if (info.status === 'progress' && typeof info.progress === 'number') {
                        progressMap.set(info.file || 'model', info.progress);
                        const vals = Array.from(progressMap.values());
                        const avgPct = Math.min(99, Math.round(vals.reduce((a, b) => a + b, 0) / Math.max(1, vals.length)));
                        statusEl.innerHTML = `<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Downloading RMBG-1.4 AI (${avgPct}%)...</span>`;
                    }
                },
            }),
            AutoProcessor.from_pretrained('briaai/RMBG-1.4', {
                config: {
                    do_normalize: true,
                    do_pad: false,
                    do_rescale: true,
                    do_resize: true,
                    image_mean: [0.5, 0.5, 0.5],
                    feature_extractor_type: 'ImageFeatureExtractor',
                    image_std: [1, 1, 1],
                    resample: 2,
                    rescale_factor: 0.00392156862745098,
                    size: { width: 1024, height: 1024 },
                },
            }),
        ]);
        rmbgModelCache = model;
        rmbgProcessorCache = processor;
    }

    if (statusEl) {
        statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Cutting out portrait (RMBG-1.4)...</span>';
    }

    // Feed capped 1024px canvas to processor for fast inference, then apply alpha onto full-resolution original canvas
    const maxDim = 1024;
    const scale = Math.min(1, maxDim / Math.max(rawCanvas.width, rawCanvas.height));
    const inCanvas = document.createElement('canvas');
    inCanvas.width = Math.max(1, Math.round(rawCanvas.width * scale));
    inCanvas.height = Math.max(1, Math.round(rawCanvas.height * scale));
    inCanvas.getContext('2d').drawImage(rawCanvas, 0, 0, inCanvas.width, inCanvas.height);

    const rawImg = RawImage.fromCanvas(inCanvas);
    const { pixel_values } = await rmbgProcessorCache(rawImg);
    const { output } = await rmbgModelCache({ input: pixel_values });
    const mask = await RawImage.fromTensor(output[0].mul(255).to('uint8')).resize(rawCanvas.width, rawCanvas.height);

    const fgCanvas = document.createElement('canvas');
    fgCanvas.width = rawCanvas.width;
    fgCanvas.height = rawCanvas.height;
    const fCtx = fgCanvas.getContext('2d');
    fCtx.drawImage(rawCanvas, 0, 0);
    const imgData = fCtx.getImageData(0, 0, fgCanvas.width, fgCanvas.height);
    const d = imgData.data;
    const mData = mask.data;
    const mChannels = mask.channels || Math.max(1, Math.round(mData.length / (fgCanvas.width * fgCanvas.height)));
    for (let i = 0, p = 0; i < d.length; i += 4, p += mChannels) {
        d[i + 3] = mData[p];
    }
    fCtx.putImageData(imgData, 0, 0);
    return fgCanvas;
}

async function computeForegroundViaMediaPipeFallback(rawCanvas) {
    const seg = await ensureSelfieSegmentationLoaded();
    const maxDim = 960;
    const scale = Math.min(1, maxDim / Math.max(rawCanvas.width, rawCanvas.height));
    const inputCanvas = document.createElement('canvas');
    inputCanvas.width = Math.max(1, Math.round(rawCanvas.width * scale));
    inputCanvas.height = Math.max(1, Math.round(rawCanvas.height * scale));
    inputCanvas.getContext('2d').drawImage(rawCanvas, 0, 0, inputCanvas.width, inputCanvas.height);

    const results = await (bgSegQueue = bgSegQueue.then(() => new Promise((resolve, reject) => {
        bgSegPendingResolve = resolve;
        Promise.resolve(seg.send({ image: inputCanvas })).catch((err) => {
            bgSegPendingResolve = null;
            reject(err);
        });
    })));

    const maskSrc = results?.segmentationMask;
    if (!maskSrc) throw new Error('Mask generation failed.');

    const mCanvas = document.createElement('canvas');
    mCanvas.width = rawCanvas.width;
    mCanvas.height = rawCanvas.height;
    const mCtx = mCanvas.getContext('2d');
    mCtx.drawImage(maskSrc, 0, 0, mCanvas.width, mCanvas.height);

    // High confidence threshold eliminates grey wall halo on fallback
    const imgData = mCtx.getImageData(0, 0, mCanvas.width, mCanvas.height);
    const d = imgData.data;
    for (let i = 0; i < d.length; i += 4) {
        const conf = d[i];
        const alpha = conf <= 170 ? 0 : (conf >= 230 ? 255 : Math.round(((conf - 170) / 60) * 255));
        d[i] = 255;
        d[i + 1] = 255;
        d[i + 2] = 255;
        d[i + 3] = alpha;
    }
    mCtx.putImageData(imgData, 0, 0);

    const fgCanvas = document.createElement('canvas');
    fgCanvas.width = rawCanvas.width;
    fgCanvas.height = rawCanvas.height;
    const fCtx = fgCanvas.getContext('2d');
    fCtx.drawImage(mCanvas, 0, 0);
    fCtx.globalCompositeOperation = 'source-in';
    fCtx.drawImage(rawCanvas, 0, 0);
    return fgCanvas;
}

async function applyPassportBg(colorHex) {
    passportBgColor = String(colorHex || '').trim();
    updatePassportBgButtonsUI(passportBgColor);
    const statusEl = document.getElementById('passportBgStatus');

    if (!originalImage) return;
    if (!passportBgColor) {
        if (statusEl) statusEl.innerHTML = 'Original';
        studioEditsDirty = (rotationDeg !== 0 || flipH || brightnessPct !== 100 || contrastPct !== 100 || !!manualCropNorm);
        drawStudioPreview();
        return;
    }

    const currentKey = `${originalImage.width}x${originalImage.height}|${rotationDeg}|${flipH ? 1 : 0}|${(originalImage.src || '').length}`;
    if (bgForegroundCanvas && bgMaskKey === currentKey) {
        studioEditsDirty = true;
        if (statusEl) statusEl.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Background updated</span>';
        drawStudioPreview();
        return;
    }

    if (statusEl) statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Precision AI removing background...</span>';

    try {
        const raw = getRawOrientedCanvas();
        try {
            bgForegroundCanvas = await computeForegroundViaRmbg14(raw, statusEl);
        } catch (rmbgErr) {
            bgForegroundCanvas = await computeForegroundViaMediaPipeFallback(raw);
        }
        bgMaskKey = currentKey;
        studioEditsDirty = true;
        if (statusEl) statusEl.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Background applied</span>';
        drawStudioPreview();
    } catch (err) {
        passportBgColor = '';
        updatePassportBgButtonsUI('');
        if (statusEl) statusEl.innerHTML = `<span class="text-danger">${err?.message || 'Background change failed.'}</span>`;
    }
}

function getWorkingImageCanvas() {
    const tmp = getTransformedBaseCanvas();

    if (manualCropNorm) {
        const sx = Math.max(0, Math.round(manualCropNorm.x * tmp.width));
        const sy = Math.max(0, Math.round(manualCropNorm.y * tmp.height));
        const cw = Math.max(10, Math.min(tmp.width - sx, Math.round(manualCropNorm.w * tmp.width)));
        const ch = Math.max(10, Math.min(tmp.height - sy, Math.round(manualCropNorm.h * tmp.height)));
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

function getCropTargetRatio() {
    const val = document.getElementById('cropAspectSelect')?.value || 'passport';
    if (val === 'passport') return {{ ((float) ($passportCfg['photo_width_mm'] ?? 35)) / max(1, (float) ($passportCfg['photo_height_mm'] ?? 45)) }};
    if (val === 'square') return 1;
    if (val === 'photo46') return 4 / 6;
    return null; // free
}

function makeCenteredCropBox(imgW, imgH, ratio) {
    let w = 0.78, h = 0.78;
    if (ratio) {
        const imgAspect = imgW / imgH;
        // normalized w/h = ratio / imgAspect
        const normRatio = ratio / imgAspect;
        if (normRatio > 1) {
            w = 0.8;
            h = w / normRatio;
            if (h > 0.85) { h = 0.85; w = h * normRatio; }
        } else {
            h = 0.85;
            w = h * normRatio;
            if (w > 0.85) { w = 0.85; h = w / normRatio; }
        }
    }
    return { x: (1 - w) / 2, y: (1 - h) / 2, w, h };
}

function drawCoverImage(ctx, src, dx, dy, dw, dh, topBias = 0.12) {
    const srcRatio = src.width / src.height;
    const dstRatio = dw / dh;
    let sx = 0, sy = 0, sw = src.width, sh = src.height;
    if (srcRatio > dstRatio) {
        sw = Math.round(src.height * dstRatio);
        sx = Math.round((src.width - sw) / 2);
    } else {
        sh = Math.round(src.width / dstRatio);
        // Anchor near top (head intact) while adjusting lower chest edge when Name/DOB footer is shown
        sy = Math.round((src.height - sh) * topBias);
    }
    ctx.drawImage(src, sx, sy, sw, sh, dx, dy, dw, dh);
}

function drawPassportCellImage(ctx, src, dx, dy, dw, dh, hasFooter) {
    // Keep full cell width without shrinking/side borders; anchor near top (0.04) when footer is present so head is never cut
    drawCoverImage(ctx, src, dx, dy, dw, dh, hasFooter ? 0.04 : 0.12);
}

function drawStudioPreview() {
    if (!originalImage) return;
    const canvas = document.getElementById('studioCanvas');
    const ctx = canvas.getContext('2d');
    const dimBadge = document.getElementById('cropDimBadge');

    if (cropMode) {
        const base = getTransformedBaseCanvas();
        canvas.width = base.width;
        canvas.height = base.height;
        ctx.drawImage(base, 0, 0);

        if (!draftCrop) {
            draftCrop = makeCenteredCropBox(base.width, base.height, getCropTargetRatio());
        }

        const x = draftCrop.x * canvas.width;
        const y = draftCrop.y * canvas.height;
        const w = draftCrop.w * canvas.width;
        const h = draftCrop.h * canvas.height;

        // Dark overlay outside crop box
        ctx.fillStyle = 'rgba(15, 23, 42, 0.58)';
        ctx.fillRect(0, 0, canvas.width, y);
        ctx.fillRect(0, y + h, canvas.width, canvas.height - (y + h));
        ctx.fillRect(0, y, x, h);
        ctx.fillRect(x + w, y, canvas.width - (x + w), h);

        // Rule of thirds
        ctx.save();
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
        ctx.lineWidth = Math.max(1, canvas.width * 0.0015);
        ctx.beginPath();
        ctx.moveTo(x + w / 3, y); ctx.lineTo(x + w / 3, y + h);
        ctx.moveTo(x + (2 * w) / 3, y); ctx.lineTo(x + (2 * w) / 3, y + h);
        ctx.moveTo(x, y + h / 3); ctx.lineTo(x + w, y + h / 3);
        ctx.moveTo(x, y + (2 * h) / 3); ctx.lineTo(x + w, y + (2 * h) / 3);
        ctx.stroke();

        // Crisp border & corner brackets
        const lw = Math.max(2, canvas.width * 0.003);
        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = lw;
        ctx.strokeRect(x, y, w, h);

        // 8 resize handles
        const hs = Math.max(10, Math.min(22, canvas.width * 0.018));
        const handles = [
            [x, y], [x + w / 2, y], [x + w, y],
            [x + w, y + h / 2], [x + w, y + h],
            [x + w / 2, y + h], [x, y + h], [x, y + h / 2],
        ];
        handles.forEach(([hx, hy]) => {
            ctx.fillStyle = '#4f46e5';
            ctx.fillRect(hx - hs / 2, hy - hs / 2, hs, hs);
            ctx.strokeStyle = '#ffffff';
            ctx.lineWidth = Math.max(1.5, lw * 0.7);
            ctx.strokeRect(hx - hs / 2, hy - hs / 2, hs, hs);
        });
        ctx.restore();

        if (dimBadge) {
            dimBadge.textContent = `${Math.round(w)} × ${Math.round(h)} px`;
            dimBadge.classList.remove('d-none');
        }
        return;
    }

    if (dimBadge) dimBadge.classList.add('d-none');

    const src = getWorkingImageCanvas();
    const sel = document.getElementById('passportCount');
    const count = parseInt(sel?.value || '0', 10);
    if (count === 0) {
        canvas.width = src.width;
        canvas.height = src.height;
        ctx.drawImage(src, 0, 0);
        return;
    }

    const orient = document.getElementById('orientation')?.value || 'portrait';
    const isLandscape = orient === 'landscape';
    const paperSelVal = (document.getElementById('paperSize')?.value || 'A4').trim().toLowerCase();
    const is4x6 = paperSelVal === '4x6';
    const A4_W = is4x6 ? (isLandscape ? 1500 : 1000) : (isLandscape ? 1754 : 1240);
    const A4_H = is4x6 ? (isLandscape ? 1000 : 1500) : (isLandscape ? 1240 : 1754);
    canvas.width = A4_W;
    canvas.height = A4_H;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, A4_W, A4_H);

    const shopPhotosPerRow = {{ (int) ($passportCfg['photos_per_row'] ?? 0) }};
    const cols = shopPhotosPerRow > 0 ? shopPhotosPerRow : (isLandscape ? 7 : 5);
    const marginX = is4x6 ? 40 : 48, marginY = is4x6 ? 40 : 48, gap = is4x6 ? 20 : 24;
    let cellW = Math.floor((A4_W - marginX * 2 - gap * (cols - 1)) / cols);
    let cellH = Math.round(cellW * (4.5 / 3.5));
    const rowsNeeded = Math.max(1, Math.ceil(count / cols));
    const maxCellH = Math.floor((A4_H - marginY * 2 - gap * (rowsNeeded - 1)) / rowsNeeded);
    if (cellH > maxCellH && maxCellH > 20) {
        cellH = maxCellH;
        cellW = Math.round(cellH * (3.5 / 4.5));
    }
    const drawBorder = document.getElementById('passportCutBorder')?.checked ?? true;
    const pName = (document.getElementById('passportNameInput')?.value || '').trim().slice(0, 40);
    const pDobRaw = (document.getElementById('passportDobInput')?.value || '').trim().slice(0, 25);
    const captionLines = [];
    if (pName) captionLines.push({ text: pName.toUpperCase(), kind: 'name' });
    if (pDobRaw) captionLines.push({ text: pDobRaw.toUpperCase(), kind: 'dob' });
    const footerH = captionLines.length >= 2 ? Math.max(18, Math.round(cellH * 0.19)) : (captionLines.length === 1 ? Math.max(15, Math.round(cellH * 0.14)) : 0);
    const photoDrawH = Math.max(20, cellH - footerH);

    for (let i = 0; i < count; i++) {
        const r = Math.floor(i / cols);
        const c = i % cols;
        const x = marginX + c * (cellW + gap);
        const y = marginY + r * (cellH + gap);
        if (y + cellH > A4_H - 24) break;

        drawPassportCellImage(ctx, src, x, y, cellW, photoDrawH, footerH > 0);
        if (footerH > 0) {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(x, y + photoDrawH, cellW, footerH);
            ctx.strokeStyle = '#cbd5e1';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(x, y + photoDrawH);
            ctx.lineTo(x + cellW, y + photoDrawH);
            ctx.stroke();

            ctx.fillStyle = '#0f172a';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            const gapY = captionLines.length >= 2 ? Math.max(4, Math.round(footerH * 0.14)) : 0;
            const sized = captionLines.map((entry) => {
                const targetRatio = captionLines.length >= 2
                    ? (entry.kind === 'name' ? 0.36 : 0.27)
                    : (entry.kind === 'name' ? 0.56 : 0.46);
                let fSize = Math.max(8, Math.min(20, Math.round(footerH * targetRatio)));
                if (entry.kind === 'name' && fSize > 10) fSize -= 2;
                ctx.font = `bold ${fSize}px Arial, sans-serif`;
                while (fSize > 6 && ctx.measureText(entry.text).width > (cellW - 8)) {
                    fSize -= 1;
                    ctx.font = `bold ${fSize}px Arial, sans-serif`;
                }
                return { text: entry.text, fSize };
            });
            const totalBlockH = sized.reduce((acc, s) => acc + s.fSize, 0) + gapY * Math.max(0, sized.length - 1);
            let curY = y + photoDrawH + Math.max(1, (footerH - totalBlockH) / 2);
            sized.forEach((s) => {
                ctx.font = `bold ${s.fSize}px Arial, sans-serif`;
                ctx.fillText(s.text, x + cellW / 2, curY + s.fSize / 2);
                curY += s.fSize + gapY;
            });
        }
        if (drawBorder) {
            ctx.strokeStyle = '#94a3b8';
            ctx.lineWidth = 2;
            ctx.strokeRect(x, y, cellW, cellH);
        }
    }
}

function setCropUiActive(active) {
    cropMode = active;
    document.getElementById('cropControlsBar').classList.toggle('d-none', !active);
    document.getElementById('manualCropBtn').classList.toggle('btn-primary', active);
    document.getElementById('manualCropBtn').classList.toggle('btn-outline-dark', !active);
}

function startManualCrop() {
    if (!originalImage) return;
    const base = getTransformedBaseCanvas();
    draftCrop = manualCropNorm ? { ...manualCropNorm } : makeCenteredCropBox(base.width, base.height, getCropTargetRatio());
    setCropUiActive(true);
    drawStudioPreview();
}

function cancelManualCrop() {
    draftCrop = null;
    cropInteraction = null;
    studioEditsDirty = true;
    setCropUiActive(false);
    drawStudioPreview();
}

function onCropAspectChange() {
    if (!originalImage || !cropMode) return;
    const base = getTransformedBaseCanvas();
    draftCrop = makeCenteredCropBox(base.width, base.height, getCropTargetRatio());
    drawStudioPreview();
}

function applyManualCrop() {
    if (draftCrop && draftCrop.w > 0.03 && draftCrop.h > 0.03) {
        manualCropNorm = {
            x: Math.max(0, Math.min(1 - draftCrop.w, draftCrop.x)),
            y: Math.max(0, Math.min(1 - draftCrop.h, draftCrop.y)),
            w: Math.min(1, draftCrop.w),
            h: Math.min(1, draftCrop.h),
        };
        autoCropped = false;
    }
    draftCrop = null;
    cropInteraction = null;
    studioEditsDirty = true;
    setCropUiActive(false);
    drawStudioPreview();
}

function onPassportCountChange(preserveOrientation = false) {
    setCropUiActive(false);
    const sel = document.getElementById('passportCount');
    const count = parseInt(sel?.value || '0', 10);
    const optPaper = sel?.options[sel.selectedIndex]?.dataset?.paper;
    if (count > 0 && optPaper) {
        const paperSelect = document.getElementById('paperSize');
        if (paperSelect) {
            let opt = Array.from(paperSelect.options).find(o => o.value.toUpperCase() === optPaper.toUpperCase());
            if (!opt) {
                opt = document.createElement('option');
                opt.value = optPaper;
                opt.textContent = optPaper;
                opt.dataset.tempPassport = '1';
                paperSelect.appendChild(opt);
            }
            paperSelect.value = opt.value;
        }
        if (!preserveOrientation) {
            const orientSelect = document.getElementById('orientation');
            if (orientSelect) {
                orientSelect.value = optPaper.trim().toLowerCase() === '4x6' ? 'landscape' : 'portrait';
            }
        }
    }
    if (count > 0) {
        if (!manualCropNorm) autoCropped = true;
        selectMode('color');
    }
    drawStudioPreview();
    if (typeof calculatePrice === 'function') calculatePrice();
}

function applyAutoCrop() {
    setCropUiActive(false);
    manualCropNorm = null;
    autoCropped = true;
    drawStudioPreview();
}

function rotateImage() {
    setCropUiActive(false);
    rotationDeg = (rotationDeg + 90) % 360;
    manualCropNorm = null;
    bgForegroundCanvas = null;
    studioEditsDirty = true;
    if (passportBgColor) {
        applyPassportBg(passportBgColor);
        return;
    }
    drawStudioPreview();
}

function flipImage() {
    setCropUiActive(false);
    flipH = !flipH;
    manualCropNorm = null;
    bgForegroundCanvas = null;
    studioEditsDirty = true;
    if (passportBgColor) {
        applyPassportBg(passportBgColor);
        return;
    }
    drawStudioPreview();
}

function onAdjustmentChange() {
    brightnessPct = parseInt(document.getElementById('studioBrightness').value || '100', 10);
    contrastPct = parseInt(document.getElementById('studioContrast').value || '100', 10);
    document.getElementById('brightnessVal').textContent = brightnessPct + '%';
    document.getElementById('contrastVal').textContent = contrastPct + '%';
    studioEditsDirty = true;
    drawStudioPreview();
}

function resetStudio() {
    rotationDeg = 0;
    flipH = false;
    brightnessPct = 100;
    contrastPct = 100;
    autoCropped = false;
    manualCropNorm = null;
    draftCrop = null;
    cropInteraction = null;
    passportBgColor = '';
    bgForegroundCanvas = null;
    bgMaskKey = '';
    studioEditsDirty = false;
    updatePassportBgButtonsUI('');
    const bgSt = document.getElementById('passportBgStatus');
    if (bgSt) bgSt.textContent = 'Original';
    document.getElementById('studioBrightness').value = '100';
    document.getElementById('studioContrast').value = '100';
    document.getElementById('brightnessVal').textContent = '100%';
    document.getElementById('contrastVal').textContent = '100%';
    const pSel = document.getElementById('passportCount');
    if (window.activeTopPrintMode === 'passport_photo' && pSel && pSel.options.length > 1) {
        const currentVal = parseInt(pSel.value || '0', 10);
        if (!currentVal || currentVal <= 0) {
            const twoOpt = Array.from(pSel.options).find(o => o.value === '2');
            pSel.value = twoOpt ? '2' : pSel.options[1].value;
            onPassportCountChange(false);
        } else {
            autoCropped = true;
            onPassportCountChange(true);
        }
        setCropUiActive(false);
        return;
    } else if (pSel) {
        pSel.value = '0';
    }
    setCropUiActive(false);
    drawStudioPreview();
    if (typeof calculatePrice === 'function') calculatePrice();
}

(function bindCropEvents() {
    const canvas = document.getElementById('studioCanvas');
    const getNormPos = (e) => {
        const rect = canvas.getBoundingClientRect();
        return {
            x: Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width)),
            y: Math.max(0, Math.min(1, (e.clientY - rect.top) / rect.height)),
        };
    };

    const hitTest = (pos) => {
        if (!draftCrop) return 'new';
        const rect = canvas.getBoundingClientRect();
        const tolX = 18 / Math.max(1, rect.width);
        const tolY = 18 / Math.max(1, rect.height);
        const { x, y, w, h } = draftCrop;
        const nearL = Math.abs(pos.x - x) <= tolX;
        const nearR = Math.abs(pos.x - (x + w)) <= tolX;
        const nearT = Math.abs(pos.y - y) <= tolY;
        const nearB = Math.abs(pos.y - (y + h)) <= tolY;
        const inX = pos.x >= x - tolX && pos.x <= x + w + tolX;
        const inY = pos.y >= y - tolY && pos.y <= y + h + tolY;

        if (nearL && nearT) return 'nw';
        if (nearR && nearT) return 'ne';
        if (nearR && nearB) return 'se';
        if (nearL && nearB) return 'sw';
        if (nearT && inX) return 'n';
        if (nearB && inX) return 's';
        if (nearL && inY) return 'w';
        if (nearR && inY) return 'e';
        if (pos.x > x && pos.x < x + w && pos.y > y && pos.y < y + h) return 'move';
        return 'new';
    };

    canvas.addEventListener('pointerdown', (e) => {
        if (!cropMode) return;
        e.preventDefault();
        canvas.setPointerCapture(e.pointerId);
        const pos = getNormPos(e);
        const type = hitTest(pos);
        cropInteraction = {
            type,
            startX: pos.x,
            startY: pos.y,
            orig: draftCrop ? { ...draftCrop } : { x: pos.x, y: pos.y, w: 0, h: 0 },
        };
        if (type === 'new') {
            draftCrop = { x: pos.x, y: pos.y, w: 0.01, h: 0.01 };
            drawStudioPreview();
        }
    });

    canvas.addEventListener('pointermove', (e) => {
        if (!cropMode) {
            canvas.style.cursor = 'default';
            return;
        }
        const pos = getNormPos(e);
        if (!cropInteraction) {
            const h = hitTest(pos);
            const cursors = { nw: 'nwse-resize', se: 'nwse-resize', ne: 'nesw-resize', sw: 'nesw-resize', n: 'ns-resize', s: 'ns-resize', e: 'ew-resize', w: 'ew-resize', move: 'move', new: 'crosshair' };
            canvas.style.cursor = cursors[h] || 'crosshair';
            return;
        }

        const dx = pos.x - cropInteraction.startX;
        const dy = pos.y - cropInteraction.startY;
        const o = cropInteraction.orig;
        const minSize = 0.06;
        const ratio = getCropTargetRatio();
        const imgAspect = canvas.width / Math.max(1, canvas.height);
        const normRatio = ratio ? (ratio / imgAspect) : null;

        if (cropInteraction.type === 'move') {
            draftCrop = {
                x: Math.max(0, Math.min(1 - o.w, o.x + dx)),
                y: Math.max(0, Math.min(1 - o.h, o.y + dy)),
                w: o.w,
                h: o.h,
            };
        } else if (cropInteraction.type === 'new') {
            let x = Math.min(cropInteraction.startX, pos.x);
            let y = Math.min(cropInteraction.startY, pos.y);
            let w = Math.max(minSize, Math.abs(dx));
            let h = normRatio ? (w / normRatio) : Math.max(minSize, Math.abs(dy));
            if (x + w > 1) w = 1 - x;
            if (y + h > 1) {
                h = 1 - y;
                if (normRatio) w = h * normRatio;
            }
            draftCrop = { x, y, w, h };
        } else {
            let x = o.x, y = o.y, w = o.w, h = o.h;
            const t = cropInteraction.type;
            if (t.includes('e')) w = Math.max(minSize, Math.min(1 - x, o.w + dx));
            if (t.includes('s')) h = Math.max(minSize, Math.min(1 - y, o.h + dy));
            if (t.includes('w')) {
                const nx = Math.max(0, Math.min(o.x + o.w - minSize, o.x + dx));
                w = o.w + (o.x - nx);
                x = nx;
            }
            if (t.includes('n')) {
                const ny = Math.max(0, Math.min(o.y + o.h - minSize, o.y + dy));
                h = o.h + (o.y - ny);
                y = ny;
            }
            if (normRatio) {
                if (t === 'n' || t === 's') {
                    w = Math.min(1 - x, h * normRatio);
                    h = w / normRatio;
                } else {
                    h = Math.min(1 - y, w / normRatio);
                    w = h * normRatio;
                }
            }
            draftCrop = { x, y, w, h };
        }
        drawStudioPreview();
    });

    const endInteraction = (e) => {
        if (!cropInteraction) return;
        cropInteraction = null;
        try { canvas.releasePointerCapture(e.pointerId); } catch (_) {}
    };
    canvas.addEventListener('pointerup', endInteraction);
    canvas.addEventListener('pointercancel', endInteraction);
})();

async function saveEditedImage() {
    const canvas = document.getElementById('studioCanvas');
    const isPassportGrid = window.activeTopPrintMode === 'passport_photo' && parseInt(document.getElementById('passportCount')?.value || '0', 10) > 0;
    const exportCanvas = (isPassportGrid && originalImage) ? getWorkingImageCanvas() : canvas;
    const btn = document.getElementById('applyEditBtn');
    const st = document.getElementById('studioStatus');
    btn.disabled = true;
    st.innerHTML = '<span class="text-primary">Saving edited print sheet...</span>';

    return new Promise((resolve) => {
        exportCanvas.toBlob(async (blob) => {
            if (!blob) {
                btn.disabled = false;
                resolve(false);
                return;
            }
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
                    const errSpan = document.createElement('span');
                    errSpan.className = 'text-danger';
                    errSpan.textContent = data.message || 'Save failed';
                    st.replaceChildren(errSpan);
                    btn.disabled = false;
                    resolve(false);
                    return;
                }
                uploadedDocId = data.data.id;
                uploadedDocToken = data.data.upload_token || null;
                studioEditsDirty = false;
                document.getElementById('docName').textContent = data.data.original_name;
                document.getElementById('docPreviewLink').href = data.data.preview_url;
                st.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Edited file ready for Pay &amp; Print!</span>';
                await calculatePrice();
                resolve(true);
            } catch (err) {
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = `Error: ${err.message || 'Network error'}`;
                st.replaceChildren(errSpan);
                resolve(false);
            } finally {
                btn.disabled = false;
            }
        }, 'image/png');
    });
}

// Convert browser .webp / .heic / .heif images cleanly to .jpg before upload
window.normalizeUploadImageFile = async function (rawFile) {
    if (!rawFile) return rawFile;
    const nameLower = String(rawFile.name || '').toLowerCase();
    const mimeLower = String(rawFile.type || '').toLowerCase();
    const isWebp = mimeLower === 'image/webp' || nameLower.endsWith('.webp');
    const isHeic = mimeLower === 'image/heic' || mimeLower === 'image/heif' || nameLower.endsWith('.heic') || nameLower.endsWith('.heif');

    if (!isWebp && !isHeic) {
        return rawFile;
    }

    const baseName = (rawFile.name || 'photo').replace(/\.(webp|heic|heif)$/i, '') || 'photo';

    const drawBlobToJpgFile = (blobOrFile) => new Promise((resolve, reject) => {
        const objectUrl = URL.createObjectURL(blobOrFile);
        const img = new Image();
        img.onload = () => {
            try {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || img.width;
                canvas.height = img.naturalHeight || img.height;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0);
                canvas.toBlob((outBlob) => {
                    URL.revokeObjectURL(objectUrl);
                    if (!outBlob) {
                        reject(new Error('Canvas JPEG conversion failed.'));
                        return;
                    }
                    resolve(new File([outBlob], `${baseName}.jpg`, { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.93);
            } catch (err) {
                URL.revokeObjectURL(objectUrl);
                reject(err);
            }
        };
        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error('Image decode failed.'));
        };
        img.src = objectUrl;
    });

    if (isWebp) {
        return await drawBlobToJpgFile(rawFile);
    }

    // For HEIC/HEIF: try native browser decode first (Safari), otherwise lazy-load heic2any
    try {
        return await drawBlobToJpgFile(rawFile);
    } catch (_) {
        if (typeof window.heic2any !== 'function') {
            await new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = 'https://cdn.jsdelivr.net/npm/heic2any@0.0.4/dist/heic2any.min.js';
                s.async = true;
                s.onload = resolve;
                s.onerror = () => reject(new Error('Could not load HEIC converter.'));
                document.head.appendChild(s);
            });
        }
        const converted = await window.heic2any({ blob: rawFile, toType: 'image/jpeg', quality: 0.92 });
        const outBlob = Array.isArray(converted) ? converted[0] : converted;
        return new File([outBlob], `${baseName}.jpg`, { type: 'image/jpeg' });
    }
};

window.uploadedDocs = window.uploadedDocs || [];

function renderMultiDocList() {
    const box = document.getElementById('docPreviewBox');
    const listEl = document.getElementById('multiDocList');
    if (!listEl) return;
    if (window.uploadedDocs.length <= 1) {
        listEl.classList.add('d-none');
        listEl.innerHTML = '';
        if (window.uploadedDocs.length === 1) {
            const d = window.uploadedDocs[0];
            uploadedDocId = d.id;
            uploadedDocToken = d.upload_token;
            document.getElementById('docName').textContent = d.original_name;
            document.getElementById('docPages').textContent = d.page_count;
            document.getElementById('docPreviewLink').href = d.preview_url;
            box?.classList.remove('d-none');
        } else {
            uploadedDocId = null;
            uploadedDocToken = null;
            box?.classList.add('d-none');
        }
        return;
    }

    box?.classList.add('d-none');
    listEl.classList.remove('d-none');
    listEl.innerHTML = '';
    window.uploadedDocs.forEach((docItem, idx) => {
        const row = document.createElement('div');
        row.className = 'p-2 rounded-3 bg-light border d-flex justify-content-between align-items-center gap-2';
        row.innerHTML = `
            <div class="text-truncate">
                <div class="small fw-semibold text-truncate">${docItem.original_name}</div>
                <div class="text-muted" style="font-size: 0.72rem;">Pages: <strong>${docItem.page_count}</strong></div>
            </div>
            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                <a href="${docItem.preview_url}" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2 rounded-pill">Preview</a>
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill" data-idx="${idx}" title="Remove">&times;</button>
            </div>
        `;
        row.querySelector('button')?.addEventListener('click', async () => {
            window.uploadedDocs.splice(idx, 1);
            renderMultiDocList();
            if (window.uploadedDocs.length > 0) {
                await calculatePrice();
            } else {
                document.getElementById('uploadStatus').textContent = '';
                document.getElementById('payNowBtn').disabled = true;
            }
        });
        listEl.appendChild(row);
    });
}

document.getElementById('docFile').addEventListener('change', async (e) => {
    const rawFiles = Array.from(e.target.files || []);
    if (!rawFiles.length) return;

    const status = document.getElementById('uploadStatus');
    const isStandardMulti = window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf';

    if (!isStandardMulti || (rawFiles.length === 1 && window.uploadedDocs.length === 0)) {
        // Single-file path (preserves Photo Studio & Passport Photo flow)
        const rawFile = rawFiles[0];
        const isNeedsConvert = /\.(webp|heic|heif)$/i.test(rawFile.name || '') || ['image/webp', 'image/heic', 'image/heif'].includes((rawFile.type || '').toLowerCase());
        status.innerHTML = isNeedsConvert
            ? '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Converting photo &amp; uploading...</span>'
            : '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Uploading &amp; inspecting document...</span>';

        let file = rawFile;
        try {
            file = await window.normalizeUploadImageFile(rawFile);
        } catch (convErr) {
            const errSpan = document.createElement('span');
            errSpan.className = 'text-danger';
            errSpan.textContent = convErr.message || 'Could not convert this photo. Please choose JPG or PNG.';
            status.replaceChildren(errSpan);
            return;
        }

        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = (ev) => {
                const img = new Image();
                img.onload = () => {
                    originalImage = img;
                    document.getElementById('editStudioCard').classList.remove('d-none');
                    resetStudio();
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
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = data.message || 'Upload failed';
                status.replaceChildren(errSpan);
                return;
            }

            uploadedDocId = data.data.id;
            uploadedDocToken = data.data.upload_token || null;
            if (isStandardMulti) {
                window.uploadedDocs = [data.data];
                renderMultiDocList();
            } else {
                window.uploadedDocs = [];
                const listEl = document.getElementById('multiDocList');
                if (listEl) {
                    listEl.classList.add('d-none');
                    listEl.innerHTML = '';
                }
                const previewBox = document.getElementById('docPreviewBox');
                document.getElementById('docName').textContent = data.data.original_name || 'Uploaded photo';
                document.getElementById('docPages').textContent = data.data.page_count || 1;
                document.getElementById('docPreviewLink').href = data.data.preview_url || '#';
                previewBox?.classList.remove('d-none');
            }
            status.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Document ready!</span>';
            if (window.activeTopPrintMode === 'passport_photo' && typeof onPassportCountChange === 'function') {
                const pSelNow = document.getElementById('passportCount');
                if (pSelNow && (!pSelNow.value || pSelNow.value === '0') && pSelNow.options.length > 1) {
                    const twoOpt = Array.from(pSelNow.options).find(o => o.value === '2');
                    pSelNow.value = twoOpt ? '2' : pSelNow.options[1].value;
                    onPassportCountChange(false);
                } else {
                    onPassportCountChange(true);
                }
            }
            await calculatePrice();
        } catch (err) {
            const errSpan = document.createElement('span');
            errSpan.className = 'text-danger';
            errSpan.textContent = `Upload error: ${err.message || 'Network error'}`;
            status.replaceChildren(errSpan);
        }
        return;
    }

    // Multi-file upload in PDF / Image mode
    document.getElementById('editStudioCard').classList.add('d-none');
    originalImage = null;
    status.innerHTML = `<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Uploading ${rawFiles.length} file(s)...</span>`;

    let uploadedCount = 0;
    for (const rawFile of rawFiles) {
        let file = rawFile;
        try {
            file = await window.normalizeUploadImageFile(rawFile);
        } catch {
            continue;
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
            if (res.ok && data.success && data.data) {
                window.uploadedDocs.push(data.data);
                uploadedCount++;
            }
        } catch {
            // continue remaining files
        }
    }

    e.target.value = '';
    if (window.uploadedDocs.length > 0) {
        uploadedDocId = window.uploadedDocs[0].id;
        uploadedDocToken = window.uploadedDocs[0].upload_token || null;
        renderMultiDocList();
        status.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>${window.uploadedDocs.length} document(s) ready!</span>`;
        await calculatePrice();
    } else if (uploadedCount === 0) {
        status.innerHTML = '<span class="text-danger">Could not upload selected files.</span>';
    }
});

document.querySelectorAll('.config-input').forEach(el => {
    el.addEventListener('change', calculatePrice);
});

function getMixedColorPagesValue() {
    const toggle = document.getElementById('mixedColorToggle');
    const isPdfMode = window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf';
    if (!isPdfMode || !toggle?.checked) return null;
    const val = (document.getElementById('colorPagesInput')?.value || '').trim();
    return val !== '' ? val : null;
}

function onMixedColorToggle() {
    const toggle = document.getElementById('mixedColorToggle');
    const box = document.getElementById('mixedColorBox');
    const input = document.getElementById('colorPagesInput');
    const summaryEl = document.getElementById('mixedColorSummary');
    if (toggle?.checked) {
        box?.classList.remove('d-none');
        if (input && !input.value.trim()) {
            input.value = '1';
        }
    } else {
        box?.classList.add('d-none');
        if (input) input.value = '';
        if (summaryEl) {
            summaryEl.textContent = '';
            summaryEl.classList.add('d-none');
        }
    }
    calculatePrice();
}

function setMixedColorPreset(pagesStr) {
    const toggle = document.getElementById('mixedColorToggle');
    const input = document.getElementById('colorPagesInput');
    if (toggle && !toggle.checked) toggle.checked = true;
    document.getElementById('mixedColorBox')?.classList.remove('d-none');
    if (input) input.value = pagesStr;
    calculatePrice();
}

async function calculatePrice() {
    if (!uploadedDocId) return;
    const errBox = document.getElementById('priceError');
    errBox.classList.add('d-none');

    const mixedColorPages = getMixedColorPagesValue();
    const payload = {
        shop_slug: shopSlug,
        document_id: uploadedDocId,
        upload_token: uploadedDocToken,
        paper_size: document.getElementById('paperSize').value || (window.activeTopPrintMode === 'passport_photo' ? (document.getElementById('passportCount')?.selectedOptions?.[0]?.dataset?.paper || 'A4') : ''),
        print_mode: document.getElementById('printMode').value,
        print_side: document.getElementById('printSide').value,
        duplex_edge: document.getElementById('duplexEdgeSelect')?.value || null,
        print_category: window.activeTopPrintMode === 'id_card' ? 'id_card' : (window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'pdf'),
        photo_count_per_sheet: window.activeTopPrintMode === 'passport_photo' ? (parseInt(document.getElementById('passportCount')?.value || '0', 10) || null) : null,
        passport_name: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportNameInput')?.value || '').trim() || null) : null,
        passport_dob: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportDobInput')?.value || '').trim() || null) : null,
        orientation: document.getElementById('orientation').value,
        copies: parseInt(document.getElementById('copies').value || '1', 10),
        page_range: document.getElementById('pageRange').value || 'all',
        color_pages: mixedColorPages,
        coupon_code: document.getElementById('couponCode').value || null,
    };

    const docsToCalc = (window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf') && window.uploadedDocs.length > 1
        ? window.uploadedDocs
        : [{ id: uploadedDocId, upload_token: uploadedDocToken }];

    const mixSummaryEl = document.getElementById('mixedColorSummary');
    try {
        let totalPages = 0, totalSides = 0, totalSheets = 0, totalDiscount = 0, totalTax = 0, grandTotal = 0, copiesVal = 1;
        let splitParts = [];
        for (const docItem of docsToCalc) {
            const res = await fetch(`${API_BASE}/orders/calculate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ ...payload, document_id: docItem.id, upload_token: docItem.upload_token }),
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                errBox.textContent = data.message || 'Unable to calculate price.';
                errBox.classList.remove('d-none');
                return;
            }
            const d = data.data;
            totalPages += Number(d.selected_pages || 0);
            totalSides += Number(d.printed_sides_count || 0);
            totalSheets += Number(d.sheets_count || 0);
            totalDiscount += Number(d.discount_amount || 0);
            totalTax += Number(d.tax_amount || 0);
            grandTotal += Number(d.total_amount || 0);
            copiesVal = d.copies;
            if (Array.isArray(d.split_breakdown) && d.split_breakdown.length > 0) {
                splitParts = d.split_breakdown;
            }
        }

        if (mixSummaryEl) {
            if (splitParts.length > 1) {
                mixSummaryEl.textContent = splitParts.map(s => `${String(s.print_mode).toUpperCase()} (p.${s.page_range}): ₹${Number(s.subtotal).toFixed(2)}`).join(' + ');
                mixSummaryEl.classList.remove('d-none');
            } else {
                mixSummaryEl.textContent = '';
                mixSummaryEl.classList.add('d-none');
            }
        }

        document.getElementById('summarySides').textContent = `${totalPages}p × ${copiesVal} (${totalSides} sides)`;
        document.getElementById('summarySheets').textContent = `${totalSheets} sheet(s)`;
        document.getElementById('summaryExtras').textContent = `-₹${totalDiscount.toFixed(2)} / +₹${totalTax.toFixed(2)} tax`;
        document.getElementById('summaryTotal').textContent = `₹${grandTotal.toFixed(2)}`;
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

    if (originalImage && studioEditsDirty) {
        const saved = await saveEditedImage();
        if (!saved) {
            errBox.textContent = 'Could not save edited photo before placing order. Please try again.';
            errBox.classList.remove('d-none');
            btn.disabled = false;
            return;
        }
    }

    const payload = {
        shop_slug: shopSlug,
        document_id: uploadedDocId,
        upload_token: uploadedDocToken,
        paper_size: document.getElementById('paperSize').value || (window.activeTopPrintMode === 'passport_photo' ? (document.getElementById('passportCount')?.selectedOptions?.[0]?.dataset?.paper || 'A4') : ''),
        print_mode: document.getElementById('printMode').value,
        print_side: document.getElementById('printSide').value,
        duplex_edge: document.getElementById('duplexEdgeSelect')?.value || null,
        print_category: window.activeTopPrintMode === 'id_card' ? 'id_card' : (window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'pdf'),
        photo_count_per_sheet: window.activeTopPrintMode === 'passport_photo' ? (parseInt(document.getElementById('passportCount')?.value || '0', 10) || null) : null,
        passport_name: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportNameInput')?.value || '').trim() || null) : null,
        passport_dob: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportDobInput')?.value || '').trim() || null) : null,
        orientation: document.getElementById('orientation').value,
        copies: parseInt(document.getElementById('copies').value || '1', 10),
        page_range: document.getElementById('pageRange').value || 'all',
        color_pages: getMixedColorPagesValue(),
        coupon_code: document.getElementById('couponCode').value || null,
        payment_mode: paymentMode,
    };

    const isMultiStandard = (window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf') && window.uploadedDocs.length > 1;
    const orderPayload = isMultiStandard
        ? {
            ...payload,
            documents: window.uploadedDocs.map((d) => ({ document_id: d.id, upload_token: d.upload_token })),
        }
        : payload;

    const res = await fetch(`${API_BASE}/orders`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(orderPayload),
    });
    const json = await res.json();

    if (!res.ok || !json.success) {
        errBox.textContent = json.message || 'Could not initiate order.';
        errBox.classList.remove('d-none');
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (json.agent_offline) {
            const onlineBtn = document.getElementById('onlinePayModeBtn');
            if (onlineBtn) {
                onlineBtn.disabled = true;
                onlineBtn.classList.remove('active');
            }
        }
        btn.disabled = false;
        return;
    }

    const d = json.data;
    if (d.payment_mode === 'cash') {
        window.location.href = d.tracking_url;
        return;
    }

    if (d.gateway === 'cashfree') {
        const cashfree = Cashfree({ mode: d.cashfree_mode || 'sandbox' });
        cashfree.checkout({
            paymentSessionId: d.cashfree_payment_session_id,
            redirectTarget: '_modal',
        }).then(async (result) => {
            if (result.error) {
                errBox.textContent = result.error.message || 'Cashfree checkout cancelled or failed.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
                return;
            }
            const verifyRes = await fetch(`${API_BASE}/payments/verify`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ gateway: 'cashfree', cashfree_order_id: d.cashfree_order_id }),
            });
            const verifyJson = await verifyRes.json();
            if (verifyRes.ok && verifyJson.success) {
                window.location.href = verifyJson.data.tracking_url;
            } else {
                errBox.textContent = verifyJson.message || 'Cashfree payment verification failed.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
            }
        });
        return;
    }

    const rzp = new Razorpay({
        key: d.razorpay_key_id,
        amount: d.amount_paise,
        currency: d.currency,
        name: @json($brandName ?? 'EazyPrynt'),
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

// Top-Level Print Mode Switcher (PDF/Image Default | Passport Photo | Aadhar/PAN)
(function () {
    const modeButtons = document.querySelectorAll('.mode-tab-btn');
    const standardCard = document.getElementById('standardUploadCard');
    const idCardStudio = document.getElementById('idCardStudioCard');
    const fileInputEl = document.getElementById('docFile');
    const frontInput = document.getElementById('idCardFrontInput');
    const backInput = document.getElementById('idCardBackInput');
    const idPreviewWrap = document.getElementById('idCardPreviewWrap');
    const idPreviewImg = document.getElementById('idCardPreviewImg');
    const idPreviewStatus = document.getElementById('idCardPreviewStatus');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    modeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            modeButtons.forEach((b) => {
                b.classList.remove('btn-primary', 'active');
                b.classList.add('btn-outline-primary');
            });
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary', 'active');

            const mode = btn.dataset.mode;
            window.activeTopPrintMode = mode;

            // Reset shared print settings to clean defaults when switching sections
            const defaultPaperSel = document.getElementById('paperSize');
            if (defaultPaperSel) {
                defaultPaperSel.querySelectorAll('option[data-temp-passport="1"]').forEach(o => o.remove());
            }
            if (defaultPaperSel && defaultPaperSel.options.length > 0) {
                const a4Opt = Array.from(defaultPaperSel.options).find(o => o.value.toUpperCase() === 'A4');
                defaultPaperSel.value = a4Opt ? a4Opt.value : defaultPaperSel.options[0].value;
            }
            const defaultOrientSel = document.getElementById('orientation');
            if (defaultOrientSel) {
                defaultOrientSel.value = (defaultPaperSel?.value || '').trim().toLowerCase() === '4x6' ? 'landscape' : 'portrait';
            }
            const copiesEl = document.getElementById('copies');
            if (copiesEl) copiesEl.value = '1';
            const pageRangeEl = document.getElementById('pageRange');
            if (pageRangeEl) pageRangeEl.value = 'all';
            const printSideSel = document.getElementById('printSide');
            if (printSideSel) printSideSel.value = 'single';
            const mixedColorToggleEl = document.getElementById('mixedColorToggle');
            if (mixedColorToggleEl) mixedColorToggleEl.checked = false;
            document.getElementById('mixedColorBox')?.classList.add('d-none');
            const colorPagesIn = document.getElementById('colorPagesInput');
            if (colorPagesIn) colorPagesIn.value = '';
            const mixSumEl = document.getElementById('mixedColorSummary');
            if (mixSumEl) {
                mixSumEl.textContent = '';
                mixSumEl.classList.add('d-none');
            }
            document.getElementById('mixedColorSplitWrap')?.classList.toggle('d-none', mode !== 'standard');
            if (typeof selectMode === 'function') selectMode('bw');

            const macroStudio = document.getElementById('macroPrintStudioCard');
            const editStudio = document.getElementById('editStudioCard');
            const pageRangeWrap = document.getElementById('pdfOnlyPageRange');
            const printSideEl = document.getElementById('printSide')?.closest('.col-12, .mb-3, .row > div');
            if (mode === 'macro_print') {
                standardCard?.classList.add('d-none');
                idCardStudio?.classList.add('d-none');
                editStudio?.classList.add('d-none');
                macroStudio?.classList.remove('d-none');
                if (pageRangeWrap) pageRangeWrap.classList.remove('d-none');
                if (printSideEl) printSideEl.classList.remove('d-none');
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
                if (typeof calculatePrice === 'function' && uploadedDocId) calculatePrice();
            } else if (mode === 'id_card') {
                macroStudio?.classList.add('d-none');
                standardCard?.classList.add('d-none');
                editStudio?.classList.add('d-none');
                idCardStudio?.classList.remove('d-none');
                if (pageRangeWrap) pageRangeWrap.classList.add('d-none');
                if (printSideEl) printSideEl.classList.add('d-none');
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
                if (typeof window.resetIdCardFlow === 'function') window.resetIdCardFlow();
            } else {
                macroStudio?.classList.add('d-none');
                idCardStudio?.classList.add('d-none');
                standardCard?.classList.remove('d-none');
                if (fileInputEl) {
                    fileInputEl.multiple = (mode === 'standard');
                    fileInputEl.setAttribute('accept', mode === 'passport_photo' ? '.jpg,.jpeg,.png,.webp,.heic,.heif' : '.pdf,.jpg,.jpeg,.png,.webp,.heic,.heif');
                }
                if (mode !== 'standard') {
                    window.uploadedDocs = [];
                }
                if (pageRangeWrap) pageRangeWrap.classList.toggle('d-none', mode === 'passport_photo');
                if (printSideEl) printSideEl.classList.toggle('d-none', mode === 'passport_photo');
                const passportGridRow = document.getElementById('passportGridControlsRow');
                if (passportGridRow) passportGridRow.classList.toggle('d-none', mode !== 'passport_photo');

                const passportSelect = document.getElementById('passportCount');
                if (mode === 'passport_photo') {
                    // Default crop ratio to Passport 3.5x4.5 (shop-configured mm)
                    if (typeof setAspectRatio === 'function') {
                        setAspectRatio({{ ($passportCfg['photo_width_mm'] ?? 35) / max(1, ($passportCfg['photo_height_mm'] ?? 45)) }});
                    }
                    if (passportSelect && passportSelect.options.length > 1) {
                        const twoOpt = Array.from(passportSelect.options).find(o => o.value === '2');
                        passportSelect.value = twoOpt ? '2' : passportSelect.options[1].value;
                        if (typeof onPassportCountChange === 'function') onPassportCountChange();
                    }
                } else if (passportSelect) {
                    passportSelect.value = '0';
                    const pn = document.getElementById('passportNameInput');
                    const pd = document.getElementById('passportDobInput');
                    if (pn) pn.value = '';
                    if (pd) pd.value = '';
                    if (typeof setAspectRatio === 'function') setAspectRatio(0);
                    if (typeof onPassportCountChange === 'function') onPassportCountChange();
                }
            }
        });
    });

    const frontStatusEl = document.getElementById('idCardFrontStatus');
    const backStatusEl = document.getElementById('idCardBackStatus');
    const recropFrontBtn = document.getElementById('idCardRecropFrontBtn');
    const recropBackBtn = document.getElementById('idCardRecropBackBtn');
    const cropBox = document.getElementById('idCardCropBox');
    const cropTitleEl = document.getElementById('idCardCropTitle');
    const cropRatioSel = document.getElementById('idCardCropRatio');
    const cropRotateBtn = document.getElementById('idCardRotateBtn');
    const cropCanvas = document.getElementById('idCardCropCanvas');
    const cropApplyBtn = document.getElementById('idCardCropApplyBtn');
    const cropSkipBtn = document.getElementById('idCardCropSkipBtn');

    const idCardState = {
        front: { img: null, rot: 0, file: null, cropNorm: null },
        back: { img: null, rot: 0, file: null, cropNorm: null },
        activeSide: null, // 'front' | 'back'
        draftNorm: null,
        interaction: null,
    };

    function clearSharedOrderAndSummary() {
        uploadedDocId = null;
        uploadedDocToken = null;
        window.uploadedDocs = [];
        if (fileInputEl) fileInputEl.value = '';
        originalImage = null;
        const upStatus = document.getElementById('uploadStatus');
        if (upStatus) upStatus.textContent = '';
        const docBox = document.getElementById('docPreviewBox');
        if (docBox) docBox.classList.add('d-none');
        const mList = document.getElementById('multiDocList');
        if (mList) {
            mList.classList.add('d-none');
            mList.innerHTML = '';
        }
        const errBox = document.getElementById('priceError');
        if (errBox) {
            errBox.textContent = '';
            errBox.classList.add('d-none');
        }
        const sSides = document.getElementById('summarySides');
        const sSheets = document.getElementById('summarySheets');
        const sExtras = document.getElementById('summaryExtras');
        const sTotal = document.getElementById('summaryTotal');
        if (sSides) sSides.textContent = '-';
        if (sSheets) sSheets.textContent = '-';
        if (sExtras) sExtras.textContent = '-';
        if (sTotal) sTotal.textContent = '₹0.00';
        const payBtn = document.getElementById('payNowBtn');
        if (payBtn) payBtn.disabled = true;
    }

    window.resetIdCardFlow = function () {
        clearSharedOrderAndSummary();
        idCardState.front = { img: null, rot: 0, file: null, cropNorm: null };
        idCardState.back = { img: null, rot: 0, file: null, cropNorm: null };
        idCardState.activeSide = null;
        idCardState.draftNorm = null;
        idCardState.interaction = null;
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

        const box = idCardState.draftNorm || makeDefaultIdCropNorm(cw, ch);
        idCardState.draftNorm = box;
        const rx = box.x * cw;
        const ry = box.y * ch;
        const rw = box.w * cw;
        const rh = box.h * ch;

        ctx.fillStyle = 'rgba(15, 23, 42, 0.48)';
        ctx.fillRect(0, 0, cw, ch);
        ctx.drawImage(base, box.x * base.width, box.y * base.height, box.w * base.width, box.h * base.height, rx, ry, rw, rh);

        ctx.strokeStyle = '#ffffff';
        ctx.lineWidth = 2;
        ctx.strokeRect(rx, ry, rw, rh);

        const hs = 10;
        ctx.fillStyle = '#0d6efd';
        [[rx, ry], [rx + rw, ry], [rx, ry + rh], [rx + rw, ry + rh]].forEach(([hx, hy]) => {
            ctx.fillRect(hx - hs / 2, hy - hs / 2, hs, hs);
            ctx.strokeRect(hx - hs / 2, hy - hs / 2, hs, hs);
        });
    }

    function openIdCropperFor(sideKey) {
        const slot = idCardState[sideKey];
        if (!slot?.img) return;
        idCardState.activeSide = sideKey;
        const base = getRotatedIdSideCanvas(sideKey);
        idCardState.draftNorm = slot.cropNorm ? { ...slot.cropNorm } : makeDefaultIdCropNorm(base.width, base.height);
        if (cropTitleEl) {
            cropTitleEl.innerHTML = `<i class="bi bi-crop me-1"></i>Crop ${sideKey === 'front' ? '1. Front Side' : '2. Back Side'}`;
        }
        cropBox?.classList.remove('d-none');
        drawIdCropCanvas();
        cropBox?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function exportCroppedIdFile(sideKey, fullImage = false) {
        const slot = idCardState[sideKey];
        if (!slot?.img) return null;
        const base = getRotatedIdSideCanvas(sideKey);
        const norm = (!fullImage && slot.cropNorm) ? slot.cropNorm : { x: 0, y: 0, w: 1, h: 1 };
        const sx = Math.max(0, Math.round(norm.x * base.width));
        const sy = Math.max(0, Math.round(norm.y * base.height));
        const sw = Math.max(10, Math.min(base.width - sx, Math.round(norm.w * base.width)));
        const sh = Math.max(10, Math.min(base.height - sy, Math.round(norm.h * base.height)));

        const out = document.createElement('canvas');
        out.width = sw;
        out.height = sh;
        out.getContext('2d').drawImage(base, sx, sy, sw, sh, 0, 0, sw, sh);

        return new Promise((resolve) => {
            out.toBlob((blob) => {
                resolve(new File([blob], `${sideKey}-id-card.jpg`, { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.94);
        });
    }

    async function refreshIdCardPreview() {
        if (!idCardState.front.file || !idCardState.back.file) return;
        if (idPreviewStatus) {
            idPreviewStatus.textContent = 'Generating horizontal A4 sheet & calculating price...';
        }
        const fd = new FormData();
        fd.append('shop_slug', shopSlug);
        fd.append('front_image', idCardState.front.file);
        fd.append('back_image', idCardState.back.file);
        try {
            const res = await fetch(`${API_BASE}/documents/upload-id-card`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (res.ok && data.success && data.data) {
                uploadedDocId = data.data.id;
                uploadedDocToken = data.data.upload_token || null;
                idPreviewImg.src = data.data.preview_url;
                idPreviewWrap.classList.remove('d-none');
                idPreviewStatus.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>A4 sheet ready for Pay &amp; Print!</span>';
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
                if (typeof calculatePrice === 'function') await calculatePrice();
            } else {
                idPreviewStatus.textContent = data.message || 'Could not generate preview.';
            }
        } catch (e) {
            idPreviewStatus.textContent = 'Network error generating preview.';
        }
    }

    async function handleIdSideUpload(sideKey, inputEl) {
        const raw = inputEl?.files?.[0];
        if (!raw) return;
        const statusTarget = sideKey === 'front' ? frontStatusEl : backStatusEl;
        if (statusTarget) statusTarget.textContent = 'Loading image...';

        let file;
        try {
            file = await window.normalizeUploadImageFile(raw);
        } catch (convErr) {
            if (statusTarget) statusTarget.innerHTML = `<span class="text-danger">${convErr.message || 'Invalid image.'}</span>`;
            return;
        }

        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                idCardState[sideKey] = { img, rot: 0, file: null, cropNorm: null };
                (sideKey === 'front' ? recropFrontBtn : recropBackBtn)?.classList.remove('d-none');
                if (statusTarget) statusTarget.innerHTML = '<span class="text-primary fw-semibold">Ready to crop below</span>';
                openIdCropperFor(sideKey);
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
        } else if (idCardState.draftNorm) {
            idCardState[sideKey].cropNorm = { ...idCardState.draftNorm };
        }
        idCardState[sideKey].file = await exportCroppedIdFile(sideKey, fullImage);
        cropBox?.classList.add('d-none');
        idCardState.activeSide = null;

        const statusTarget = sideKey === 'front' ? frontStatusEl : backStatusEl;
        if (statusTarget) {
            statusTarget.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>${fullImage ? 'Full image ready' : 'Cropped & ready'}</span>`;
        }

        if (idCardState.front.file && idCardState.back.file) {
            await refreshIdCardPreview();
        } else if (sideKey === 'front' && !idCardState.back.img && idPreviewStatus) {
            idPreviewStatus.innerHTML = '<span class="text-primary">Front cropped! Now upload <strong>2. Back Side</strong>.</span>';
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
            if (!idCardState.activeSide || !idCardState.draftNorm) return;
            cropCanvas.setPointerCapture(e.pointerId);
            const p = getCanvasNorm(e);
            const b = idCardState.draftNorm;
            const tol = 0.05;
            let mode = 'new';
            if (Math.abs(p.x - b.x) < tol && Math.abs(p.y - b.y) < tol) mode = 'nw';
            else if (Math.abs(p.x - (b.x + b.w)) < tol && Math.abs(p.y - b.y) < tol) mode = 'ne';
            else if (Math.abs(p.x - b.x) < tol && Math.abs(p.y - (b.y + b.h)) < tol) mode = 'sw';
            else if (Math.abs(p.x - (b.x + b.w)) < tol && Math.abs(p.y - (b.y + b.h)) < tol) mode = 'se';
            else if (p.x >= b.x && p.x <= b.x + b.w && p.y >= b.y && p.y <= b.y + b.h) mode = 'move';
            idCardState.interaction = { mode, startX: p.x, startY: p.y, orig: { ...b } };
        });

        cropCanvas.addEventListener('pointermove', (e) => {
            if (!idCardState.interaction) return;
            const p = getCanvasNorm(e);
            const it = idCardState.interaction;
            const o = it.orig;
            const minSz = 0.06;
            let b = { ...o };

            if (it.mode === 'move') {
                b.x = Math.max(0, Math.min(1 - o.w, o.x + (p.x - it.startX)));
                b.y = Math.max(0, Math.min(1 - o.h, o.y + (p.y - it.startY)));
            } else if (it.mode === 'new') {
                const x1 = Math.min(it.startX, p.x);
                const y1 = Math.min(it.startY, p.y);
                const x2 = Math.max(it.startX, p.x);
                const y2 = Math.max(it.startY, p.y);
                b = { x: x1, y: y1, w: Math.max(minSz, x2 - x1), h: Math.max(minSz, y2 - y1) };
                if (b.x + b.w > 1) b.x = 1 - b.w;
                if (b.y + b.h > 1) b.y = 1 - b.h;
            } else {
                let x1 = o.x, y1 = o.y, x2 = o.x + o.w, y2 = o.y + o.h;
                if (it.mode.includes('w')) x1 = Math.min(x2 - minSz, Math.max(0, p.x));
                if (it.mode.includes('e')) x2 = Math.max(x1 + minSz, Math.min(1, p.x));
                if (it.mode.includes('n')) y1 = Math.min(y2 - minSz, Math.max(0, p.y));
                if (it.mode.includes('s')) y2 = Math.max(y1 + minSz, Math.min(1, p.y));
                b = { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };
            }
            idCardState.draftNorm = b;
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
        idCardState.draftNorm = makeDefaultIdCropNorm(base.width, base.height);
        drawIdCropCanvas();
    });
    cropRotateBtn?.addEventListener('click', () => {
        if (!idCardState.activeSide) return;
        idCardState[idCardState.activeSide].rot = (idCardState[idCardState.activeSide].rot + 90) % 360;
        const base = getRotatedIdSideCanvas(idCardState.activeSide);
        idCardState.draftNorm = makeDefaultIdCropNorm(base.width, base.height);
        drawIdCropCanvas();
    });
    cropApplyBtn?.addEventListener('click', () => commitIdCrop(false));
    cropSkipBtn?.addEventListener('click', () => commitIdCrop(true));
    recropFrontBtn?.addEventListener('click', () => openIdCropperFor('front'));
    recropBackBtn?.addEventListener('click', () => openIdCropperFor('back'));

    frontInput?.addEventListener('change', () => handleIdSideUpload('front', frontInput));
    backInput?.addEventListener('change', () => handleIdSideUpload('back', backInput));

    function syncOrientationForPaperSize() {
        const paperEl = document.getElementById('paperSize');
        const orientEl = document.getElementById('orientation');
        if (!paperEl || !orientEl) return;
        const size = (paperEl.value || '').trim().toLowerCase();
        if (size === '4x6') {
            orientEl.value = 'landscape';
        }
    }

    syncOrientationForPaperSize();

    document.getElementById('paperSize')?.addEventListener('change', () => {
        syncOrientationForPaperSize();
        if (typeof drawStudioPreview === 'function') drawStudioPreview();
    });
    document.getElementById('orientation')?.addEventListener('change', () => {
        if (typeof drawStudioPreview === 'function') drawStudioPreview();
    });
})();

// Isolated Macro Print Module (Multi-Photo Auto A4 Page Packing)
(function () {
    const inputEl = document.getElementById('macroPrintImagesInput');
    const perPageEl = document.getElementById('macroPerPageSelect');
    const thumbsRow = document.getElementById('macroThumbsRow');
    const estimateBadge = document.getElementById('macroPageEstimateBadge');
    const clearBtn = document.getElementById('macroClearBtn');
    const generateBtn = document.getElementById('macroGenerateBtn');
    const previewLink = document.getElementById('macroPdfPreviewLink');
    const statusEl = document.getElementById('macroPrintStatus');

    if (!inputEl) return;

    let selectedFiles = [];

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
            selectedFiles.forEach((file, idx) => {
                const wrap = document.createElement('div');
                wrap.className = 'position-relative border rounded overflow-hidden bg-light';
                wrap.style.cssText = 'width:64px;height:64px;';
                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.alt = file.name;
                img.style.cssText = 'width:100%;height:100%;object-fit:cover;';
                img.onload = () => URL.revokeObjectURL(img.src);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 p-0 d-flex align-items-center justify-content-center macro-remove-thumb-btn';
                removeBtn.style.cssText = 'width:18px;height:18px;line-height:1;font-size:11px;border-radius:0 0 0 6px;';
                removeBtn.setAttribute('aria-label', 'Remove photo');
                removeBtn.title = 'Remove photo';
                removeBtn.innerHTML = '<i class="bi bi-x"></i>';
                removeBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    selectedFiles.splice(idx, 1);
                    renderSelectedState();
                    if (selectedFiles.length > 0) {
                        await buildAndUploadMacroPdf();
                    } else {
                        uploadedDocId = null;
                        uploadedDocToken = null;
                        previewLink?.classList.add('d-none');
                        if (statusEl) statusEl.textContent = '';
                    }
                });

                const pageTag = document.createElement('span');
                pageTag.className = 'badge bg-dark bg-opacity-75 position-absolute bottom-0 start-0';
                pageTag.style.fontSize = '9px';
                pageTag.textContent = `P${Math.floor(idx / perPage) + 1}`;
                wrap.appendChild(img);
                wrap.appendChild(removeBtn);
                wrap.appendChild(pageTag);
                thumbsRow.appendChild(wrap);
            });
        }
        clearBtn?.classList.toggle('d-none', count === 0);
        generateBtn?.classList.toggle('d-none', count === 0);
    }

    async function buildAndUploadMacroPdf() {
        if (selectedFiles.length === 0) return;
        const perPage = parseInt(perPageEl?.value || '4', 10) || 4;
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-primary">Preparing A4 pages &amp; calculating price...</span>';
        }
        previewLink?.classList.add('d-none');

        const fd = new FormData();
        fd.append('shop_slug', shopSlug);
        fd.append('per_page', String(perPage));

        try {
            for (const f of selectedFiles) {
                const normalized = await window.normalizeUploadImageFile(f);
                fd.append('images[]', normalized);
            }
            const res = await fetch(`${API_BASE}/documents/upload-macro-print`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (res.ok && data.success && data.data) {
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
                if (typeof calculatePrice === 'function') await calculatePrice();
            } else if (statusEl) {
                statusEl.innerHTML = `<span class="text-danger">${data.message || 'Could not generate Macro Print PDF.'}</span>`;
            }
        } catch (err) {
            if (statusEl) {
                statusEl.innerHTML = `<span class="text-danger">${err?.message || 'Network error generating Macro Print PDF.'}</span>`;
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
            const scale = Math.min(2.2, Math.max(1.4, 1400 / Math.max(1, baseVp.width)));
            const vp = page.getViewport({ scale });

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(vp.width));
            canvas.height = Math.max(1, Math.round(vp.height));
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            await page.render({ canvasContext: ctx, viewport: vp }).promise;

            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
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
        try {
            for (const f of picked) {
                if (selectedFiles.length >= maxMacroItems) break;
                const isPdf = (f.type || '').toLowerCase() === 'application/pdf' || /\.pdf$/i.test(f.name || '');
                if (isPdf) {
                    const remaining = maxMacroItems - selectedFiles.length;
                    const pageImgs = await extractPdfPagesAsImages(f, remaining);
                    selectedFiles = selectedFiles.concat(pageImgs).slice(0, maxMacroItems);
                } else {
                    selectedFiles.push(f);
                }
            }
        } catch (err) {
            if (statusEl) {
                statusEl.innerHTML = `<span class="text-danger">${err?.message || 'Could not read selected PDF/image.'}</span>`;
            }
        }

        renderSelectedState();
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

    generateBtn?.addEventListener('click', buildAndUploadMacroPdf);

    clearBtn?.addEventListener('click', () => {
        selectedFiles = [];
        inputEl.value = '';
        previewLink?.classList.add('d-none');
        if (statusEl) statusEl.textContent = '';
        renderSelectedState();
    });
})();
</script>
</body>
</html>
