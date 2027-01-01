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
        <p class="small text-muted mb-3">Multiple photos ya multi-page PDF (e.g. 5 pages) select karein — sabhi selected items A4 pages par compactly fit ho jayenge. Tilted photo ke liye thumbnail ka <strong>rotate</strong> button use karein.</p>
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
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" id="macroClearBtn" class="btn btn-outline-secondary btn-sm d-none">Clear Photos</button>
                <button type="button" id="macroGenerateBtn" class="btn btn-primary btn-sm d-none">
                    <i class="bi bi-magic me-1"></i>Prepare A4 PDF
                </button>
                <label class="form-check form-switch d-inline-flex align-items-center gap-2 mb-0 small text-muted bg-light border rounded-pill px-3 py-1" style="cursor:pointer;">
                    <input class="form-check-input m-0" type="checkbox" id="macroBorderToggle" checked>
                    <span class="fw-semibold" style="font-size:0.78rem;">Cutting border</span>
                </label>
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

        <div id="docPreviewBox" class="mt-3 d-none p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center gap-2">
            <div class="doc-info-col min-w-0">
                <div class="fw-semibold" id="docName"></div>
                <div class="small text-muted">Pages: <strong id="docPages">1</strong></div>
            </div>
            <a id="docPreviewLink" href="#" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill flex-shrink-0">
                <i class="bi bi-eye me-1"></i>Preview
            </a>
        </div>
        <div id="multiDocList" class="mt-2 d-none"></div>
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
                <div id="passportHdCutoutWrap" class="d-none mt-2 pt-2 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span id="passportBgEngineHint" class="small text-muted" style="font-size: 0.76rem;">
                        <i class="bi bi-lightning-charge-fill text-warning me-1"></i>Fast mobile cutout active
                    </span>
                    <button type="button" id="passportHdCutoutBtn" class="btn btn-outline-primary btn-sm rounded-pill py-0 px-2 d-inline-flex align-items-center gap-1" style="font-size: 0.76rem;" onclick="upgradePassportBgToHd()" title="Sharper hair edges (downloads ~44 MB AI model once)">
                        <i class="bi bi-stars"></i>
                        <span>HD Cutout</span>
                    </button>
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
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white text-muted"><i class="bi bi-ticket-perforated"></i></span>
                    <input type="text" id="couponCode" class="form-control text-uppercase" placeholder="Coupon Code (Optional)" autocomplete="off" maxlength="50">
                    <button type="button" id="couponApplyBtn" class="btn btn-outline-primary fw-semibold px-3">Apply</button>
                    <button type="button" id="couponClearBtn" class="btn btn-outline-secondary d-none" title="Remove coupon" aria-label="Remove coupon"><i class="bi bi-x-lg"></i></button>
                </div>
                <div id="couponFeedback" class="small mt-1 d-none"></div>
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
            <button type="button" class="btn btn-outline-dark btn-sm rounded-pill mt-1" onclick="copyCashPrintCode(this)">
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
const ACTIVE_PAYMENT_GATEWAY = @json(\App\Services\SiteSettingsService::getActiveGateway());
const DEFAULT_CASHFREE_MODE = @json(\App\Services\SiteSettingsService::getCashfreeCheckoutMode());
const _paymentSdkPromises = {};
function ensurePaymentSdkLoaded(gateway) {
    const key = gateway === 'cashfree' ? 'cashfree' : 'razorpay';
    if (ACTIVE_PAYMENT_GATEWAY && key !== ACTIVE_PAYMENT_GATEWAY) {
        return Promise.reject(new Error('Selected payment gateway is not enabled. Please refresh the page.'));
    }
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
let bgMaskEngine = ''; // 'mediapipe' | 'rmbg'
let _bgApplySeq = 0;
let bgSegInstance = null;
let bgSegQueue = Promise.resolve();
let bgSegPendingResolve = null;
let studioEditsDirty = false;
let rmbgWorker = null;
let rmbgWorkerReady = false;
let rmbgWorkerInitPromise = null;
let rmbgWorkerReqSeq = 0;
const rmbgWorkerPending = new Map();
let rmbgActiveStatusEl = null;
let rmbgLastProgress = { percent: 5, label: 'Loading AI engine...', subtitle: 'First-time setup — saved in browser' };
const RMBG_WORKER_URL = @json(asset('js/rmbg-worker.js') . '?v=' . (@filemtime(public_path('js/rmbg-worker.js')) ?: 1));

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
    if (Array.isArray(window.uploadedDocs) && window.uploadedDocs.length > 0) {
        window.uploadedDocs.forEach((d) => {
            d.print_mode = mode;
        });
        if (window.uploadedDocs.length > 1 && typeof renderMultiDocList === 'function') {
            renderMultiDocList();
        }
    }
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

function syncMultiPageOptionsVisibility() {
    const mode = window.activeTopPrintMode || 'standard';
    if (mode !== 'standard' && mode !== 'pdf') return;

    const pageRangeWrap = document.getElementById('pdfOnlyPageRange');
    const mixedWrap = document.getElementById('mixedColorSplitWrap');

    let showPagesField = true;
    let showMixedColor = true;
    const isPdfDoc = (d) => {
        const mime = String(d?.mime_type || '').toLowerCase();
        const name = String(d?.original_name || '').toLowerCase();
        return mime === 'application/pdf' || name.endsWith('.pdf');
    };

    if (Array.isArray(window.uploadedDocs) && window.uploadedDocs.length > 1) {
        const allPdfs = window.uploadedDocs.every(isPdfDoc);
        const anyMultiPagePdf = window.uploadedDocs.some((d) => isPdfDoc(d) && Number(d?.page_count || 1) > 1);
        // Show Pages only when all uploaded files are PDFs (at least one multi-page); hide if any image is mixed in
        showPagesField = allPdfs && anyMultiPagePdf;
        // Multi-file upload uses per-file B&W / Color toggles instead of global Mix Color
        showMixedColor = false;
    } else if (Array.isArray(window.uploadedDocs) && window.uploadedDocs.length === 1) {
        const isMulti = Number(window.uploadedDocs[0]?.page_count || 1) > 1;
        showPagesField = isMulti;
        showMixedColor = isMulti;
    } else if (uploadedDocId) {
        const singlePages = Number(document.getElementById('docPages')?.textContent || '1');
        showPagesField = singlePages > 1;
        showMixedColor = singlePages > 1;
    }

    if (pageRangeWrap) pageRangeWrap.classList.toggle('d-none', !showPagesField);
    if (mixedWrap) mixedWrap.classList.toggle('d-none', !showMixedColor);

    if (!showPagesField) {
        const pageRangeEl = document.getElementById('pageRange');
        if (pageRangeEl) pageRangeEl.value = 'all';
    }
    if (!showMixedColor) {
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

function ensureRmbgWorker() {
    if (rmbgWorker) return rmbgWorker;
    if (typeof window.Worker !== 'function') {
        throw new Error('Web Workers are not supported in this browser.');
    }
    const worker = new Worker(RMBG_WORKER_URL, { type: 'module' });
    worker.onmessage = (event) => {
        const msg = event.data || {};
        if (msg.type === 'progress') {
            rmbgLastProgress = {
                percent: msg.percent,
                label: msg.label || 'Downloading AI model...',
                subtitle: msg.subtitle,
            };
            if (rmbgActiveStatusEl) {
                const pctText = (typeof msg.percent === 'number' && !Number.isNaN(msg.percent))
                    ? ` (${Math.round(msg.percent)}%)`
                    : '';
                rmbgActiveStatusEl.innerHTML = `<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>${rmbgLastProgress.label}${pctText}</span>`;
                window.setPortalLoaderProgress?.(msg.percent, msg.label, msg.subtitle);
            }
            return;
        }
        const pending = rmbgWorkerPending.get(msg.id);
        if (!pending) return;
        rmbgWorkerPending.delete(msg.id);
        if (msg.type === 'ready') {
            rmbgWorkerReady = true;
            pending.resolve(true);
        } else if (msg.type === 'result') {
            rmbgWorkerReady = true;
            pending.resolve(msg);
        } else if (msg.type === 'error') {
            pending.reject(new Error(msg.message || 'Background worker failed.'));
        }
    };
    worker.onerror = (err) => {
        rmbgWorkerReady = false;
        rmbgWorkerInitPromise = null;
        for (const [, pending] of rmbgWorkerPending.entries()) {
            pending.reject(new Error(err?.message || 'Background worker crashed.'));
        }
        rmbgWorkerPending.clear();
        try { worker.terminate(); } catch (_) {}
        rmbgWorker = null;
    };
    rmbgWorker = worker;
    return worker;
}

function sendRmbgWorkerMessage(payload, transferables = []) {
    const worker = ensureRmbgWorker();
    const id = ++rmbgWorkerReqSeq;
    return new Promise((resolve, reject) => {
        rmbgWorkerPending.set(id, { resolve, reject });
        worker.postMessage({ ...payload, id }, transferables);
    });
}

function ensureRmbgEngineReady(statusEl = null) {
    if (statusEl) {
        rmbgActiveStatusEl = statusEl;
        if (rmbgWorkerInitPromise && !rmbgWorkerReady && rmbgLastProgress) {
            window.setPortalLoaderProgress?.(rmbgLastProgress.percent, rmbgLastProgress.label, rmbgLastProgress.subtitle);
        }
    }
    if (rmbgWorkerReady) {
        return Promise.resolve();
    }
    if (!rmbgWorkerInitPromise) {
        rmbgWorkerInitPromise = sendRmbgWorkerMessage({ type: 'preload' }).catch((err) => {
            rmbgWorkerInitPromise = null;
            throw err;
        });
    }
    return rmbgWorkerInitPromise;
}

function isMobileOrConstrainedClient() {
    const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (conn) {
        if (conn.saveData) return true;
        if (['slow-2g', '2g', '3g'].includes(String(conn.effectiveType || '').toLowerCase())) return true;
    }
    if (typeof navigator.deviceMemory === 'number' && navigator.deviceMemory > 0 && navigator.deviceMemory <= 3) return true;
    if (/Android|iPhone|iPad|iPod|Mobile|Opera Mini|IEMobile/i.test(navigator.userAgent || '')) return true;
    return Boolean(window.matchMedia?.('(pointer: coarse)').matches);
}

function syncPassportHdCutoutUI() {
    const wrap = document.getElementById('passportHdCutoutWrap');
    const hint = document.getElementById('passportBgEngineHint');
    const btn = document.getElementById('passportHdCutoutBtn');
    if (!wrap) return;
    const hasBg = Boolean(passportBgColor && bgForegroundCanvas);
    if (!hasBg) {
        wrap.classList.add('d-none');
        return;
    }
    wrap.classList.remove('d-none');
    if (bgMaskEngine === 'rmbg') {
        if (hint) hint.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>HD studio cutout active';
        btn?.classList.add('d-none');
    } else {
        if (hint) hint.innerHTML = '<i class="bi bi-lightning-charge-fill text-warning me-1"></i>Fast mode active (phone optimized)';
        btn?.classList.remove('d-none');
    }
}

function upgradePassportBgToHd() {
    if (!passportBgColor || !originalImage) return;
    applyPassportBg(passportBgColor, { forceHd: true });
}

function schedulePassportBgSilentPreload() {
    if (window.activeTopPrintMode !== 'passport_photo' || rmbgWorkerReady || rmbgWorkerInitPromise) return;
    if (isMobileOrConstrainedClient()) return; // Avoid silent ~44 MB download on phones or slow data
    const kick = () => {
        if (window.activeTopPrintMode !== 'passport_photo' || rmbgWorkerReady || rmbgWorkerInitPromise) return;
        preloadPassportBgEngine();
    };
    if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(kick, { timeout: 1500 });
    } else {
        setTimeout(kick, 400);
    }
}

function preloadPassportBgEngine() {
    if (rmbgWorkerReady || rmbgWorkerInitPromise) return;
    ensureRmbgEngineReady(null).catch(() => {
        // Silent background warmup; on-demand click handles fallback cleanly
    });
}

async function computeForegroundViaRmbg14(rawCanvas, statusEl) {
    rmbgActiveStatusEl = statusEl;
    if (statusEl) {
        statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Cutting out portrait (AI)...</span>';
    }
    window.setPortalLoaderProgress?.(
        rmbgWorkerReady ? null : rmbgLastProgress.percent,
        rmbgWorkerReady ? 'Analyzing portrait...' : rmbgLastProgress.label,
        rmbgWorkerReady ? 'Removing background cleanly' : rmbgLastProgress.subtitle
    );

    // Feed capped 640px canvas to Web Worker off the main UI thread
    const maxDim = 640;
    const scale = Math.min(1, maxDim / Math.max(rawCanvas.width, rawCanvas.height));
    const inCanvas = document.createElement('canvas');
    inCanvas.width = Math.max(1, Math.round(rawCanvas.width * scale));
    inCanvas.height = Math.max(1, Math.round(rawCanvas.height * scale));
    const inCtx = inCanvas.getContext('2d');
    inCtx.drawImage(rawCanvas, 0, 0, inCanvas.width, inCanvas.height);
    const inputImg = inCtx.getImageData(0, 0, inCanvas.width, inCanvas.height);

    const res = await sendRmbgWorkerMessage(
        {
            type: 'remove_bg',
            width: inCanvas.width,
            height: inCanvas.height,
            buffer: inputImg.data.buffer,
        },
        [inputImg.data.buffer]
    );

    window.setPortalLoaderProgress?.(96, 'Applying clean background...', 'Finishing portrait');

    // Write small mask into alpha channel and composite smoothly onto full-resolution canvas via GPU
    const mW = Math.max(1, Number(res.width || inCanvas.width));
    const mH = Math.max(1, Number(res.height || inCanvas.height));
    const mBytes = new Uint8Array(res.buffer);
    const mCanvas = document.createElement('canvas');
    mCanvas.width = mW;
    mCanvas.height = mH;
    const mCtx = mCanvas.getContext('2d');
    const mImg = mCtx.createImageData(mW, mH);
    const md = mImg.data;
    const totalPixels = mW * mH;
    const mStep = Math.max(1, Math.round(mBytes.length / totalPixels));
    for (let px = 0, i = 0; px < totalPixels; px++, i += 4) {
        md[i] = 255;
        md[i + 1] = 255;
        md[i + 2] = 255;
        md[i + 3] = mBytes[px * mStep];
    }
    mCtx.putImageData(mImg, 0, 0);

    const fgCanvas = document.createElement('canvas');
    fgCanvas.width = rawCanvas.width;
    fgCanvas.height = rawCanvas.height;
    const fCtx = fgCanvas.getContext('2d');
    fCtx.drawImage(rawCanvas, 0, 0);
    fCtx.globalCompositeOperation = 'destination-in';
    fCtx.drawImage(mCanvas, 0, 0, fgCanvas.width, fgCanvas.height);
    fCtx.globalCompositeOperation = 'source-over';
    return fgCanvas;
}

async function computeForegroundViaMediaPipeFallback(rawCanvas) {
    const seg = await ensureSelfieSegmentationLoaded();
    const maxDim = isMobileOrConstrainedClient() ? 640 : 960;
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

    // Threshold mask at compact resolution (up to 640px) instead of full photo pixels for 5-10x faster mobile speed
    const maskW = Math.max(1, inputCanvas.width);
    const maskH = Math.max(1, inputCanvas.height);
    const mCanvas = document.createElement('canvas');
    mCanvas.width = maskW;
    mCanvas.height = maskH;
    const mCtx = mCanvas.getContext('2d');
    mCtx.drawImage(maskSrc, 0, 0, maskW, maskH);

    // High confidence threshold eliminates grey wall halo
    const imgData = mCtx.getImageData(0, 0, maskW, maskH);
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

    // Upscale smooth alpha mask via GPU destination-in onto full-resolution portrait
    const fgCanvas = document.createElement('canvas');
    fgCanvas.width = rawCanvas.width;
    fgCanvas.height = rawCanvas.height;
    const fCtx = fgCanvas.getContext('2d');
    fCtx.drawImage(rawCanvas, 0, 0);
    fCtx.globalCompositeOperation = 'destination-in';
    fCtx.drawImage(mCanvas, 0, 0, fgCanvas.width, fgCanvas.height);
    fCtx.globalCompositeOperation = 'source-over';
    return fgCanvas;
}

async function applyPassportBg(colorHex, options = {}) {
    const forceHd = Boolean(options?.forceHd);
    const preferFast = !forceHd && isMobileOrConstrainedClient();
    const mySeq = ++_bgApplySeq;

    passportBgColor = String(colorHex || '').trim();
    updatePassportBgButtonsUI(passportBgColor);
    const statusEl = document.getElementById('passportBgStatus');

    if (!originalImage) {
        syncPassportHdCutoutUI();
        return;
    }
    if (!passportBgColor) {
        if (statusEl) statusEl.innerHTML = 'Original';
        studioEditsDirty = (rotationDeg !== 0 || flipH || brightnessPct !== 100 || contrastPct !== 100 || !!manualCropNorm);
        syncPassportHdCutoutUI();
        drawStudioPreview();
        return;
    }

    const currentKey = `${originalImage.width}x${originalImage.height}|${rotationDeg}|${flipH ? 1 : 0}|${(originalImage.src || '').length}`;
    if (bgForegroundCanvas && bgMaskKey === currentKey && (!forceHd || bgMaskEngine === 'rmbg')) {
        studioEditsDirty = true;
        if (statusEl) statusEl.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Background updated</span>';
        syncPassportHdCutoutUI();
        drawStudioPreview();
        return;
    }

    if (preferFast) {
        if (statusEl) statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Fast AI removing background...</span>';
        window.showPortalLoader?.('Removing Background...', 'Fast AI mode (~1–2 MB, phone optimized)...');
        window.setPortalLoaderProgress?.(null, 'Processing portrait...', 'Almost done');
    } else {
        if (statusEl) statusEl.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>HD AI removing background...</span>';
        window.showPortalLoader?.('Removing Background...', forceHd ? 'Starting HD cutout engine...' : 'Starting AI engine...');
        window.setPortalLoaderProgress?.(
            rmbgWorkerReady ? null : rmbgLastProgress.percent,
            rmbgWorkerReady ? 'Preparing portrait...' : rmbgLastProgress.label,
            rmbgWorkerReady ? 'Removing background cleanly' : rmbgLastProgress.subtitle
        );
    }

    try {
        const raw = getRawOrientedCanvas();
        let nextFg = null;
        let usedEngine = 'mediapipe';

        if (preferFast) {
            try {
                nextFg = await computeForegroundViaMediaPipeFallback(raw);
                usedEngine = 'mediapipe';
            } catch (mpErr) {
                window.setPortalLoaderProgress?.(null, 'Switching to backup background engine...');
                nextFg = await computeForegroundViaRmbg14(raw, statusEl);
                usedEngine = 'rmbg';
            }
        } else {
            try {
                nextFg = await computeForegroundViaRmbg14(raw, statusEl);
                usedEngine = 'rmbg';
            } catch (rmbgErr) {
                window.setPortalLoaderProgress?.(null, 'Switching to fast background engine...');
                nextFg = await computeForegroundViaMediaPipeFallback(raw);
                usedEngine = 'mediapipe';
            }
        }

        if (mySeq !== _bgApplySeq) return; // Ignore stale background run
        window.setPortalLoaderProgress?.(100, 'Done!');
        bgForegroundCanvas = nextFg;
        bgMaskKey = currentKey;
        bgMaskEngine = usedEngine;
        studioEditsDirty = true;
        if (statusEl) {
            statusEl.innerHTML = usedEngine === 'rmbg'
                ? '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>HD background applied</span>'
                : '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Background applied</span>';
        }
        syncPassportHdCutoutUI();
        drawStudioPreview();
    } catch (err) {
        if (mySeq !== _bgApplySeq) return;
        passportBgColor = '';
        updatePassportBgButtonsUI('');
        syncPassportHdCutoutUI();
        if (statusEl) {
            const errSpan = document.createElement('span');
            errSpan.className = 'text-danger';
            errSpan.textContent = err?.message || 'Background change failed.';
            statusEl.replaceChildren(errSpan);
        }
    } finally {
        if (mySeq === _bgApplySeq) {
            rmbgActiveStatusEl = null;
            window.hidePortalLoader?.();
        }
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
    _faceDetectSeq++;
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
    _faceDetectSeq++;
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

let _faceDetScriptPromise = null;
let _faceDetInitPromise = null;
let _faceDetectorInstance = null;
let _faceDetReady = false;
let _faceDetQueue = Promise.resolve();
let _faceDetPendingResolve = null;
let _faceDetectSeq = 0;

function getPassportTargetAspectRatio() {
    const w = Math.max(1, Number({{ (float) ($passportCfg['photo_width_mm'] ?? 35) }}));
    const h = Math.max(1, Number({{ (float) ($passportCfg['photo_height_mm'] ?? 45) }}));
    return w / h;
}

function ensurePassportFaceDetector() {
    if (_faceDetectorInstance && _faceDetReady) return Promise.resolve(_faceDetectorInstance);
    if (_faceDetInitPromise) return _faceDetInitPromise;

    _faceDetInitPromise = (async () => {
        try {
            if (typeof window.FaceDetection !== 'function') {
                if (!_faceDetScriptPromise) {
                    _faceDetScriptPromise = new Promise((resolve, reject) => {
                        const s = document.createElement('script');
                        s.src = 'https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/face_detection.js';
                        s.crossOrigin = 'anonymous';
                        s.async = true;
                        s.onload = resolve;
                        s.onerror = () => {
                            _faceDetScriptPromise = null;
                            reject(new Error('Face detection script failed to load.'));
                        };
                        document.head.appendChild(s);
                    });
                }
                await _faceDetScriptPromise;
            }
            if (!_faceDetectorInstance) {
                const detector = new window.FaceDetection({
                    locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/${file}`,
                });
                detector.setOptions({
                    model: 'short',
                    minDetectionConfidence: 0.5,
                });
                detector.onResults((results) => {
                    _faceDetReady = true;
                    if (_faceDetPendingResolve) {
                        const fn = _faceDetPendingResolve;
                        _faceDetPendingResolve = null;
                        fn(results?.detections || []);
                    }
                });
                _faceDetectorInstance = detector;
            }
            if (typeof _faceDetectorInstance.initialize === 'function') {
                await _faceDetectorInstance.initialize();
                _faceDetReady = true;
            }
            return _faceDetectorInstance;
        } catch (err) {
            _faceDetInitPromise = null;
            _faceDetectorInstance = null;
            throw err;
        }
    })();

    return _faceDetInitPromise;
}

function extractNormalizedFaceBox(det) {
    if (!det) return null;
    if (det.boundingBox && Number.isFinite(det.boundingBox.width) && Number.isFinite(det.boundingBox.height)) {
        return {
            xCenter: Number(det.boundingBox.xCenter),
            yCenter: Number(det.boundingBox.yCenter),
            width: Number(det.boundingBox.width),
            height: Number(det.boundingBox.height),
        };
    }
    const rel = det.locationData?.relativeBoundingBox;
    if (rel && Number.isFinite(rel.width) && Number.isFinite(rel.height)) {
        return {
            xCenter: Number(rel.xMin) + Number(rel.width) / 2,
            yCenter: Number(rel.yMin) + Number(rel.height) / 2,
            width: Number(rel.width),
            height: Number(rel.height),
        };
    }
    return null;
}

async function detectPrimaryFaceNorm(rawCanvas, timeoutMs) {
    const maxDim = 512;
    const scale = Math.min(1, maxDim / Math.max(rawCanvas.width, rawCanvas.height));
    const inputCanvas = document.createElement('canvas');
    inputCanvas.width = Math.max(64, Math.round(rawCanvas.width * scale));
    inputCanvas.height = Math.max(64, Math.round(rawCanvas.height * scale));
    inputCanvas.getContext('2d').drawImage(rawCanvas, 0, 0, inputCanvas.width, inputCanvas.height);

    // Fast path: native browser FaceDetector (0 KB download, ~10 ms) when supported
    if (typeof window.FaceDetector === 'function') {
        try {
            const nativeDet = new window.FaceDetector({ fastMode: true, maxDetectedFaces: 3 });
            const nativeFaces = await nativeDet.detect(inputCanvas);
            if (Array.isArray(nativeFaces) && nativeFaces.length > 0) {
                let bestNative = null;
                let bestArea = 0;
                for (const nf of nativeFaces) {
                    const bb = nf?.boundingBox;
                    if (!bb || !bb.width || !bb.height) continue;
                    const normBox = {
                        xCenter: (bb.x + bb.width / 2) / inputCanvas.width,
                        yCenter: (bb.y + bb.height / 2) / inputCanvas.height,
                        width: bb.width / inputCanvas.width,
                        height: bb.height / inputCanvas.height,
                    };
                    if (normBox.width <= 0.04 || normBox.height <= 0.04) continue;
                    const area = normBox.width * normBox.height;
                    if (area > bestArea) {
                        bestArea = area;
                        bestNative = normBox;
                    }
                }
                if (bestNative) return bestNative;
            }
        } catch (_) {
            // Fall through to MediaPipe Face Detection
        }
    }

    const wasReady = _faceDetReady;
    const effectiveTimeout = Number.isFinite(timeoutMs) ? timeoutMs : (wasReady ? 4500 : 7000);
    const detector = await Promise.race([
        ensurePassportFaceDetector(),
        new Promise((_, reject) => setTimeout(() => reject(new Error('Face detector load timeout')), effectiveTimeout)),
    ]);

    const detections = await new Promise((resolve, reject) => {
        _faceDetQueue = _faceDetQueue.then(() => new Promise((stepDone) => {
            let settled = false;
            const timer = setTimeout(() => {
                if (settled) return;
                settled = true;
                if (_faceDetPendingResolve) _faceDetPendingResolve = null;
                resolve([]);
                stepDone();
            }, effectiveTimeout);
            _faceDetPendingResolve = (dets) => {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                resolve(dets);
                stepDone();
            };
            Promise.resolve(detector.send({ image: inputCanvas })).catch((err) => {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (_faceDetPendingResolve) _faceDetPendingResolve = null;
                reject(err);
                stepDone();
            });
        }));
    });

    let best = null;
    let bestArea = 0;
    for (const det of (detections || [])) {
        const box = extractNormalizedFaceBox(det);
        if (!box || box.width <= 0.04 || box.height <= 0.04) continue;
        const area = box.width * box.height;
        if (area > bestArea) {
            bestArea = area;
            best = box;
        }
    }
    return best;
}

function computePassportCropFromFace(faceBox, imgW, imgH, targetRatio) {
    if (!faceBox || imgW <= 0 || imgH <= 0) return null;
    const ratio = Math.max(0.4, Math.min(2.0, Number(targetRatio) || (35 / 45)));
    const faceCx = faceBox.xCenter * imgW;
    const faceCy = faceBox.yCenter * imgH;
    const faceW = faceBox.width * imgW;
    const faceH = faceBox.height * imgH;

    let cropH = Math.max(faceH * 2.20, (faceW / ratio) * 1.55);
    let cropW = cropH * ratio;

    if (cropH > imgH) {
        cropH = imgH;
        cropW = cropH * ratio;
    }
    if (cropW > imgW) {
        cropW = imgW;
        cropH = cropW / ratio;
    }
    if (cropW < imgW * 0.08 || cropH < imgH * 0.08) {
        return null;
    }

    let x = faceCx - cropW / 2;
    // Place face center around 50% so head/hair get generous top headroom while keeping shoulders visible
    let y = faceCy - cropH * 0.50;

    x = Math.max(0, Math.min(imgW - cropW, x));
    y = Math.max(0, Math.min(imgH - cropH, y));

    return {
        x: x / imgW,
        y: y / imgH,
        w: cropW / imgW,
        h: cropH / imgH,
    };
}

function setAutoFaceStatusHint(message, tone = 'success', autoClearMs = 3000) {
    const st = document.getElementById('studioStatus');
    if (!st) return;
    if (st.dataset.faceHint !== '1' && st.textContent.trim() !== '') return;
    if (!message) {
        if (st.dataset.faceHint === '1') {
            st.innerHTML = '';
            delete st.dataset.faceHint;
        }
        return;
    }
    const span = document.createElement('span');
    span.className = tone === 'muted' ? 'text-muted' : (tone === 'info' ? 'text-primary' : 'text-success fw-semibold');
    span.textContent = message;
    st.replaceChildren(span);
    st.dataset.faceHint = '1';
    if (autoClearMs > 0) {
        const token = String(Date.now() + Math.random());
        st.dataset.faceHintToken = token;
        st.dataset.faceHintText = message;
        setTimeout(() => {
            if (st.dataset.faceHint === '1' && st.dataset.faceHintToken === token && st.textContent.trim() === st.dataset.faceHintText) {
                st.innerHTML = '';
                delete st.dataset.faceHint;
                delete st.dataset.faceHintToken;
                delete st.dataset.faceHintText;
            }
        }, autoClearMs);
    }
}

async function autoCenterPassportFace(options = {}) {
    const silent = options.silent !== false;
    if (window.activeTopPrintMode !== 'passport_photo' || !originalImage) return false;
    const mySeq = ++_faceDetectSeq;
    if (!silent) {
        setAutoFaceStatusHint('Detecting face & centering...', 'info', 0);
    }
    try {
        const raw = getRawOrientedCanvas();
        const faceBox = await detectPrimaryFaceNorm(raw);
        if (mySeq !== _faceDetectSeq || !originalImage || window.activeTopPrintMode !== 'passport_photo') {
            return false;
        }
        if (silent && manualCropNorm) {
            return false;
        }
        if (!faceBox) {
            if (!silent) {
                setAutoFaceStatusHint('No face detected — standard centered crop applied.', 'muted', 3200);
            }
            return false;
        }
        const cropBox = computePassportCropFromFace(faceBox, raw.width, raw.height, getPassportTargetAspectRatio());
        if (!cropBox) {
            if (!silent) {
                setAutoFaceStatusHint('Standard centered crop applied.', 'muted', 2500);
            }
            return false;
        }
        manualCropNorm = cropBox;
        autoCropped = false;
        studioEditsDirty = true;
        drawStudioPreview();
        setAutoFaceStatusHint('Face auto-centered for passport photo.', 'success', 3200);
        return true;
    } catch (_) {
        if (mySeq === _faceDetectSeq && !silent) {
            setAutoFaceStatusHint('Standard centered crop applied.', 'muted', 2500);
        }
        return false;
    }
}

function applyAutoCrop() {
    _faceDetectSeq++;
    setCropUiActive(false);
    manualCropNorm = null;
    autoCropped = true;
    drawStudioPreview();
    if (window.activeTopPrintMode === 'passport_photo' && originalImage) {
        autoCenterPassportFace({ silent: false });
    }
}

function rotateImage() {
    _faceDetectSeq++;
    setCropUiActive(false);
    rotationDeg = (rotationDeg + 90) % 360;
    manualCropNorm = null;
    bgForegroundCanvas = null;
    bgMaskEngine = '';
    syncPassportHdCutoutUI();
    studioEditsDirty = true;
    if (passportBgColor) {
        applyPassportBg(passportBgColor);
        return;
    }
    drawStudioPreview();
}

function flipImage() {
    _faceDetectSeq++;
    setCropUiActive(false);
    flipH = !flipH;
    manualCropNorm = null;
    bgForegroundCanvas = null;
    bgMaskEngine = '';
    syncPassportHdCutoutUI();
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

let _studioPreviewRafId = null;
function scheduleStudioPreview() {
    if (_studioPreviewRafId) return;
    _studioPreviewRafId = requestAnimationFrame(() => {
        _studioPreviewRafId = null;
        drawStudioPreview();
    });
}

function onAdjustmentChange() {
    brightnessPct = parseInt(document.getElementById('studioBrightness').value || '100', 10);
    contrastPct = parseInt(document.getElementById('studioContrast').value || '100', 10);
    document.getElementById('brightnessVal').textContent = brightnessPct + '%';
    document.getElementById('contrastVal').textContent = contrastPct + '%';
    updateLightingSummaryPill();
    studioEditsDirty = true;
    scheduleStudioPreview();
}

function resetStudio(skipCalc = false) {
    _faceDetectSeq++;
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
    bgMaskEngine = '';
    studioEditsDirty = false;
    updatePassportBgButtonsUI('');
    syncPassportHdCutoutUI();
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
    const rawExportCanvas = (isPassportGrid && originalImage) ? getWorkingImageCanvas() : canvas;
    const btn = document.getElementById('applyEditBtn');
    const st = document.getElementById('studioStatus');
    btn.disabled = true;
    st.innerHTML = '<span class="text-primary">Saving edited print sheet...</span>';

    // Flatten onto white background and export high-quality JPEG (~10x smaller than PNG for fast mobile uploads)
    const exportCanvas = document.createElement('canvas');
    exportCanvas.width = rawExportCanvas.width;
    exportCanvas.height = rawExportCanvas.height;
    const exCtx = exportCanvas.getContext('2d');
    exCtx.fillStyle = '#ffffff';
    exCtx.fillRect(0, 0, exportCanvas.width, exportCanvas.height);
    exCtx.drawImage(rawExportCanvas, 0, 0);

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
                if (uploadedDocId && uploadedDocToken) {
                    formData.append('replace_document_id', String(uploadedDocId));
                    formData.append('replace_upload_token', String(uploadedDocToken));
                }
                formData.append('file', blob, 'edited-print-sheet.jpg');

                const res = await fetch(`${API_BASE}/documents/upload`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: formData,
                });
                const data = await parseApiJsonSafely(res, 'Save failed');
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
        }, 'image/jpeg', 0.93);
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

// Shared client-side image optimizer (supports resize, JPEG compress, and 0/90/180/270 rotation)
window.optimizeUploadImageFile = async function (file, opts = {}) {
    if (!file || !String(file.type || '').startsWith('image/')) return file;
    const maxSide = Number(opts.maxSide || 2000);
    const targetQuality = Number(opts.quality || 0.92);
    const skipMaxBytes = Number(opts.skipMaxBytes ?? 450 * 1024);
    const rotationDeg = ((Number(opts.rotationDeg || 0) % 360) + 360) % 360;
    const isAlreadyCompact = file.size <= skipMaxBytes;
    const baseName = String(file.name || 'photo').replace(/\.[^/.]+$/, '') || 'photo';

    const encodeToJpg = (source, srcW, srcH) => new Promise((resolve) => {
        const rotated = rotationDeg === 90 || rotationDeg === 270;
        const rawW = rotated ? srcH : srcW;
        const rawH = rotated ? srcW : srcH;
        const scale = Math.min(1, maxSide / Math.max(rawW, rawH));
        if (rotationDeg === 0 && scale >= 1 && isAlreadyCompact) {
            resolve(file);
            return;
        }
        const outW = Math.max(1, Math.round(rawW * scale));
        const outH = Math.max(1, Math.round(rawH * scale));
        const canvas = document.createElement('canvas');
        canvas.width = outW;
        canvas.height = outH;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, outW, outH);
        ctx.save();
        ctx.translate(outW / 2, outH / 2);
        if (rotationDeg !== 0) {
            ctx.rotate((rotationDeg * Math.PI) / 180);
        }
        const drawW = Math.max(1, Math.round(srcW * scale));
        const drawH = Math.max(1, Math.round(srcH * scale));
        ctx.drawImage(source, -drawW / 2, -drawH / 2, drawW, drawH);
        ctx.restore();
        canvas.toBlob((blob) => {
            if (!blob || (rotationDeg === 0 && scale >= 1 && blob.size >= file.size)) {
                resolve(file);
                return;
            }
            resolve(new File([blob], `${baseName}.jpg`, { type: 'image/jpeg' }));
        }, 'image/jpeg', targetQuality);
    });

    if (typeof window.createImageBitmap === 'function') {
        let bitmap = null;
        try {
            bitmap = await window.createImageBitmap(file, { imageOrientation: 'from-image' });
            return await encodeToJpg(bitmap, bitmap.width, bitmap.height);
        } catch (_) {
            // Fall through to Image decode fallback
        } finally {
            try { bitmap?.close?.(); } catch (_) {}
        }
    }

    return new Promise((resolve) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();
        img.onload = async () => {
            try {
                const optimized = await encodeToJpg(img, img.naturalWidth || img.width, img.naturalHeight || img.height);
                resolve(optimized);
            } catch (_) {
                resolve(file);
            } finally {
                URL.revokeObjectURL(objectUrl);
            }
        };
        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(file);
        };
        img.src = objectUrl;
    });
};

// Passport photo wrapper (max 1500px JPEG)
window.optimizePassportUploadFile = function (file, maxSide = 1500, targetQuality = 0.90) {
    return window.optimizeUploadImageFile(file, { maxSide, quality: targetQuality, skipMaxBytes: 450 * 1024 });
};

// Friendly offline / dropped connection check before network actions
window.ensurePortalOnline = function (statusEl = null) {
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        const msg = 'No internet connection detected. Please check your mobile data / Wi-Fi and try again.';
        if (statusEl) {
            const span = document.createElement('span');
            span.className = 'text-danger fw-semibold';
            span.textContent = msg;
            statusEl.replaceChildren(span);
            statusEl.classList.remove('d-none');
        }
        return false;
    }
    return true;
};

window.copyTextWithFeedback = async function (text, btnEl = null) {
    const value = String(text || '').trim();
    if (!value) return false;
    let copied = false;
    try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(value);
            copied = true;
        }
    } catch (_) {}
    if (!copied) {
        try {
            const ta = document.createElement('textarea');
            ta.value = value;
            ta.setAttribute('readonly', 'readonly');
            ta.style.cssText = 'position:fixed;top:-9999px;opacity:0;';
            document.body.appendChild(ta);
            ta.select();
            copied = document.execCommand('copy');
            document.body.removeChild(ta);
        } catch (_) {}
    }
    if (copied && btnEl) {
        if (!btnEl.dataset.origHtml) {
            btnEl.dataset.origHtml = btnEl.innerHTML;
        }
        if (btnEl._copyTimer) clearTimeout(btnEl._copyTimer);
        btnEl.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
        btnEl.classList.add('btn-success', 'text-white');
        btnEl.classList.remove('btn-outline-dark');
        btnEl._copyTimer = setTimeout(() => {
            btnEl.innerHTML = btnEl.dataset.origHtml;
            btnEl.classList.remove('btn-success', 'text-white');
            btnEl.classList.add('btn-outline-dark');
            btnEl._copyTimer = null;
        }, 2000);
    }
    return copied;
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
        syncMultiPageOptionsVisibility();
        return;
    }

    box?.classList.add('d-none');
    listEl.classList.remove('d-none');
    listEl.innerHTML = '';
    const defaultModeNow = document.getElementById('printMode')?.value || DEFAULT_SHOP_PRINT_MODE || 'bw';
    window.uploadedDocs.forEach((docItem, idx) => {
        if (!docItem.print_mode) {
            docItem.print_mode = defaultModeNow;
        }
        const itemMode = docItem.print_mode === 'color' ? 'color' : 'bw';
        const row = document.createElement('div');
        row.className = 'multi-doc-row p-2 rounded-3 bg-light border d-flex flex-column gap-2';

        const topRow = document.createElement('div');
        topRow.className = 'd-flex justify-content-between align-items-center gap-2 min-w-0';

        const infoCol = document.createElement('div');
        infoCol.className = 'doc-info-col';
        const nameEl = document.createElement('div');
        nameEl.className = 'small fw-semibold doc-name-text';
        nameEl.textContent = docItem.original_name || 'Document';
        nameEl.title = docItem.original_name || 'Document';
        const pagesEl = document.createElement('div');
        pagesEl.className = 'text-muted';
        pagesEl.style.fontSize = '0.72rem';
        pagesEl.innerHTML = 'Pages: ';
        const pagesStrong = document.createElement('strong');
        pagesStrong.textContent = String(docItem.page_count || 1);
        pagesEl.appendChild(pagesStrong);
        infoCol.append(nameEl, pagesEl);

        const actionsCol = document.createElement('div');
        actionsCol.className = 'd-flex align-items-center gap-1 flex-shrink-0';
        const previewA = document.createElement('a');
        previewA.href = docItem.preview_url || '#';
        previewA.target = '_blank';
        previewA.className = 'btn btn-outline-primary btn-sm py-0 px-2 rounded-pill';
        previewA.textContent = 'Preview';
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-outline-danger btn-sm py-0 px-2 rounded-pill';
        removeBtn.dataset.idx = String(idx);
        removeBtn.title = 'Remove';
        removeBtn.innerHTML = '&times;';
        actionsCol.append(previewA, removeBtn);
        topRow.append(infoCol, actionsCol);

        const modeRow = document.createElement('div');
        modeRow.className = 'd-flex justify-content-between align-items-center gap-2 pt-1 border-top';
        const modeHint = document.createElement('span');
        modeHint.className = 'text-muted';
        modeHint.style.fontSize = '0.7rem';
        modeHint.textContent = 'Print Mode:';

        const pill = document.createElement('div');
        pill.className = 'doc-mode-pill';
        pill.setAttribute('role', 'group');
        pill.setAttribute('aria-label', 'File print mode');

        const bwBtn = document.createElement('button');
        bwBtn.type = 'button';
        bwBtn.textContent = 'B&W';
        bwBtn.className = itemMode === 'bw' ? 'is-bw-active' : '';
        bwBtn.addEventListener('click', () => {
            if (docItem.print_mode === 'bw') return;
            docItem.print_mode = 'bw';
            bwBtn.className = 'is-bw-active';
            colorBtn.className = '';
            calculatePrice();
        });

        const colorBtn = document.createElement('button');
        colorBtn.type = 'button';
        colorBtn.textContent = 'Color';
        colorBtn.className = itemMode === 'color' ? 'is-color-active' : '';
        colorBtn.addEventListener('click', () => {
            if (docItem.print_mode === 'color') return;
            docItem.print_mode = 'color';
            colorBtn.className = 'is-color-active';
            bwBtn.className = '';
            calculatePrice();
        });

        pill.append(bwBtn, colorBtn);
        modeRow.append(modeHint, pill);

        row.append(topRow, modeRow);
        removeBtn.addEventListener('click', async () => {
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
    syncMultiPageOptionsVisibility();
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
    if (!window.ensurePortalOnline?.(status)) return;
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

        const isPassportImageUpload = window.activeTopPrintMode === 'passport_photo' && file.type.startsWith('image/');
        if (isPassportImageUpload) {
            status.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Optimizing photo for fast upload...</span>';
            file = await window.optimizePassportUploadFile(file);
        } else if (file.type.startsWith('image/') && typeof window.optimizeUploadImageFile === 'function') {
            status.innerHTML = '<span class="text-primary"><span class="spinner-border spinner-border-sm me-1"></span>Optimizing image for fast upload...</span>';
            file = await window.optimizeUploadImageFile(file, { maxSide: 2000, quality: 0.92, skipMaxBytes: 800 * 1024 });
        }
        let passportImgReadyPromise = Promise.resolve();

        if (file.type.startsWith('image/')) {
            passportImgReadyPromise = new Promise((resolveImg) => {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = new Image();
                    img.onload = () => {
                        originalImage = img;
                        document.getElementById('editStudioCard').classList.remove('d-none');
                        resetStudio(true);
                        window.setStudioAccordionState('passportBg', window.activeTopPrintMode === 'passport_photo');
                        window.setStudioAccordionState('lightingClarity', false);
                        resolveImg(true);
                    };
                    img.onerror = () => resolveImg(false);
                    img.src = ev.target.result;
                };
                reader.onerror = () => resolveImg(false);
                reader.readAsDataURL(file);
            });
        } else {
            document.getElementById('editStudioCard').classList.add('d-none');
            originalImage = null;
        }

        const formData = new FormData();
        formData.append('shop_slug', shopSlug);
        formData.append('upload_mode', window.activeTopPrintMode === 'passport_photo' ? 'passport_photo' : 'standard');
        formData.append('file', file);

        window.showPortalLoader?.(
            'Please Wait...',
            isNeedsConvert
                ? 'Converting photo & uploading...'
                : (isPassportImageUpload ? 'Uploading photo & preparing face auto-center...' : 'Uploading & preparing your document...')
        );
        if (isPassportImageUpload && !_faceDetReady && typeof window.FaceDetector !== 'function') {
            window.setPortalLoaderProgress?.(null, 'Loading AI face detector...', 'Uploading photo & preparing face auto-center');
            ensurePassportFaceDetector().catch(() => {});
        }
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
            if (isPassportImageUpload) {
                await passportImgReadyPromise;
                if (typeof onPassportCountChange === 'function') {
                    const pSelNow = document.getElementById('passportCount');
                    if (pSelNow && (!pSelNow.value || pSelNow.value === '0') && pSelNow.options.length > 1) {
                        const twoOpt = Array.from(pSelNow.options).find(o => o.value === '2');
                        pSelNow.value = twoOpt ? '2' : pSelNow.options[1].value;
                        onPassportCountChange(false, true);
                    } else {
                        onPassportCountChange(true, true);
                    }
                }
                if (originalImage) {
                    if (!_faceDetReady && typeof window.FaceDetector !== 'function') {
                        window.updatePortalLoaderText?.('Detecting Face...', 'First-time setup — saved in browser');
                        window.setPortalLoaderProgress?.(null, 'Loading AI face detector...');
                    } else {
                        window.updatePortalLoaderText?.('Detecting Face...', 'Auto-centering your face...');
                    }
                    await autoCenterPassportFace({ silent: true });
                }
            } else if (window.activeTopPrintMode === 'passport_photo' && typeof onPassportCountChange === 'function') {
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
            if (isPassportImageUpload) {
                schedulePassportBgSilentPreload();
            }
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
            if (file.type.startsWith('image/') && typeof window.optimizeUploadImageFile === 'function') {
                file = await window.optimizeUploadImageFile(file, { maxSide: 2000, quality: 0.92, skipMaxBytes: 800 * 1024 });
            }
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

function setPriceSkeletonLoading(isLoading) {
    const totalEl = document.getElementById('summaryTotal');
    const sidesEl = document.getElementById('summarySides');
    const sheetsEl = document.getElementById('summarySheets');
    const extrasEl = document.getElementById('summaryExtras');
    const payBtn = document.getElementById('payNowBtn');
    if (isLoading) {
        if (totalEl) {
            totalEl.dataset.pkPriceLoading = '1';
            totalEl.innerHTML = '<span class="price-skeleton-total" aria-label="Calculating price"></span>';
        }
        if (sidesEl) sidesEl.innerHTML = '<span class="price-skeleton-line"></span>';
        if (sheetsEl) sheetsEl.innerHTML = '<span class="price-skeleton-line" style="width: 66px;"></span>';
        if (extrasEl) extrasEl.innerHTML = '<span class="price-skeleton-line" style="width: 108px;"></span>';
        if (payBtn) payBtn.disabled = true;
    } else if (totalEl) {
        delete totalEl.dataset.pkPriceLoading;
    }
}

let _priceCalcDebounceTimer = null;
function schedulePriceCalculation(delayMs = 260) {
    if (uploadedDocId) {
        setPriceSkeletonLoading(true);
    }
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

window._appliedCouponCode = '';
window._validatingCoupon = false;

function setCouponFeedback(type, message) {
    const el = document.getElementById('couponFeedback');
    const clearBtn = document.getElementById('couponClearBtn');
    if (clearBtn) {
        clearBtn.classList.toggle('d-none', !window._appliedCouponCode && !(document.getElementById('couponCode')?.value || '').trim());
    }
    if (!el) return;
    if (!message) {
        el.textContent = '';
        el.className = 'small mt-1 d-none';
        return;
    }
    el.className = `small mt-1 fw-semibold ${type === 'success' ? 'text-success' : (type === 'error' ? 'text-danger' : 'text-muted')}`;
    el.textContent = message;
}

async function applyCouponAction() {
    const input = document.getElementById('couponCode');
    const btn = document.getElementById('couponApplyBtn');
    const code = (input?.value || '').trim().toUpperCase();
    if (input) input.value = code;
    if (!code) {
        window._appliedCouponCode = '';
        setCouponFeedback('', '');
        if (uploadedDocId) await calculatePrice();
        return;
    }
    if (!uploadedDocId) {
        window._appliedCouponCode = code;
        setCouponFeedback('muted', `Coupon "${code}" ready — upload a file to apply.`);
        return;
    }
    window._appliedCouponCode = code;
    window._validatingCoupon = true;
    const origLabel = btn?.textContent || 'Apply';
    if (btn) {
        btn.disabled = true;
        btn.textContent = '...';
    }
    try {
        await calculatePrice();
    } finally {
        window._validatingCoupon = false;
        if (btn) {
            btn.disabled = false;
            btn.textContent = origLabel;
        }
    }
}

async function clearCouponAction() {
    const input = document.getElementById('couponCode');
    if (input) input.value = '';
    window._appliedCouponCode = '';
    setCouponFeedback('', '');
    if (uploadedDocId) await calculatePrice();
}

document.getElementById('couponApplyBtn')?.addEventListener('click', applyCouponAction);
document.getElementById('couponClearBtn')?.addEventListener('click', clearCouponAction);
document.getElementById('couponCode')?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        applyCouponAction();
    }
});
document.getElementById('couponCode')?.addEventListener('input', () => {
    const val = (document.getElementById('couponCode')?.value || '').trim();
    const clearBtn = document.getElementById('couponClearBtn');
    if (clearBtn) clearBtn.classList.toggle('d-none', !val && !window._appliedCouponCode);
    if (!val && window._appliedCouponCode) {
        window._appliedCouponCode = '';
        setCouponFeedback('', '');
        if (uploadedDocId) calculatePrice();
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
    if (sTotal) {
        setPriceSkeletonLoading(false);
        sTotal.textContent = '₹0.00';
    }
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
    setPriceSkeletonLoading(true);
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
        coupon_code: window._appliedCouponCode || null,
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
        const calcResults = await Promise.all(docsToCalc.map(async (docItem) => {
            const docPrintMode = (docsToCalc.length > 1 && docItem.print_mode) ? docItem.print_mode : payload.print_mode;
            const docColorPages = (docsToCalc.length > 1 && Number(docItem.page_count || 1) <= 1) ? null : payload.color_pages;
            const res = await fetch(`${API_BASE}/orders/calculate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    ...payload,
                    print_mode: docPrintMode,
                    color_pages: docColorPages,
                    document_id: docItem.id,
                    upload_token: docItem.upload_token,
                    clamp_color_pages: docsToCalc.length > 1,
                }),
            });
            const data = await parseApiJsonSafely(res, 'Unable to calculate price.');
            return { res, data };
        }));
        if (mySeq !== priceCalcSeq) return;

        for (const { res, data } of calcResults) {
            if (!res.ok || !data.success) {
                const errMsg = data.message || 'Unable to calculate price.';
                if (payload.coupon_code && /coupon/i.test(errMsg)) {
                    const rejectedCode = payload.coupon_code;
                    window._appliedCouponCode = '';
                    setCouponFeedback('error', `Coupon "${rejectedCode}": ${errMsg}`);
                    await calculatePrice();
                    return;
                }
                resetPriceSummaryOnError(errBox, errMsg);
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
        if (payload.coupon_code) {
            if (totalDiscount > 0) {
                setCouponFeedback('success', `✓ "${payload.coupon_code}" applied — Saved ₹${totalDiscount.toFixed(2)}!`);
            } else {
                setCouponFeedback('muted', `"${payload.coupon_code}" applied (₹0.00 discount).`);
            }
        }
        const totalEl = document.getElementById('summaryTotal');
        setPriceSkeletonLoading(false);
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
    const hasTotal = totalIsReady();
    function totalIsReady() {
        const el = document.getElementById('summaryTotal');
        if (!el || el.dataset.pkPriceLoading === '1') return false;
        return (el.textContent || '₹0.00') !== '₹0.00';
    }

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

function copyCashPrintCode(btnEl = null) {
    const code = document.getElementById('cashPrintCode')?.textContent || '';
    if (code) window.copyTextWithFeedback?.(code, btnEl);
}

const payNowBtnEl = document.getElementById('payNowBtn');
if (payNowBtnEl) payNowBtnEl.addEventListener('click', async () => {
    if (!uploadedDocId) return;
    const btn = document.getElementById('payNowBtn');
    const errBox = document.getElementById('priceError');
    if (!window.ensurePortalOnline?.(errBox)) return;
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
        coupon_code: window._appliedCouponCode || null,
        payment_mode: paymentMode,
    };

    const isMultiStandard = (window.activeTopPrintMode === 'standard' || window.activeTopPrintMode === 'pdf') && window.uploadedDocs.length > 1;
    const orderPayload = isMultiStandard
        ? {
            ...payload,
            documents: window.uploadedDocs.map((d) => ({
                document_id: d.id,
                upload_token: d.upload_token,
                print_mode: d.print_mode || payload.print_mode,
            })),
        }
        : payload;

    const orderSig = JSON.stringify(orderPayload);
    if (window._pendingOrderSig !== orderSig || !window._pendingOrderIdemKey) {
        window._pendingOrderSig = orderSig;
        const rand = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : `${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
        window._pendingOrderIdemKey = `ep-${rand}`.slice(0, 100);
    }
    orderPayload.idempotency_key = window._pendingOrderIdemKey;

    window.showPortalLoader?.('Please Wait...', paymentMode === 'cash' ? 'Creating your cash print order...' : 'Creating your order & opening payment...');
    let res, json;
    try {
        res = await fetch(`${API_BASE}/orders`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Idempotency-Key': window._pendingOrderIdemKey,
            },
            body: JSON.stringify(orderPayload),
        });
        json = await parseApiJsonSafely(res, 'Could not initiate order.');
    } catch (netErr) {
        window.hidePortalLoader?.();
        errBox.textContent = netErr?.message || 'Network error initiating order. Please try again.';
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
    window._pendingOrderSig = null;
    window._pendingOrderIdemKey = null;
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
        const cashfree = Cashfree({ mode: d.cashfree_mode || DEFAULT_CASHFREE_MODE || 'production' });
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
                const verifyJson = await parseApiJsonSafely(verifyRes, 'Cashfree payment verification failed.');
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
                errBox.textContent = vErr?.message || 'Payment verification network error.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
            }
        }).catch((cfErr) => {
            window.hidePortalLoader?.();
            errBox.textContent = cfErr?.message || 'Cashfree checkout could not be opened. Please try again.';
            errBox.classList.remove('d-none');
            btn.disabled = false;
        });
        return;
    }

    if ((d.gateway || ACTIVE_PAYMENT_GATEWAY) !== 'razorpay') {
        window.hidePortalLoader?.();
        errBox.textContent = 'Payment gateway mismatch. Please refresh the page and try again.';
        errBox.classList.remove('d-none');
        btn.disabled = false;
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
                const verifyJson = await parseApiJsonSafely(verifyRes, 'Payment verification failed.');
                if (verifyRes.ok && verifyJson.success) {
                    window.location.href = verifyJson.data.tracking_url;
                } else {
                    window.hidePortalLoader?.();
                    errBox.textContent = verifyJson.message || 'Payment verification failed.';
                    errBox.classList.remove('d-none');
                    btn.disabled = false;
                }
            } catch (vErr) {
                window.hidePortalLoader?.();
                errBox.textContent = vErr?.message || 'Payment verification network error.';
                errBox.classList.remove('d-none');
                btn.disabled = false;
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
                    if (st) {
                        const errSpan = document.createElement('span');
                        errSpan.className = 'text-danger';
                        errSpan.textContent = err?.message || 'Could not load Macro Print module.';
                        st.replaceChildren(errSpan);
                    }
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
                    if (st) {
                        const errSpan = document.createElement('span');
                        errSpan.className = 'text-danger';
                        errSpan.textContent = err?.message || 'Could not load Aadhar/PAN module.';
                        st.replaceChildren(errSpan);
                    }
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
        if (typeof bgMaskEngine !== 'undefined') bgMaskEngine = '';
        if (typeof passportBgColor !== 'undefined') passportBgColor = '';
        if (typeof syncPassportHdCutoutUI === 'function') syncPassportHdCutoutUI();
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
        const cpEl = document.getElementById('couponCode');
        if (cpEl) cpEl.value = '';
        window._appliedCouponCode = '';
        if (typeof setCouponFeedback === 'function') setCouponFeedback('', '');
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
        if (sTotal) {
        setPriceSkeletonLoading(false);
        sTotal.textContent = '₹0.00';
    }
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
        <div id="pkPortalLoaderProgressWrap" class="pk-loader-progress-wrap d-none">
            <div class="pk-loader-progress-meta">
                <span id="pkPortalLoaderProgressLabel">Working...</span>
                <span id="pkPortalLoaderPct">0%</span>
            </div>
            <div class="pk-loader-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="pkPortalLoaderProgressBar" class="pk-loader-progress-bar"></div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    let depth = 0;
    const overlay = () => document.getElementById('pkPortalLoader');
    const titleEl = () => document.getElementById('pkPortalLoaderTitle');
    const subEl = () => document.getElementById('pkPortalLoaderSub');
    const progWrap = () => document.getElementById('pkPortalLoaderProgressWrap');
    const progBar = () => document.getElementById('pkPortalLoaderProgressBar');
    const progPct = () => document.getElementById('pkPortalLoaderPct');
    const progLbl = () => document.getElementById('pkPortalLoaderProgressLabel');

    window.setPortalLoaderProgress = function (percent, label, subtitle) {
        const wrap = progWrap();
        const bar = progBar();
        const pctEl = progPct();
        const lblEl = progLbl();
        if (!wrap || !bar) return;
        wrap.classList.remove('d-none');
        if (label !== undefined && lblEl) lblEl.textContent = label;
        if (subtitle !== undefined && subEl()) subEl().textContent = subtitle;
        if (percent === null || percent === undefined || Number.isNaN(Number(percent))) {
            bar.classList.add('is-indeterminate');
            if (pctEl) pctEl.textContent = '...';
            return;
        }
        const clamped = Math.max(0, Math.min(100, Math.round(Number(percent))));
        bar.classList.remove('is-indeterminate');
        bar.style.width = clamped + '%';
        bar.parentElement?.setAttribute('aria-valuenow', String(clamped));
        if (pctEl) pctEl.textContent = clamped + '%';
    };
    window.resetPortalLoaderProgress = function () {
        const wrap = progWrap();
        const bar = progBar();
        const pctEl = progPct();
        if (wrap) wrap.classList.add('d-none');
        if (bar) {
            bar.classList.remove('is-indeterminate');
            bar.style.width = '0%';
            bar.parentElement?.setAttribute('aria-valuenow', '0');
        }
        if (pctEl) pctEl.textContent = '0%';
    };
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
            window.resetPortalLoaderProgress();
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
