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
    @php
        $shopAddress = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $shop->address ?: null,
            'addressLocality' => $shop->city ?: null,
            'addressRegion' => $shop->state ?: null,
            'postalCode' => $shop->pin_code ?: null,
            'addressCountry' => 'IN',
        ]);
        $localBusinessSchema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $shop->name,
            'description' => $shopDesc,
            'url' => route('customer.portal', $shop->slug),
            'telephone' => $shop->mobile ?: null,
            'priceRange' => '₹',
            'address' => count($shopAddress) > 2 ? $shopAddress : null,
        ]);
    @endphp
    <script type="application/ld+json">
    {!! json_encode($localBusinessSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    <link rel="icon" href="{{ !empty($brandFaviconUrl) ? $brandFaviconUrl : asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/customer-portal.css') }}?v={{ filemtime(public_path('css/customer-portal.css')) }}">
</head>
<body>

<header class="cool-topbar">
    <div class="container" style="max-width: 590px;">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="d-flex align-items-center gap-3">
                <span class="shop-avatar"><i class="bi bi-printer-fill"></i></span>
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="small fw-bold" style="color: #fed7aa;">{{ $brandName ?? "EazyPrynt" }} Express</span>
                        <span class="badge bg-white text-dark rounded-pill d-inline-flex align-items-center gap-1 px-2" style="font-size: 0.68rem;">
                            <span class="ready-dot"></span> Ready
                        </span>
                    </div>
                    <h4 class="fw-bold mb-0">{{ $shop->name }}</h4>
                    <div class="small opacity-75"><i class="bi bi-geo-alt-fill me-1"></i>{{ $shop->city }}, {{ $shop->state }}</div>
                </div>
            </div>
            @php $modeUploadLimitsMb = $modeUploadLimitsMb ?? \App\Models\SystemSetting::getAllMaxUploadLimits(); @endphp
            <span class="glass-pill flex-shrink-0" id="portalMaxUploadBadge">
                <i class="bi bi-shield-check me-1"></i>Max {{ $modeUploadLimitsMb['standard'] ?? 25 }}MB
            </span>
        </div>
        <div class="step-strip">
            <span class="step-chip is-active" id="portalStep1"><span class="step-num">1</span><span>Upload File</span></span>
            <span class="step-chip" id="portalStep2"><span class="step-num">2</span><span>Customize</span></span>
            <span class="step-chip" id="portalStep3"><span class="step-num">3</span><span>Pay &amp; Print</span></span>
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
                <label class="form-label small fw-semibold">Select Photos or PDF (PDF, JPG, JFIF, PNG, WEBP, HEIC)</label>
                <input type="file" id="macroPrintImagesInput" class="form-control form-control-sm" multiple accept=".pdf,.jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif">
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
        <div id="macroPdfPreviewWrap" class="d-none border rounded-3 p-3 bg-light mb-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="small fw-semibold text-success" id="macroPdfPreviewTitle">
                    <i class="bi bi-file-earmark-pdf-fill me-1"></i>Generated A4 PDF Preview
                </span>
                <span class="badge bg-white text-muted border" style="font-size: 0.7rem;">Exact print layout</span>
            </div>
            <div id="macroPdfPreviewPages" class="d-flex flex-wrap justify-content-center gap-2" style="max-height: 360px; overflow-y: auto;"></div>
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
        <p class="small text-muted mb-3">1. Upload <strong>Front Side</strong> to create a single-side A4 sheet at top center. Optionally upload <strong>Back Side</strong> to place both together.</p>
        <div class="row g-2 mb-2">
            <div class="col-12 col-sm-6">
                <label class="form-label small fw-semibold d-flex justify-content-between align-items-center">
                    <span>1. Front Side</span>
                    <button type="button" id="idCardRecropFrontBtn" class="btn btn-outline-primary btn-sm py-0 px-2 d-none" style="font-size: 0.7rem;">
                        <i class="bi bi-crop me-1"></i>Crop Front
                    </button>
                </label>
                <input type="file" id="idCardFrontInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif">
                <div id="idCardFrontStatus" class="small text-muted mt-1"></div>
            </div>
            <div class="col-12 col-sm-6">
                <label class="form-label small fw-semibold d-flex justify-content-between align-items-center">
                    <span>2. Back Side <span class="text-muted fw-normal">(Optional)</span></span>
                    <button type="button" id="idCardRecropBackBtn" class="btn btn-outline-primary btn-sm py-0 px-2 d-none" style="font-size: 0.7rem;">
                        <i class="bi bi-crop me-1"></i>Crop Back
                    </button>
                </label>
                <input type="file" id="idCardBackInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif">
                <div id="idCardBackStatus" class="small text-muted mt-1"></div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 p-2 rounded-3 bg-light border">
            <span class="small fw-semibold text-dark"><i class="bi bi-layout-split me-1 text-primary"></i>Card Arrangement</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="ID Card Arrangement">
                <input type="radio" class="btn-check" name="idCardLayout" id="idCardLayoutHorizontal" value="horizontal" checked>
                <label class="btn btn-outline-primary fw-semibold" for="idCardLayoutHorizontal"><i class="bi bi-distribute-horizontal me-1"></i>Horizontal</label>
                <input type="radio" class="btn-check" name="idCardLayout" id="idCardLayoutVertical" value="vertical">
                <label class="btn btn-outline-primary fw-semibold" for="idCardLayoutVertical"><i class="bi bi-distribute-vertical me-1"></i>Vertical</label>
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
                    <button type="button" id="idCardAutoDetectBtn" class="btn btn-outline-primary btn-sm py-1 px-2" style="font-size: 0.74rem;">
                        <i class="bi bi-magic me-1"></i>Auto Detect
                    </button>
                    <button type="button" id="idCardRotateBtn" class="btn btn-outline-secondary btn-sm py-1 px-2" style="font-size: 0.74rem;">
                        <i class="bi bi-arrow-clockwise me-1"></i>Rotate
                    </button>
                </div>
            </div>
            <div id="idCardDetectStatus" class="small text-muted mb-2 d-none" style="font-size: 0.72rem;"></div>
            <div class="text-center bg-white border rounded p-2 mb-2">
                <canvas id="idCardCropCanvas" class="img-fluid rounded" style="max-height: 300px; touch-action: none; cursor: crosshair;"></canvas>
                <div class="text-muted mt-1" id="idCardCropHint" style="font-size: 0.72rem;">Drag the 4 corner dots to align with card edges, or drag inside to move.</div>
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
            <div class="small fw-semibold text-success mb-1" id="idCardPreviewTitle"><i class="bi bi-check-circle me-1"></i>A4 Sheet Preview</div>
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
            <span class="small text-muted">PDF, JPG, JFIF, PNG, WEBP, HEIC</span>
        </div>

        <label for="docFile" class="upload-zone d-block mb-0" id="standardDropZone">
            <div class="upload-pulse-ring"><i class="bi bi-cloud-arrow-up-fill"></i></div>
            <div class="fw-bold text-dark fs-6 mb-1" id="uploadZoneHeadline">Tap or Drag &amp; Drop Files Here</div>
            <div class="small text-muted mb-2">Upload 1 or multiple PDFs &amp; Photos at once</div>
            <div class="d-flex flex-wrap justify-content-center gap-1 mb-2">
                <span class="fmt-pill">PDF</span>
                <span class="fmt-pill">JPG</span>
                <span class="fmt-pill">PNG</span>
                <span class="fmt-pill">WEBP</span>
                <span class="fmt-pill">JFIF</span>
                <span class="fmt-pill">HEIC</span>
            </div>
            <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-lock-fill text-success me-1"></i>Private &amp; automatically deleted after printing</div>
            <input type="file" id="docFile" class="d-none" multiple accept=".pdf,.jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif">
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
        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill studio-badge-pill">
                    <i class="bi bi-stars me-1"></i>Studio
                </span>
                <h6 class="fw-bold mb-0" style="color: var(--brand-primary-blue);">Photo &amp; Passport Sheet Studio</h6>
            </div>
            <button type="button" class="btn studio-reset-btn" onclick="resetStudio()">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
            </button>
        </div>
        <p class="small text-muted mb-3">AI background change, precision crop, lighting &amp; A4 passport sheet layout.</p>

        <div class="studio-canvas-wrap mb-3">
            <canvas id="studioCanvas" style="touch-action: none;"></canvas>
            <div id="cropDimBadge" class="badge bg-dark bg-opacity-75 position-absolute bottom-0 end-0 m-3 d-none" style="font-size: 0.72rem;"></div>
        </div>

        <div id="cropControlsBar" class="studio-glass-subcard p-3 mb-3 d-none">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="small fw-semibold text-muted"><i class="bi bi-aspect-ratio me-1 text-primary"></i>Ratio:</span>
                    <select id="cropAspectSelect" class="form-select form-select-sm rounded-pill" style="width: auto;" onchange="onCropAspectChange()">
                        <option value="free" selected>Free Crop</option>
                        <option value="passport">Passport ({{ (float) ($passportCfg['photo_width_mm'] ?? 35) }}×{{ (float) ($passportCfg['photo_height_mm'] ?? 45) }}mm)</option>
                        <option value="square">Square (1:1)</option>
                        <option value="photo46">Photo (4×6)</option>
                    </select>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="cancelManualCrop()">Cancel</button>
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold" onclick="applyManualCrop()">
                        <i class="bi bi-check-lg me-1"></i> Apply Crop
                    </button>
                </div>
            </div>
            <div class="text-muted mt-2" style="font-size: 0.72rem;">Drag corners/edges to resize or drag inside to reposition.</div>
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

        <div id="passportBgToolRow" class="mb-2 studio-glass-subcard overflow-hidden">
            <button type="button" id="passportBgToggleBtn" class="btn w-100 d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 px-3 border-0 bg-transparent text-start" aria-expanded="false" aria-controls="passportBgCollapseBody" onclick="toggleStudioAccordion('passportBg')">
                <span class="d-flex align-items-center gap-2">
                    <span class="studio-adj-icon" style="background: rgba(25, 118, 255, 0.12); color: var(--brand-primary-blue);">
                        <i class="bi bi-person-bounding-box"></i>
                    </span>
                    <span class="small fw-bold" style="color: #0f172a;">AI Photo Background</span>
                </span>
                <span class="d-inline-flex align-items-center gap-2">
                    <span id="passportBgStatus" class="studio-status-pill">Original</span>
                    <i id="passportBgChevron" class="bi bi-chevron-down text-muted small" style="transition: transform 0.2s ease;"></i>
                </span>
            </button>
            <div id="passportBgCollapseBody" class="px-3 pb-3 pt-1 d-none">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" class="btn btn-dark btn-sm rounded-pill px-3 passport-bg-btn active d-inline-flex align-items-center gap-1" data-bg="" onclick="applyPassportBg('')">
                        <i class="bi bi-image"></i>
                        <span>Original</span>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-2 passport-bg-btn" data-bg="#ffffff" onclick="applyPassportBg('#ffffff')">
                        <span class="passport-swatch-dot" style="background:#ffffff;"></span>
                        <span>White</span>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-2 passport-bg-btn" data-bg="#1d6fd6" onclick="applyPassportBg('#1d6fd6')">
                        <span class="passport-swatch-dot" style="background:#1d6fd6;"></span>
                        <span>Passport Blue</span>
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-2 passport-bg-btn" data-bg="#60a5fa" onclick="applyPassportBg('#60a5fa')">
                        <span class="passport-swatch-dot" style="background:#60a5fa;"></span>
                        <span>Light Blue</span>
                    </button>
                    <label class="btn btn-outline-secondary btn-sm rounded-pill mb-0 d-inline-flex align-items-center gap-2 passport-custom-pill" title="Custom Background Color">
                        <span class="passport-color-ring">
                            <input type="color" id="passportBgCustomColor" value="#1d6fd6" onchange="applyPassportBg(this.value)">
                        </span>
                        <span>Custom</span>
                    </label>
                </div>
            </div>
        </div>

        <div id="lightingClarityToolRow" class="mb-3 studio-glass-subcard overflow-hidden">
            <button type="button" id="lightingClarityToggleBtn" class="btn w-100 d-flex align-items-center justify-content-between gap-2 p-2 px-3 border-0 bg-transparent text-start" aria-expanded="false" aria-controls="lightingClarityCollapseBody" onclick="toggleStudioAccordion('lightingClarity')">
                <span class="d-flex align-items-center gap-2">
                    <span class="studio-adj-icon" style="background: rgba(255, 106, 0, 0.12); color: var(--brand-primary-orange);">
                        <i class="bi bi-sliders2"></i>
                    </span>
                    <span class="small fw-bold" style="color: #0f172a;">Lighting &amp; Clarity</span>
                </span>
                <span class="d-inline-flex align-items-center gap-2">
                    <span class="studio-status-pill" id="lightingSummaryPill">Adjust</span>
                    <i id="lightingClarityChevron" class="bi bi-chevron-down text-muted small" style="transition: transform 0.2s ease;"></i>
                </span>
            </button>
            <div id="lightingClarityCollapseBody" class="px-3 pb-3 pt-1 d-none">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <div class="studio-adjust-tile">
                            <label class="form-label mb-2 d-flex align-items-center justify-content-between" style="font-size: 0.76rem;">
                                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-dark">
                                    <i class="bi bi-brightness-high-fill" style="color: var(--brand-primary-orange);"></i>
                                    Brightness
                                </span>
                                <span id="brightnessVal" class="studio-adj-val is-warm">100%</span>
                            </label>
                            <input type="range" id="studioBrightness" class="studio-range is-brightness mb-0" min="70" max="140" value="100" oninput="onAdjustmentChange()">
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <div class="studio-adjust-tile">
                            <label class="form-label mb-2 d-flex align-items-center justify-content-between" style="font-size: 0.76rem;">
                                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-dark">
                                    <i class="bi bi-circle-half" style="color: var(--brand-blue);"></i>
                                    Contrast
                                </span>
                                <span id="contrastVal" class="studio-adj-val">100%</span>
                            </label>
                            <input type="range" id="studioContrast" class="studio-range is-contrast mb-0" min="75" max="140" value="100" oninput="onAdjustmentChange()">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3 align-items-end p-3 studio-glass-subcard mx-0 d-none" id="passportGridControlsRow">
            <div class="col-12 col-sm-8">
                <label for="passportCount" class="form-label mb-1 fw-bold d-flex align-items-center gap-1" style="font-size: 0.76rem; color: #0f172a;">
                    <i class="bi bi-grid-3x3-gap-fill text-primary"></i>
                    <span>Photos Per Sheet</span>
                </label>
                <select id="passportCount" class="form-select form-select-sm rounded-3" onchange="onPassportCountChange()">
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
            <div class="col-12 col-sm-4">
                <div class="form-check form-switch d-flex align-items-center justify-content-between justify-content-sm-end gap-2 bg-white border rounded-3 px-2" style="height: 33px; border-color: var(--slate-200) !important;">
                    <label class="form-check-label fw-semibold text-dark" for="passportCutBorder" style="font-size: 0.73rem;">Cut Border</label>
                    <input class="form-check-input m-0" type="checkbox" id="passportCutBorder" checked onchange="drawStudioPreview()">
                </div>
            </div>
            <div class="col-12 mt-2 pt-2 border-top" style="border-color: rgba(25, 118, 255, 0.14) !important;">
                <div class="row g-2">
                    <div class="col-sm-6">
                        <input type="text" id="passportNameInput" maxlength="40" class="form-control form-control-sm rounded-3" placeholder="Name on Photo (Optional)" oninput="drawStudioPreview()">
                    </div>
                    <div class="col-sm-6">
                        <input type="text" id="passportDobInput" maxlength="25" class="form-control form-control-sm rounded-3" placeholder="DOB e.g. 15-08-2002 (Optional)" oninput="drawStudioPreview()">
                    </div>
                </div>
                <div class="text-muted mt-1" style="font-size: 0.7rem;">Add Name, DOB, or both to print in a clean white strip at the bottom of each photo.</div>
            </div>
        </div>

        <button type="button" id="applyEditBtn" class="btn studio-apply-btn w-100" onclick="saveEditedImage()">
            <i class="bi bi-check2-circle me-1"></i> Use This Edited Image for Print
        </button>
        <div id="studioStatus" class="small mt-2"></div>
    </div>

    <!-- Step 2: Print Mode (Only B&W or Color) & Simple Options -->
    @php
        $allowSingle = (bool) ($shop->settings?->allow_single_side ?? true);
        $allowDouble = (bool) ($shop->settings?->allow_double_side ?? true);
        $allowOverride = (bool) ($shop->settings?->allow_customer_duplex_override ?? true);
        $duplexOk = $allowDouble && (($duplexAvailability ?? 'unavailable') !== 'unavailable');
        $effectiveAllowSingle = $allowSingle || !$duplexOk;

        $activeRulesList = ($rules ?? collect());
        $hasBwCapablePrinter = $printers->isEmpty() || $printers->contains(fn ($p) => (bool) ($p->capabilities?->supports_bw ?? true));
        $hasBwRule = $activeRulesList->contains(fn ($r) => in_array(strtolower((string) $r->print_mode), ['bw', 'grayscale'], true));
        $hasColorRule = $activeRulesList->contains(fn ($r) => strtolower((string) $r->print_mode) === 'color');

        $defaultPrintMode = (!$hasBwCapablePrinter || (!$hasBwRule && $hasColorRule)) ? 'color' : 'bw';
        $defaultPrintSide = $effectiveAllowSingle ? 'single' : 'double';

        $matchingRule = $activeRulesList->first(function ($r) use ($defaultPrintMode, $defaultPrintSide) {
            return strtoupper((string) $r->paper_size) === 'A4'
                && strtolower((string) $r->print_mode) === $defaultPrintMode
                && strtolower((string) $r->print_side) === $defaultPrintSide;
        })
            ?? $activeRulesList->first(fn ($r) => strtolower((string) $r->print_mode) === $defaultPrintMode && strtolower((string) $r->print_side) === $defaultPrintSide)
            ?? $activeRulesList->first(fn ($r) => strtolower((string) $r->print_mode) === $defaultPrintMode)
            ?? $activeRulesList->first();
        $defaultPaperSize = $matchingRule ? (string) $matchingRule->paper_size : 'A4';
    @endphp
    <div class="md-card">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge rounded-pill bg-primary">2</span>
            <h6 class="fw-bold mb-0">Choose Print Mode</h6>
        </div>

        <input type="hidden" id="printMode" value="{{ $defaultPrintMode }}">
        <div class="row g-2 mb-3">
            <div class="col-6">
                <button type="button" class="mode-btn {{ $defaultPrintMode === 'bw' ? 'active' : '' }}" data-mode="bw" onclick="selectMode('bw')">
                    <i class="bi bi-file-earmark-text fs-4 d-block mb-1 text-dark"></i>
                    <div class="fw-bold small">Black &amp; White</div>
                </button>
            </div>
            <div class="col-6">
                <button type="button" class="mode-btn {{ $defaultPrintMode === 'color' ? 'active' : '' }}" data-mode="color" onclick="selectMode('color')">
                    <i class="bi bi-palette-fill fs-4 d-block mb-1 text-primary"></i>
                    <div class="fw-bold small">Color</div>
                </button>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Print Sides</label>
                <select id="printSide" class="form-select config-input" onchange="onPrintSideChange()">
                    @if($effectiveAllowSingle)
                        <option value="single" @selected($defaultPrintSide === 'single')>Single Side – Print on one side</option>
                    @endif
                    <option value="double" @disabled(!$duplexOk) @selected($defaultPrintSide === 'double')>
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
                        <option value="{{ $sizeKey }}" @selected($defaultPaperSize === $sizeKey)>{{ $sizeLabel }}</option>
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
            <div id="printerOfflineWarning" class="alert alert-warning small d-none mb-2"></div>
            <div id="priceError" class="alert alert-danger small d-none"></div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Selected Pages &times; Copies</span>
                <span id="summarySides">-</span>
            </div>
            <div id="bulkRateHint" class="small mb-2 d-none"></div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Physical Sheets</span>
                <span id="summarySheets">-</span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-2">
                <span>Discount / Tax</span>
                <span id="summaryExtras">-</span>
            </div>
            <hr class="my-2">
            <div class="total-highlight-box d-flex justify-content-between align-items-center mb-3">
                <div>
                    <div class="fw-bold text-dark">Payment Amount</div>
                    <div class="text-muted" style="font-size: 0.72rem;">Instant shop counter pickup &bull; 0% customer fee</div>
                </div>
                <span class="fw-bold fs-3" id="summaryTotal">₹0.00</span>
            </div>
            <button type="button" id="payNowBtn" class="btn btn-pay w-100" disabled>
                <i class="bi bi-lock-fill me-1"></i> Pay &amp; Print Now
            </button>
            <div class="text-center text-muted mt-2" style="font-size: 0.72rem;">
                <i class="bi bi-shield-lock-fill text-success me-1"></i>100% secure checkout &bull; Documents auto-deleted after print
            </div>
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

<script>
const ID_CARD_MODULE_URL = @json(asset('js/customer-portal-id-card.js') . '?v=' . filemtime(public_path('js/customer-portal-id-card.js')));
const MACRO_PRINT_MODULE_URL = @json(asset('js/customer-portal-macro.js') . '?v=' . filemtime(public_path('js/customer-portal-macro.js')));
const _portalModulePromises = {};
function ensurePortalModuleLoaded(url, flag) {
    if (window[flag]) return Promise.resolve();
    if (_portalModulePromises[url]) return _portalModulePromises[url];
    _portalModulePromises[url] = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = url;
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            delete _portalModulePromises[url];
            reject(new Error('Could not load print mode script. Please refresh and try again.'));
        };
        document.head.appendChild(s);
    });
    return _portalModulePromises[url];
}
const _paymentSdkPromises = {};
function ensurePaymentSdkLoaded(gateway) {
    const key = gateway === 'cashfree' ? 'cashfree' : 'razorpay';
    if (key === 'cashfree' && typeof window.Cashfree === 'function') {
        return Promise.resolve();
    }
    if (key === 'razorpay' && typeof window.Razorpay === 'function') {
        return Promise.resolve();
    }
    if (_paymentSdkPromises[key]) {
        return _paymentSdkPromises[key];
    }
    const src = key === 'cashfree'
        ? 'https://sdk.cashfree.com/js/v3/cashfree.js'
        : 'https://checkout.razorpay.com/v1/checkout.js';
    _paymentSdkPromises[key] = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            delete _paymentSdkPromises[key];
            reject(new Error(`Could not load ${key === 'cashfree' ? 'Cashfree' : 'Razorpay'} checkout SDK. Please check your internet connection.`));
        };
        document.head.appendChild(s);
    });
    return _paymentSdkPromises[key];
}
const shopSlug = @json($shop->slug);
const API_BASE = @json(url('/api/v1'));
const DEFAULT_SHOP_PRINT_MODE = @json($defaultPrintMode);
const DEFAULT_SHOP_PAPER_SIZE = @json($defaultPaperSize);
const DEFAULT_SHOP_PRINT_SIDE = @json($defaultPrintSide);
const MODE_UPLOAD_LIMITS_MB = @json($modeUploadLimitsMb);

function getActiveUploadLimitMb(mode) {
    const m = String(mode || window.activeTopPrintMode || 'standard').toLowerCase();
    if (m === 'passport_photo' || m === 'passport') return Number(MODE_UPLOAD_LIMITS_MB.passport || 25);
    if (m === 'macro_print' || m === 'macro') return Number(MODE_UPLOAD_LIMITS_MB.macro || 10);
    if (m === 'id_card' || m === 'id-card') return Number(MODE_UPLOAD_LIMITS_MB.id_card || 10);
    return Number(MODE_UPLOAD_LIMITS_MB.standard || 25);
}

function updatePortalUploadLimitBadge(mode) {
    const badge = document.getElementById('portalMaxUploadBadge');
    if (!badge) return;
    const mb = getActiveUploadLimitMb(mode);
    badge.innerHTML = `<i class="bi bi-shield-check me-1"></i>Max ${mb}MB`;
}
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
let rmbgInitPromise = null;
let rmbgActiveStatusEl = null;
let rmbgActiveBackend = 'wasm';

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

function selectMode(mode, skipCalc = false) {
    document.getElementById('printMode').value = mode;
    document.querySelectorAll('.mode-btn[data-mode]').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.mode === mode);
    });
    if (!skipCalc) {
        calculatePrice();
    }
}

function resetStandardPageAndColorFilters() {
    const pageRangeEl = document.getElementById('pageRange');
    if (pageRangeEl) pageRangeEl.value = 'all';
    const mixedToggle = document.getElementById('mixedColorToggle');
    if (mixedToggle) mixedToggle.checked = false;
    document.getElementById('mixedColorBox')?.classList.add('d-none');
    const colorPagesEl = document.getElementById('colorPagesInput');
    if (colorPagesEl) colorPagesEl.value = '';
    const mixSumEl = document.getElementById('mixedColorSummary');
    if (mixSumEl) {
        mixSumEl.textContent = '';
        mixSumEl.classList.add('d-none');
    }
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

async function loadRmbgModelAndProcessor(forceWasm = false) {
    if (!rmbgModuleCache) {
        if (rmbgActiveStatusEl) {
            rmbgActiveStatusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Loading AI background engine...</span>';
        }
        rmbgModuleCache = await import('https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.4.0/+esm');
        rmbgModuleCache.env.allowLocalModels = false;
    }

    const { AutoModel, AutoProcessor } = rmbgModuleCache;
    const useWebGpu = !forceWasm && typeof navigator !== 'undefined' && !!navigator.gpu;
    const targetDevice = useWebGpu ? 'webgpu' : 'wasm';
    const targetDtype = useWebGpu ? 'fp16' : 'q8';

    const progressMap = new Map();
    const buildModelPromise = (device, dtype) => AutoModel.from_pretrained('briaai/RMBG-1.4', {
        config: { model_type: 'custom' },
        device,
        dtype,
        progress_callback: (info) => {
            if (!rmbgActiveStatusEl || !info) return;
            if (info.status === 'progress' && typeof info.progress === 'number') {
                progressMap.set(info.file || 'model', info.progress);
                const vals = Array.from(progressMap.values());
                const avgPct = Math.min(99, Math.round(vals.reduce((a, b) => a + b, 0) / Math.max(1, vals.length)));
                rmbgActiveStatusEl.innerHTML = `<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Downloading AI model (${avgPct}%)...</span>`;
            }
        },
    });

    const processorPromise = rmbgProcessorCache
        ? Promise.resolve(rmbgProcessorCache)
        : AutoProcessor.from_pretrained('briaai/RMBG-1.4', {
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
                size: { width: 640, height: 640 },
            },
        });

    let model;
    let processor;
    try {
        [model, processor] = await Promise.all([
            buildModelPromise(targetDevice, targetDtype),
            processorPromise,
        ]);
        rmbgActiveBackend = targetDevice;
    } catch (gpuErr) {
        if (!useWebGpu) {
            throw gpuErr;
        }
        progressMap.clear();
        [model, processor] = await Promise.all([
            buildModelPromise('wasm', 'q8'),
            processorPromise,
        ]);
        rmbgActiveBackend = 'wasm';
    }

    rmbgModelCache = model;
    rmbgProcessorCache = processor;
}

function ensureRmbgEngineReady(statusEl = null) {
    if (statusEl) {
        rmbgActiveStatusEl = statusEl;
    }
    if (rmbgModelCache && rmbgProcessorCache && rmbgModuleCache) {
        return Promise.resolve();
    }
    if (!rmbgInitPromise) {
        rmbgInitPromise = loadRmbgModelAndProcessor(false).catch((err) => {
            rmbgInitPromise = null;
            throw err;
        });
    }
    return rmbgInitPromise;
}

function preloadPassportBgEngine() {
    if (rmbgModelCache || rmbgInitPromise) return;
    ensureRmbgEngineReady(null).catch(() => {
        // Silent background warmup; on-demand click handles fallback cleanly
    });
}

async function computeForegroundViaRmbg14(rawCanvas, statusEl) {
    await ensureRmbgEngineReady(statusEl);
    rmbgActiveStatusEl = statusEl;

    const { RawImage } = rmbgModuleCache;

    if (statusEl) {
        const accelLabel = rmbgActiveBackend === 'webgpu' ? 'GPU Fast' : 'AI';
        statusEl.innerHTML = `<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Cutting out portrait (${accelLabel})...</span>`;
    }

    // Feed capped 640px canvas to processor for 2.5x faster inference, then apply alpha onto full-resolution original canvas
    const maxDim = 640;
    const scale = Math.min(1, maxDim / Math.max(rawCanvas.width, rawCanvas.height));
    const inCanvas = document.createElement('canvas');
    inCanvas.width = Math.max(1, Math.round(rawCanvas.width * scale));
    inCanvas.height = Math.max(1, Math.round(rawCanvas.height * scale));
    inCanvas.getContext('2d').drawImage(rawCanvas, 0, 0, inCanvas.width, inCanvas.height);

    const rawImg = RawImage.fromCanvas(inCanvas);
    const { pixel_values } = await rmbgProcessorCache(rawImg);

    let output;
    try {
        ({ output } = await rmbgModelCache({ input: pixel_values }));
    } catch (inferErr) {
        if (rmbgActiveBackend === 'webgpu') {
            rmbgModelCache = null;
            rmbgInitPromise = loadRmbgModelAndProcessor(true);
            await rmbgInitPromise;
            ({ output } = await rmbgModelCache({ input: pixel_values }));
        } else {
            throw inferErr;
        }
    }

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
    window.showPortalLoader?.('Please Wait...', 'Removing background & preparing your photo...');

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
    } finally {
        window.hidePortalLoader?.();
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
    const selOptPaper = sel?.selectedOptions?.[0]?.dataset?.paper || '';
    const paperSelVal = (selOptPaper || document.getElementById('paperSize')?.value || 'A4').trim().toUpperCase();
    const is4x6 = paperSelVal === '4X6';
    const isA3 = paperSelVal === 'A3';
    let mmW = is4x6 ? 101.6 : (isA3 ? 297 : 210);
    let mmH = is4x6 ? 152.4 : (isA3 ? 420 : 297);
    if (isLandscape && mmW < mmH) {
        [mmW, mmH] = [mmH, mmW];
    }
    const pxPerMm = is4x6 ? (1000 / Math.min(mmW, mmH)) : (1240 / Math.min(mmW, mmH));
    const A4_W = Math.round(mmW * pxPerMm);
    const A4_H = Math.round(mmH * pxPerMm);
    canvas.width = A4_W;
    canvas.height = A4_H;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, A4_W, A4_H);

    const passportCfgJs = @json($passportCfg);
    const paperSizeKey = is4x6 ? '4x6' : (isA3 ? 'A3' : 'A4');
    const perRowBySize = passportCfgJs.photos_per_row_by_size || {};
    const shopPhotosPerRow = Number(perRowBySize[paperSizeKey] ?? passportCfgJs.photos_per_row ?? 0);
    const cfgPhotoW = Math.max(10, Number(passportCfgJs.photo_width_mm || 35));
    const cfgPhotoH = Math.max(10, Number(passportCfgJs.photo_height_mm || 45));
    const cfgMarginMm = Math.max(1, Number(passportCfgJs.margin_mm ?? 3));
    const cfgSpacingMm = Math.max(0, Number(passportCfgJs.spacing_mm ?? 2));

    const marginX = Math.round(cfgMarginMm * pxPerMm);
    const marginY = marginX;
    const gap = Math.round(cfgSpacingMm * pxPerMm);
    const usableW = A4_W - marginX * 2;
    const usableH = A4_H - marginY * 2;

    let cellW, cellH, cols;
    if (shopPhotosPerRow > 0) {
        cols = shopPhotosPerRow;
        cellW = Math.max(20, Math.floor((usableW - gap * (cols - 1)) / cols));
        cellH = Math.max(20, Math.round(cellW * (cfgPhotoH / cfgPhotoW)));
        const rowsNeeded = Math.max(1, Math.ceil(count / cols));
        const maxCellH = Math.max(20, Math.floor((usableH - gap * (rowsNeeded - 1)) / rowsNeeded));
        if (cellH > maxCellH) {
            cellH = maxCellH;
            cellW = Math.max(20, Math.round(cellH * (cfgPhotoW / cfgPhotoH)));
        }
    } else {
        cellW = Math.max(20, Math.round(cfgPhotoW * pxPerMm));
        cellH = Math.max(20, Math.round(cfgPhotoH * pxPerMm));
        cols = Math.max(1, Math.floor((usableW + gap) / (cellW + gap)));
        const rowsNeeded = Math.max(1, Math.ceil(count / cols));
        const maxCellH = Math.max(20, Math.floor((usableH - gap * (rowsNeeded - 1)) / rowsNeeded));
        if (cellH > maxCellH) {
            cellH = maxCellH;
            cellW = Math.max(20, Math.round(cellH * (cfgPhotoW / cfgPhotoH)));
        }
    }

    // Subtle margin guide so customer sees the real sheet margin & spacing
    ctx.save();
    ctx.strokeStyle = 'rgba(25, 118, 255, 0.18)';
    ctx.lineWidth = 2;
    ctx.setLineDash([8, 6]);
    ctx.strokeRect(marginX, marginY, usableW, usableH);
    ctx.restore();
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
        if (y + cellH > A4_H - Math.max(4, marginY - 4)) break;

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

function onPassportCountChange(preserveOrientation = false, skipCalc = false) {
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
        selectMode('color', true);
    }
    drawStudioPreview();
    if (!skipCalc && typeof calculatePrice === 'function') calculatePrice();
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

window.setStudioAccordionState = function (key, isOpen) {
    const body = document.getElementById(key + 'CollapseBody');
    const btn = document.getElementById(key + 'ToggleBtn');
    const chev = document.getElementById(key + 'Chevron');
    if (body) body.classList.toggle('d-none', !isOpen);
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (chev) chev.style.transform = isOpen ? 'rotate(180deg)' : 'rotate(0deg)';
};

window.toggleStudioAccordion = function (key) {
    const body = document.getElementById(key + 'CollapseBody');
    if (!body) return;
    window.setStudioAccordionState(key, body.classList.contains('d-none'));
};

function updateLightingSummaryPill() {
    const pill = document.getElementById('lightingSummaryPill');
    if (!pill) return;
    pill.textContent = (brightnessPct === 100 && contrastPct === 100)
        ? 'Adjust'
        : `${brightnessPct}% / ${contrastPct}%`;
}

function onAdjustmentChange() {
    brightnessPct = parseInt(document.getElementById('studioBrightness').value || '100', 10);
    contrastPct = parseInt(document.getElementById('studioContrast').value || '100', 10);
    document.getElementById('brightnessVal').textContent = brightnessPct + '%';
    document.getElementById('contrastVal').textContent = contrastPct + '%';
    updateLightingSummaryPill();
    studioEditsDirty = true;
    drawStudioPreview();
}

function resetStudio(skipCalc = false) {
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
    updateLightingSummaryPill();
    const pSel = document.getElementById('passportCount');
    if (window.activeTopPrintMode === 'passport_photo' && pSel && pSel.options.length > 1) {
        const currentVal = parseInt(pSel.value || '0', 10);
        if (!currentVal || currentVal <= 0) {
            const twoOpt = Array.from(pSel.options).find(o => o.value === '2');
            pSel.value = twoOpt ? '2' : pSel.options[1].value;
            onPassportCountChange(false, skipCalc);
        } else {
            autoCropped = true;
            onPassportCountChange(true, skipCalc);
        }
        setCropUiActive(false);
        return;
    } else if (pSel) {
        pSel.value = '0';
    }
    setCropUiActive(false);
    drawStudioPreview();
    if (!skipCalc && typeof calculatePrice === 'function') calculatePrice();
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
                window.showPortalLoader?.('Please Wait...', 'Preparing your print sheet...');
                const formData = new FormData();
                formData.append('shop_slug', shopSlug);
                formData.append('upload_mode', window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'standard');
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
                if (window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf') {
                    window.uploadedDocs = [data.data];
                    renderMultiDocList();
                }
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
                window.hidePortalLoader?.();
            }
        }, 'image/png');
    });
}

// Convert browser .webp / .jfif / .jpe / .bmp / .gif / .avif / .heic / .heif images cleanly to .jpg before upload
window.normalizeUploadImageFile = async function (rawFile) {
    if (!rawFile) return rawFile;
    const nameLower = String(rawFile.name || '').toLowerCase();
    const mimeLower = String(rawFile.type || '').toLowerCase();
    const isWebp = mimeLower === 'image/webp' || nameLower.endsWith('.webp');
    const isJfif = mimeLower === 'image/jfif' || nameLower.endsWith('.jfif') || nameLower.endsWith('.jpe');
    const isOtherImg = ['image/bmp', 'image/x-ms-bmp', 'image/avif'].includes(mimeLower)
        || /\.(bmp|avif)$/i.test(nameLower);
    const isHeic = mimeLower === 'image/heic' || mimeLower === 'image/heif' || nameLower.endsWith('.heic') || nameLower.endsWith('.heif');

    if (!isWebp && !isJfif && !isOtherImg && !isHeic) {
        return rawFile;
    }

    const baseName = (rawFile.name || 'photo').replace(/\.(webp|jfif|jpe|bmp|avif|heic|heif)$/i, '') || 'photo';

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

    // JFIF/JPE are already JPEG byte streams: rename cleanly to .jpg (or decode via canvas if browser needs)
    if (isJfif) {
        try {
            return await drawBlobToJpgFile(rawFile);
        } catch (_) {
            return new File([rawFile], `${baseName}.jpg`, { type: 'image/jpeg' });
        }
    }

    if (isWebp || isOtherImg) {
        try {
            return await drawBlobToJpgFile(rawFile);
        } catch (convErr) {
            // If browser cannot decode WEBP/BMP/AVIF, pass original file to server (GD/storage accepts it!)
            return rawFile;
        }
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

async function parseApiJsonSafely(res, fallbackMessage = 'Request failed') {
    const rawText = await res.text();
    let data = null;
    try {
        data = rawText ? JSON.parse(rawText) : null;
    } catch {
        data = null;
    }

    if (data && typeof data === 'object') {
        if (!data.message && data.errors && typeof data.errors === 'object') {
            const firstErr = Object.values(data.errors).flat()[0];
            if (firstErr) data.message = String(firstErr);
        }
        return data;
    }

    if (res.status === 413) {
        return { success: false, message: 'File exceeds server upload size limit.' };
    }
    if (res.status === 429) {
        return { success: false, message: 'Too many upload requests. Please wait a few seconds and retry.' };
    }
    return { success: false, message: `${fallbackMessage} (HTTP ${res.status})` };
}

document.getElementById('docFile').addEventListener('change', async (e) => {
    const rawFiles = Array.from(e.target.files || []);
    e.target.value = '';
    if (!rawFiles.length) return;

    const status = document.getElementById('uploadStatus');
    const isStandardMulti = window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf';

    if (!isStandardMulti || (rawFiles.length === 1 && window.uploadedDocs.length === 0)) {
        // Single-file path (preserves Photo Studio & Passport Photo flow)
        const rawFile = rawFiles[0];
        const isNeedsConvert = /\.(webp|jfif|jpe|bmp|avif|heic|heif)$/i.test(rawFile.name || '') || ['image/webp', 'image/jfif', 'image/bmp', 'image/avif', 'image/heic', 'image/heif'].includes((rawFile.type || '').toLowerCase());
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

        const activeLimitMb = getActiveUploadLimitMb(window.activeTopPrintMode);
        if (file.size > activeLimitMb * 1024 * 1024) {
            const errSpan = document.createElement('span');
            errSpan.className = 'text-danger';
            errSpan.textContent = `File exceeds the maximum upload limit of ${activeLimitMb} MB for this print mode.`;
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
                    resetStudio(true);
                    window.setStudioAccordionState('passportBg', window.activeTopPrintMode === 'passport_photo');
                    window.setStudioAccordionState('lightingClarity', false);
                    if (window.activeTopPrintMode === 'passport_photo' && typeof preloadPassportBgEngine === 'function') {
                        preloadPassportBgEngine();
                    }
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
        formData.append('upload_mode', window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'standard');
        formData.append('file', file);

        window.showPortalLoader?.('Please Wait...', isNeedsConvert ? 'Converting photo & uploading...' : 'Uploading & preparing your document...');
        try {
            const res = await fetch(`${API_BASE}/documents/upload`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData,
            });
            const data = await parseApiJsonSafely(res, 'Upload failed');

            if (!res.ok || !data.success || !data.data) {
                const errSpan = document.createElement('span');
                errSpan.className = 'text-danger';
                errSpan.textContent = data.message || 'Upload failed';
                status.replaceChildren(errSpan);
                return;
            }

            uploadedDocId = data.data.id;
            uploadedDocToken = data.data.upload_token || null;
            if (typeof resetStandardPageAndColorFilters === 'function') {
                resetStandardPageAndColorFilters();
            }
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
                    onPassportCountChange(false, true);
                } else {
                    onPassportCountChange(true, true);
                }
            }
            await calculatePrice();
        } catch (err) {
            const errSpan = document.createElement('span');
            errSpan.className = 'text-danger';
            errSpan.textContent = `Upload error: ${err.message || 'Network error'}`;
            status.replaceChildren(errSpan);
        } finally {
            window.hidePortalLoader?.();
        }
        return;
    }

    // Multi-file upload in PDF / Image mode
    document.getElementById('editStudioCard').classList.add('d-none');
    originalImage = null;

    let uploadedCount = 0;
    const failedErrors = [];
    window.showPortalLoader?.('Please Wait...', `Uploading ${rawFiles.length} file(s)...`);
    try {
    for (let i = 0; i < rawFiles.length; i++) {
        const rawFile = rawFiles[i];
        status.textContent = '';
        const spin = document.createElement('span');
        spin.className = 'text-primary';
        spin.textContent = `Uploading ${i + 1} of ${rawFiles.length}: ${rawFile.name}...`;
        status.appendChild(spin);
        window.updatePortalLoaderText?.('Please Wait...', `Uploading ${i + 1} of ${rawFiles.length}: ${rawFile.name}`);

        let file = rawFile;
        try {
            file = await window.normalizeUploadImageFile(rawFile);
        } catch (convErr) {
            failedErrors.push(`${rawFile.name}: ${convErr?.message || 'Image conversion failed.'}`);
            continue;
        }
        const activeLimitMb = getActiveUploadLimitMb('standard');
        if (file.size > activeLimitMb * 1024 * 1024) {
            failedErrors.push(`${rawFile.name}: Exceeds maximum upload limit of ${activeLimitMb} MB.`);
            continue;
        }
        const formData = new FormData();
        formData.append('shop_slug', shopSlug);
        formData.append('upload_mode', 'standard');
        formData.append('file', file);
        try {
            const res = await fetch(`${API_BASE}/documents/upload`, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData,
            });
            const data = await parseApiJsonSafely(res, 'Upload failed');
            if (res.ok && data.success && data.data) {
                window.uploadedDocs.push(data.data);
                uploadedCount++;
            } else {
                failedErrors.push(`${rawFile.name}: ${data.message || 'Upload rejected'}`);
            }
        } catch (err) {
            failedErrors.push(`${rawFile.name}: ${err?.message || 'Network error'}`);
        }
    }
    } finally {
        window.hidePortalLoader?.();
    }

    status.textContent = '';
    if (window.uploadedDocs.length > 0) {
        uploadedDocId = window.uploadedDocs[0].id;
        uploadedDocToken = window.uploadedDocs[0].upload_token || null;
        if (typeof resetStandardPageAndColorFilters === 'function') {
            resetStandardPageAndColorFilters();
        }
        renderMultiDocList();

        const okSpan = document.createElement('div');
        okSpan.className = 'text-success fw-semibold';
        okSpan.textContent = `${window.uploadedDocs.length} document(s) ready!`;
        status.appendChild(okSpan);

        if (failedErrors.length > 0) {
            const warnDiv = document.createElement('div');
            warnDiv.className = 'text-danger mt-1';
            warnDiv.textContent = `${failedErrors.length} file(s) failed — ${failedErrors.join(' | ')}`;
            status.appendChild(warnDiv);
        }
        await calculatePrice();
    } else if (uploadedCount === 0) {
        const errDiv = document.createElement('div');
        errDiv.className = 'text-danger';
        errDiv.textContent = failedErrors.length > 0
            ? `Upload failed — ${failedErrors.join(' | ')}`
            : 'Could not upload selected files.';
        status.appendChild(errDiv);
    }
});

let _priceCalcDebounceTimer = null;
function schedulePriceCalculation(delayMs = 260) {
    if (_priceCalcDebounceTimer) clearTimeout(_priceCalcDebounceTimer);
    _priceCalcDebounceTimer = setTimeout(() => {
        _priceCalcDebounceTimer = null;
        calculatePrice();
    }, delayMs);
}

document.querySelectorAll('.config-input').forEach(el => {
    el.addEventListener('change', () => {
        if (_priceCalcDebounceTimer) {
            clearTimeout(_priceCalcDebounceTimer);
            _priceCalcDebounceTimer = null;
        }
        calculatePrice();
    });
    if (el.tagName === 'INPUT' && (el.type === 'text' || el.type === 'number')) {
        el.addEventListener('input', () => schedulePriceCalculation(280));
    }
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

let priceCalcSeq = 0;

function resetPriceSummaryOnError(errBox, message) {
    if (errBox) {
        errBox.textContent = message;
        errBox.classList.remove('d-none');
    }
    const sSides = document.getElementById('summarySides');
    const sSheets = document.getElementById('summarySheets');
    const sExtras = document.getElementById('summaryExtras');
    const sTotal = document.getElementById('summaryTotal');
    const bulkHintEl = document.getElementById('bulkRateHint');
    const mixSummaryEl = document.getElementById('mixedColorSummary');
    if (sSides) sSides.textContent = '-';
    if (sSheets) sSheets.textContent = '-';
    if (sExtras) sExtras.textContent = '-';
    if (sTotal) sTotal.textContent = '₹0.00';
    if (bulkHintEl) {
        bulkHintEl.innerHTML = '';
        bulkHintEl.classList.add('d-none');
    }
    if (mixSummaryEl) {
        mixSummaryEl.textContent = '';
        mixSummaryEl.classList.add('d-none');
    }
    window.currentModePrinterAvailable = true;
    const warnBox = document.getElementById('printerOfflineWarning');
    if (warnBox) {
        warnBox.innerHTML = '';
        warnBox.classList.add('d-none');
    }
    const payBtn = document.getElementById('payNowBtn');
    if (payBtn) payBtn.disabled = true;
}

window.currentModePrinterAvailable = true;
window.currentModePrinterWarning = '';

async function calculatePrice() {
    if (!uploadedDocId) return;
    const mySeq = ++priceCalcSeq;
    const errBox = document.getElementById('priceError');
    errBox.classList.add('d-none');
    const warnBox = document.getElementById('printerOfflineWarning');
    if (warnBox) warnBox.classList.add('d-none');

    const mixedColorPages = getMixedColorPagesValue();
    const paperSelectEl = document.getElementById('paperSize');
    const printModeEl = document.getElementById('printMode');
    const printSideEl = document.getElementById('printSide');
    const copiesRaw = parseInt(document.getElementById('copies').value || '1', 10);
    const copiesSafe = Number.isFinite(copiesRaw) && copiesRaw >= 1 ? copiesRaw : 1;

    const resolvedPaperSize = (window.activeTopPrintMode === 'passport_photo'
            ? (document.getElementById('passportCount')?.selectedOptions?.[0]?.dataset?.paper || '')
            : '')
        || paperSelectEl?.value
        || DEFAULT_SHOP_PAPER_SIZE
        || 'A4';

    const payload = {
        shop_slug: shopSlug,
        document_id: uploadedDocId,
        upload_token: uploadedDocToken,
        paper_size: resolvedPaperSize,
        print_mode: printModeEl?.value || DEFAULT_SHOP_PRINT_MODE || 'bw',
        print_side: printSideEl?.value || DEFAULT_SHOP_PRINT_SIDE || 'single',
        duplex_edge: document.getElementById('duplexEdgeSelect')?.value || null,
        print_category: window.activeTopPrintMode === 'id_card' ? 'id_card' : (window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'pdf'),
        photo_count_per_sheet: window.activeTopPrintMode === 'passport_photo' ? (parseInt(document.getElementById('passportCount')?.value || '0', 10) || null) : null,
        passport_name: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportNameInput')?.value || '').trim() || null) : null,
        passport_dob: window.activeTopPrintMode === 'passport_photo' ? ((document.getElementById('passportDobInput')?.value || '').trim() || null) : null,
        orientation: document.getElementById('orientation').value || 'portrait',
        copies: copiesSafe,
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
        let appliedBulkInfo = null;
        let nextBulkInfo = null;
        let anyPrinterUnavailable = false;
        let printerWarnMsg = '';
        for (const docItem of docsToCalc) {
            const res = await fetch(`${API_BASE}/orders/calculate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    ...payload,
                    document_id: docItem.id,
                    upload_token: docItem.upload_token,
                    clamp_color_pages: docsToCalc.length > 1,
                }),
            });
            const data = await parseApiJsonSafely(res, 'Unable to calculate price.');
            if (mySeq !== priceCalcSeq) return;
            if (!res.ok || !data.success) {
                resetPriceSummaryOnError(errBox, data.message || 'Unable to calculate price.');
                return;
            }
            const d = data.data;
            if (d.printer_available === false) {
                anyPrinterUnavailable = true;
                if (d.printer_warning) printerWarnMsg = d.printer_warning;
            }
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
            if (docsToCalc.length === 1 && splitParts.length <= 1) {
                if (Number(d.applied_min_pages || 1) > 1 && Number(d.unit_price || 0) > 0) {
                    appliedBulkInfo = { min: Number(d.applied_min_pages), rate: Number(d.unit_price) };
                }
                if (d.next_bulk_tier && Number(d.next_bulk_tier.min_pages || 0) > 1) {
                    nextBulkInfo = d.next_bulk_tier;
                }
            }
        }

        const bulkHintEl = document.getElementById('bulkRateHint');
        if (bulkHintEl) {
            if (appliedBulkInfo) {
                bulkHintEl.innerHTML = `<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-stars me-1"></i>Bulk rate applied: ₹${appliedBulkInfo.rate.toFixed(2)}/side (${appliedBulkInfo.min}+ sides)</span>`;
                bulkHintEl.classList.remove('d-none');
            } else if (nextBulkInfo) {
                bulkHintEl.innerHTML = `<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-tag-fill me-1"></i>Tip: Print ${nextBulkInfo.min_pages}+ sides to get ₹${Number(nextBulkInfo.price_per_side).toFixed(2)}/side</span>`;
                bulkHintEl.classList.remove('d-none');
            } else {
                bulkHintEl.innerHTML = '';
                bulkHintEl.classList.add('d-none');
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
        const totalEl = document.getElementById('summaryTotal');
        totalEl.textContent = `₹${grandTotal.toFixed(2)}`;
        totalEl.classList.remove('price-pop');
        void totalEl.offsetWidth;
        totalEl.classList.add('price-pop');
        if (typeof updatePortalJourneyStep === 'function') {
            updatePortalJourneyStep(3);
        }
        window.currentModePrinterAvailable = !anyPrinterUnavailable;
        window.currentModePrinterWarning = printerWarnMsg || '';
        if (warnBox) {
            if (anyPrinterUnavailable && printerWarnMsg) {
                const icon = document.createElement('i');
                icon.className = 'bi bi-printer-fill me-1';
                const strong = document.createElement('strong');
                strong.textContent = 'Printer Offline Notice: ';
                warnBox.replaceChildren(icon, strong, document.createTextNode(printerWarnMsg));
                warnBox.classList.remove('d-none');
            } else {
                warnBox.replaceChildren();
                warnBox.classList.add('d-none');
            }
        }

        const payBtn = document.getElementById('payNowBtn');
        if (payBtn) {
            payBtn.disabled = false;
            updatePayButtonLabel();
        }
    } catch (err) {
        if (mySeq !== priceCalcSeq) return;
        resetPriceSummaryOnError(errBox, 'Price calculation error.');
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
    const hasTotal = (document.getElementById('summaryTotal')?.textContent || '₹0.00') !== '₹0.00';

    if (mode === 'cash') {
        if (hasTotal && uploadedDocId) payBtn.disabled = false;
        payBtn.innerHTML = '<i class="bi bi-upc-scan me-1"></i> Get Print Code &amp; Pay Cash at Counter';
    } else {
        if (hasTotal && uploadedDocId) {
            payBtn.disabled = (window.currentModePrinterAvailable === false);
        }
        if (window.currentModePrinterAvailable === false) {
            payBtn.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> Selected Printer Offline (Switch Mode / Pay Cash)';
        } else {
            payBtn.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Pay Online &amp; Print Now';
        }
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
        paper_size: (window.activeTopPrintMode === 'passport_photo' ? (document.getElementById('passportCount')?.selectedOptions?.[0]?.dataset?.paper || '') : '') || document.getElementById('paperSize').value || DEFAULT_SHOP_PAPER_SIZE || 'A4',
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

    window.showPortalLoader?.('Please Wait...', paymentMode === 'cash' ? 'Creating your cash print order...' : 'Creating your order & opening payment...');
    let res, json;
    try {
        res = await fetch(`${API_BASE}/orders`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(orderPayload),
        });
        json = await res.json();
    } catch (netErr) {
        window.hidePortalLoader?.();
        errBox.textContent = 'Network error initiating order. Please try again.';
        errBox.classList.remove('d-none');
        btn.disabled = false;
        return;
    }

    if (!res.ok || !json.success) {
        window.hidePortalLoader?.();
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
        window.updatePortalLoaderText?.('Please Wait...', 'Redirecting to your Print Code...');
        window.location.href = d.tracking_url;
        return;
    }

    if (d.gateway === 'cashfree') {
        try {
            window.updatePortalLoaderText?.('Please Wait...', 'Loading Cashfree checkout...');
            await ensurePaymentSdkLoaded('cashfree');
        } catch (sdkErr) {
            window.hidePortalLoader?.();
            errBox.textContent = sdkErr.message || 'Could not load payment gateway.';
            errBox.classList.remove('d-none');
            btn.disabled = false;
            return;
        }
        window.hidePortalLoader?.();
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
            window.showPortalLoader?.('Please Wait...', 'Verifying payment & sending to printer...');
            try {
                const verifyRes = await fetch(`${API_BASE}/payments/verify`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ gateway: 'cashfree', cashfree_order_id: d.cashfree_order_id }),
                });
                const verifyJson = await verifyRes.json();
                if (verifyRes.ok && verifyJson.success) {
                    window.location.href = verifyJson.data.tracking_url;
                } else {
                    window.hidePortalLoader?.();
                    errBox.textContent = verifyJson.message || 'Cashfree payment verification failed.';
                    errBox.classList.remove('d-none');
                    btn.disabled = false;
                }
            } catch (vErr) {
                window.hidePortalLoader?.();
                errBox.textContent = 'Payment verification network error.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
            }
        });
        return;
    }

    try {
        window.updatePortalLoaderText?.('Please Wait...', 'Loading Razorpay checkout...');
        await ensurePaymentSdkLoaded('razorpay');
    } catch (sdkErr) {
        window.hidePortalLoader?.();
        errBox.textContent = sdkErr.message || 'Could not load payment gateway.';
        errBox.classList.remove('d-none');
        btn.disabled = false;
        return;
    }
    window.hidePortalLoader?.();
    const rzp = new Razorpay({
        key: d.razorpay_key_id,
        amount: d.amount_paise,
        currency: d.currency,
        name: @json($brandName ?? 'EazyPrynt'),
        description: `Order ${d.order_number}`,
        order_id: d.razorpay_order_id,
        handler: async function (response) {
            window.showPortalLoader?.('Please Wait...', 'Verifying payment & sending to printer...');
            try {
                const verifyRes = await fetch(`${API_BASE}/payments/verify`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(response),
                });
                const verifyJson = await verifyRes.json();
                if (verifyRes.ok && verifyJson.success) {
                    window.location.href = verifyJson.data.tracking_url;
                } else {
                    window.hidePortalLoader?.();
                    errBox.textContent = verifyJson.message || 'Payment verification failed.';
                    errBox.classList.remove('d-none');
                }
            } catch (vErr) {
                window.hidePortalLoader?.();
                errBox.textContent = 'Payment verification network error.';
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
            const prevMode = window.activeTopPrintMode;
            window.activeTopPrintMode = mode;
            if (typeof updatePortalUploadLimitBadge === 'function') {
                updatePortalUploadLimitBadge(mode);
            }

            if (mode !== prevMode) {
                if (typeof window.resetIdCardFlow === 'function') {
                    window.resetIdCardFlow();
                }
                if (typeof window.resetMacroPrintFlow === 'function') {
                    window.resetMacroPrintFlow();
                }
                if (typeof window.clearSharedOrderAndSummary === 'function') {
                    window.clearSharedOrderAndSummary();
                }
            }

            // Reset shared print settings to clean shop defaults when switching sections
            const defaultPaperSel = document.getElementById('paperSize');
            if (defaultPaperSel) {
                defaultPaperSel.querySelectorAll('option[data-temp-passport="1"]').forEach(o => o.remove());
            }
            if (defaultPaperSel && defaultPaperSel.options.length > 0) {
                const prefSize = DEFAULT_SHOP_PAPER_SIZE || 'A4';
                const prefOpt = Array.from(defaultPaperSel.options).find(o => o.value.toUpperCase() === prefSize.toUpperCase());
                defaultPaperSel.value = prefOpt ? prefOpt.value : defaultPaperSel.options[0].value;
            }
            const defaultOrientSel = document.getElementById('orientation');
            if (defaultOrientSel) {
                defaultOrientSel.value = (defaultPaperSel?.value || '').trim().toLowerCase() === '4x6' ? 'landscape' : 'portrait';
            }
            const copiesEl = document.getElementById('copies');
            if (copiesEl) copiesEl.value = '1';
            const printSideSel = document.getElementById('printSide');
            if (printSideSel) printSideSel.value = DEFAULT_SHOP_PRINT_SIDE || 'single';
            if (typeof resetStandardPageAndColorFilters === 'function') {
                resetStandardPageAndColorFilters();
            }
            document.getElementById('mixedColorSplitWrap')?.classList.toggle('d-none', mode !== 'standard');
            if (typeof selectMode === 'function') selectMode(DEFAULT_SHOP_PRINT_MODE || 'bw', true);

            const macroStudio = document.getElementById('macroPrintStudioCard');
            const editStudio = document.getElementById('editStudioCard');
            const pageRangeWrap = document.getElementById('pdfOnlyPageRange');
            const printSideEl = document.getElementById('printSide')?.closest('.col-12, .mb-3, .row > div');
            if (mode === 'macro_print') {
                window.uploadedDocs = [];
                standardCard?.classList.add('d-none');
                idCardStudio?.classList.add('d-none');
                editStudio?.classList.add('d-none');
                macroStudio?.classList.remove('d-none');
                ensurePortalModuleLoaded(MACRO_PRINT_MODULE_URL, '__macroPrintInitialized').catch((err) => {
                    const st = document.getElementById('macroPrintStatus');
                    if (st) st.innerHTML = `<span class="text-danger">${err.message}</span>`;
                });
                if (pageRangeWrap) pageRangeWrap.classList.remove('d-none');
                if (printSideEl) printSideEl.classList.remove('d-none');
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = DEFAULT_SHOP_PAPER_SIZE || 'A4';
                if (typeof calculatePrice === 'function' && uploadedDocId) calculatePrice();
            } else if (mode === 'id_card') {
                window.uploadedDocs = [];
                macroStudio?.classList.add('d-none');
                standardCard?.classList.add('d-none');
                editStudio?.classList.add('d-none');
                idCardStudio?.classList.remove('d-none');
                ensurePortalModuleLoaded(ID_CARD_MODULE_URL, '__idCardStudioInitialized').catch((err) => {
                    const st = document.getElementById('idCardPreviewStatus');
                    if (st) st.innerHTML = `<span class="text-danger">${err.message}</span>`;
                });
                if (pageRangeWrap) pageRangeWrap.classList.add('d-none');
                if (printSideEl) printSideEl.classList.add('d-none');
                const paperSel = document.getElementById('paperSize');
                if (paperSel) paperSel.value = 'A4';
            } else {
                macroStudio?.classList.add('d-none');
                idCardStudio?.classList.add('d-none');
                standardCard?.classList.remove('d-none');
                if (fileInputEl) {
                    fileInputEl.multiple = (mode === 'standard');
                    fileInputEl.setAttribute('accept', mode === 'passport_photo' ? '.jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif' : '.pdf,.jpg,.jpeg,.jpe,.jfif,.png,.webp,.bmp,.gif,.avif,.heic,.heif');
                }
                if (mode !== 'standard') {
                    window.uploadedDocs = [];
                }
                if (pageRangeWrap) pageRangeWrap.classList.toggle('d-none', mode === 'passport_photo');
                if (printSideEl) printSideEl.classList.toggle('d-none', mode === 'passport_photo');
                const passportGridRow = document.getElementById('passportGridControlsRow');
                if (passportGridRow) passportGridRow.classList.toggle('d-none', mode !== 'passport_photo');

                // Auto-expand AI Photo Background ONLY in Passport Photo mode; keep Lighting & Clarity concise
                if (typeof window.setStudioAccordionState === 'function') {
                    window.setStudioAccordionState('passportBg', mode === 'passport_photo');
                    window.setStudioAccordionState('lightingClarity', false);
                }

                const passportSelect = document.getElementById('passportCount');
                if (mode === 'id_card' && typeof window.preloadIdCardEdgeDetector === 'function') {
                    window.preloadIdCardEdgeDetector();
                }
                if (mode === 'passport_photo') {
                    // Default crop ratio to Passport 3.5x4.5 (shop-configured mm)
                    if (typeof setAspectRatio === 'function') {
                        setAspectRatio({{ ($passportCfg['photo_width_mm'] ?? 35) / max(1, ($passportCfg['photo_height_mm'] ?? 45)) }});
                    }
                    if (passportSelect && passportSelect.options.length > 1) {
                        const twoOpt = Array.from(passportSelect.options).find(o => o.value === '2');
                        passportSelect.value = twoOpt ? '2' : passportSelect.options[1].value;
                        if (typeof onPassportCountChange === 'function') onPassportCountChange(false, true);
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

    function clearSharedOrderAndSummary() {
        uploadedDocId = null;
        uploadedDocToken = null;
        window.uploadedDocs = [];
        if (fileInputEl) fileInputEl.value = '';
        originalImage = null;
        if (typeof bgForegroundCanvas !== 'undefined') bgForegroundCanvas = null;
        if (typeof bgMaskKey !== 'undefined') bgMaskKey = '';
        if (typeof passportBgColor !== 'undefined') passportBgColor = '';
        if (typeof studioEditsDirty !== 'undefined') studioEditsDirty = false;
        const editCard = document.getElementById('editStudioCard');
        if (editCard) editCard.classList.add('d-none');
        const upStatus = document.getElementById('uploadStatus');
        if (upStatus) upStatus.textContent = '';
        const docBox = document.getElementById('docPreviewBox');
        if (docBox) docBox.classList.add('d-none');
        const docNameEl = document.getElementById('docName');
        const docPagesEl = document.getElementById('docPages');
        const docLinkEl = document.getElementById('docPreviewLink');
        if (docNameEl) docNameEl.textContent = '';
        if (docPagesEl) docPagesEl.textContent = '';
        if (docLinkEl) docLinkEl.href = '#';
        const warnBox = document.getElementById('printerOfflineWarning');
        if (warnBox) { warnBox.replaceChildren(); warnBox.classList.add('d-none'); }
        const bulkHint = document.getElementById('bulkRateHint');
        if (bulkHint) { bulkHint.innerHTML = ''; bulkHint.classList.add('d-none'); }
        const mixSum = document.getElementById('mixedColorSummary');
        if (mixSum) { mixSum.textContent = ''; mixSum.classList.add('d-none'); }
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
    window.clearSharedOrderAndSummary = clearSharedOrderAndSummary;

    // ID Card Cropper & Edge Detector module is lazy-loaded from public/js/customer-portal-id-card.js on tab click.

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

// Macro Print module is lazy-loaded from public/js/customer-portal-macro.js on tab click.

function updatePortalJourneyStep(stepNum) {
    const s1 = document.getElementById('portalStep1');
    const s2 = document.getElementById('portalStep2');
    const s3 = document.getElementById('portalStep3');
    const steps = [s1, s2, s3];
    steps.forEach((el, i) => {
        if (!el) return;
        const idx = i + 1;
        el.classList.remove('is-active', 'is-done');
        if (idx < stepNum) {
            el.classList.add('is-done');
        } else if (idx === stepNum) {
            el.classList.add('is-active');
        }
    });
}

(function () {
    const dropZone = document.getElementById('standardDropZone');
    const fileInput = document.getElementById('docFile');
    if (!dropZone || !fileInput) return;

    ['dragenter', 'dragover'].forEach((evt) => {
        dropZone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropZone.classList.add('is-dragover');
        });
    });
    ['dragleave', 'drop'].forEach((evt) => {
        dropZone.addEventListener(evt, (e) => {
            e.preventDefault();
            dropZone.classList.remove('is-dragover');
        });
    });
    dropZone.addEventListener('drop', (e) => {
        const files = e.dataTransfer?.files;
        if (!files || !files.length) return;
        try {
            const dt = new DataTransfer();
            Array.from(files).forEach((f) => dt.items.add(f));
            fileInput.files = dt.files;
            fileInput.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (_) {}
    });
})();
</script>

<!-- Reusable Glassmorphic "Please Wait..." Processing Loader -->

<div id="pkPortalLoader" role="status" aria-live="polite" aria-hidden="true">
    <div class="pk-loader-card">
        <div class="pk-loader-ring"></div>
        <div id="pkPortalLoaderTitle" class="fw-bold fs-6" style="color: #0B3B8C;">Please Wait...</div>
        <div id="pkPortalLoaderSub" class="small text-muted mt-1">Processing your request...</div>
    </div>
</div>
<script>
(function () {
    let depth = 0;
    const overlay = () => document.getElementById('pkPortalLoader');
    const titleEl = () => document.getElementById('pkPortalLoaderTitle');
    const subEl = () => document.getElementById('pkPortalLoaderSub');

    window.updatePortalLoaderText = function (title, sub) {
        if (title && titleEl()) titleEl().textContent = title;
        if (sub !== undefined && subEl()) subEl().textContent = sub;
    };
    window.showPortalLoader = function (title = 'Please Wait...', sub = 'Processing your request...') {
        depth++;
        window.updatePortalLoaderText(title, sub);
        const el = overlay();
        if (el) {
            el.classList.add('is-open');
            el.setAttribute('aria-hidden', 'false');
        }
    };
    window.hidePortalLoader = function (force = false) {
        depth = force ? 0 : Math.max(0, depth - 1);
        if (depth === 0) {
            const el = overlay();
            if (el) {
                el.classList.remove('is-open');
                el.setAttribute('aria-hidden', 'true');
            }
        }
    };
})();
</script>
</body>
</html>
