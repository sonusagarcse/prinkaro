<section id="printing-journey-3d" class="pj3d-section" aria-label="3D Printing Workflow Story">
    <div class="container pj3d-intro text-center">
        <span class="pj3d-eyebrow">How It Works &bull; Interactive 3D Story</span>
        <h2 class="pj3d-main-title">Your Document. Your Phone. Your Print.</h2>
        <p class="pj3d-main-sub">Scan. Upload. Pay. Print.</p>
    </div>

    <div id="pj3dFlightPortal" class="pj3d-flight-portal" aria-hidden="true"></div>

    <div id="pj3dPinContainer" class="pj3d-pin-container">
        <div id="pj3dStage" class="pj3d-stage">
            <div class="container h-100 position-relative pj3d-overlay-wrap">
                <div class="row h-100 align-items-center g-0">
                    <!-- Story Copy Column -->
                    <div class="col-lg-5 pj3d-copy-col order-2 order-lg-1 text-center text-lg-start">
                        <article class="pj3d-step is-active" data-pj-step="0">
                            <span class="pj3d-step-tag">01 &bull; SCAN</span>
                            <h3 class="pj3d-step-title">Scan the Shop QR</h3>
                            <p class="pj3d-step-text">No app required. Just scan and start.</p>
                        </article>

                        <article class="pj3d-step" data-pj-step="1">
                            <span class="pj3d-step-tag">02 &bull; UPLOAD</span>
                            <h3 class="pj3d-step-title">Upload Your Document</h3>
                            <p class="pj3d-step-text">Upload PDF, JPG or PNG in seconds.</p>
                        </article>

                        <article class="pj3d-step" data-pj-step="2">
                            <span class="pj3d-step-tag">03 &bull; PAY</span>
                            <h3 class="pj3d-step-title">Pay Securely Online</h3>
                            <p class="pj3d-step-text">Your print job starts after payment verification.</p>
                        </article>

                        <article class="pj3d-step" data-pj-step="3">
                            <span class="pj3d-step-tag">04 &bull; PRINT</span>
                            <h3 class="pj3d-step-title">Your Print Is Ready!</h3>
                            <p class="pj3d-step-text">Fast, simple and completely automated.</p>
                        </article>

                        <article class="pj3d-step pj3d-step-cta" data-pj-step="4">
                            <span class="pj3d-step-tag">{{ strtoupper($brandName ?? 'EAZYPRYNT') }} PLATFORM</span>
                            <h3 class="pj3d-step-title">Printing Made Effortless.</h3>
                            <p class="pj3d-step-text mb-3">Everything your print business needs, in one platform.</p>
                            <div class="d-flex flex-wrap gap-2 pj3d-cta-actions justify-content-center justify-content-lg-start">
                                <a href="{{ route('register') }}" class="btn btn-emerald px-3 px-md-4 py-2">Get Started</a>
                                <a href="#compare" class="btn btn-clean-outline px-3 px-md-4 py-2">Explore Features</a>
                            </div>
                        </article>
                    </div>

                    <!-- Method 3: Layered 3D Product Composition Viewport -->
                    <div class="col-lg-7 pj3d-visual-col order-1 order-lg-2">
                        <div id="pj3dTargetSlot" class="pj3d-target-slot">
                            <div id="pj3dViewport" class="pj3d-viewport" aria-hidden="true">
                            <div class="pj3d-studio-glow"></div>
                            <div class="pj3d-floor-shadow"></div>

                            <!-- Layer 1: Counter QR Standee -->
                            <div id="pj3dStandee" class="pj3d-layer pj3d-standee">
                                <div class="pj3d-standee-card">
                                    <div class="pj3d-standee-head">{{ strtoupper($brandName ?? 'EAZYPRYNT') }}</div>
                                    <div class="pj3d-standee-qr">
                                        <i class="bi bi-qr-code"></i>
                                        <div id="pj3dScanLaser" class="pj3d-scan-laser"></div>
                                    </div>
                                    <div class="pj3d-standee-foot">SCAN TO PRINT</div>
                                </div>
                                <div class="pj3d-standee-base"></div>
                            </div>

                            <!-- Layer 2: Floating PDF Document + File Badges -->
                            <div id="pj3dDoc" class="pj3d-layer pj3d-doc">
                                <div class="pj3d-doc-sheet">
                                    <div class="pj3d-doc-top">
                                        <span class="badge bg-danger">PDF</span>
                                        <span class="fw-bold text-dark" style="font-size: 0.72rem;">admit_card.pdf</span>
                                    </div>
                                    <div class="pj3d-doc-lines">
                                        <span></span><span></span><span style="width: 65%"></span>
                                    </div>
                                    <div class="pj3d-doc-thumb">
                                        <i class="bi bi-file-earmark-check-fill text-success fs-4"></i>
                                        <div style="font-size: 0.65rem; font-weight: 700; color: #059669;">A4 &bull; Ready</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Layer 3: Sleek 3D Smartphone Hardware Mockup -->
                            <div id="pj3dPhone" class="pj3d-layer pj3d-phone">
                                <div class="pj3d-phone-bezel">
                                    <div class="pj3d-phone-island"></div>
                                    <div class="pj3d-phone-screen">
                                        <div class="pj3d-app-bar">
                                            <span><i class="bi bi-qr-code-scan me-1"></i>{{ $brandName ?? "EazyPrynt" }}</span>
                                            <span class="badge bg-success-subtle text-success" style="font-size: 0.58rem;">LIVE</span>
                                        </div>

                                        <!-- Screen State 0: Scan -->
                                        <div class="pj3d-ui pj3d-ui-0 is-visible" data-pj-ui="0">
                                            <div class="pj3d-cam-box">
                                                <div class="pj3d-cam-frame">
                                                    <div id="pj3dPhoneLaser" class="pj3d-phone-laser"></div>
                                                </div>
                                            </div>
                                            <div id="pj3dScanBadge" class="pj3d-ui-pill">Aligning Shop QR...</div>
                                        </div>

                                        <!-- Screen State 1: Upload -->
                                        <div class="pj3d-ui pj3d-ui-1" data-pj-ui="1">
                                            <div class="pj3d-file-card">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="fw-bold text-dark" style="font-size: 0.74rem;">admit_card.pdf</span>
                                                    <span class="badge bg-danger-subtle text-danger" style="font-size: 0.58rem;">PDF</span>
                                                </div>
                                                <div class="text-muted mb-2" style="font-size: 0.64rem;">A4 &bull; 2 Pages &bull; Color</div>
                                                <div class="pj3d-up-track"><div id="pj3dUploadBar" class="pj3d-up-fill"></div></div>
                                                <div id="pj3dUploadPct" class="fw-bold text-success mt-2" style="font-size: 0.72rem;">Uploading 0%</div>
                                            </div>
                                        </div>

                                        <!-- Screen State 2: Pay -->
                                        <div class="pj3d-ui pj3d-ui-2" data-pj-ui="2">
                                            <div class="pj3d-file-card text-start mb-2">
                                                <div class="text-muted" style="font-size: 0.64rem;">Print Order Total</div>
                                                <div class="fw-extrabold text-dark" style="font-size: 1.35rem;">₹12.00</div>
                                                <div class="text-muted" style="font-size: 0.62rem;">2 Pages &bull; Verified Price</div>
                                            </div>
                                            <div id="pj3dPaySpinner" class="pj3d-pay-btn">Verifying Payment...</div>
                                            <div id="pj3dPayCheck" class="pj3d-pay-success d-none">
                                                <i class="bi bi-check-circle-fill"></i>
                                                <span>Payment Verified</span>
                                            </div>
                                        </div>

                                        <!-- Screen State 3: Printing -->
                                        <div class="pj3d-ui pj3d-ui-3" data-pj-ui="3">
                                            <div class="pj3d-pay-success" style="margin-top: 12px;">
                                                <i class="bi bi-printer-fill"></i>
                                                <span>Print Job Sent!</span>
                                            </div>
                                            <div class="text-muted mt-2" style="font-size: 0.68rem;">Auto-printing on Counter LaserJet...</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Layer 4: Studio Desktop Laser Printer + Emerging Paper -->
                            <div id="pj3dPrinter" class="pj3d-layer pj3d-printer">
                                <div class="pj3d-printer-frame">
                                    <img src="{{ asset('images/studio-printer.jpg') }}" alt="Desktop Office Laser Printer" class="pj3d-printer-img" loading="lazy">
                                    <div id="pj3dPrinterLed" class="pj3d-printer-led"></div>
                                    <div id="pj3dPrintedSheet" class="pj3d-printed-sheet">
                                        <div class="pj3d-printed-head">PRINTED &bull; VERIFIED</div>
                                        <div class="pj3d-printed-lines"><span></span><span></span><span></span></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                    </div>
                </div>

                <!-- Scroll Progress Indicator -->
                <div class="pj3d-progress-bar-wrap" aria-hidden="true">
                    <div class="pj3d-progress-track">
                        <div id="pj3dProgressFill" class="pj3d-progress-fill"></div>
                    </div>
                    <div class="pj3d-progress-labels">
                        <span data-pj-dot="0" class="is-active">Scan</span>
                        <span data-pj-dot="1">Upload</span>
                        <span data-pj-dot="2">Pay</span>
                        <span data-pj-dot="3">Print</span>
                        <span data-pj-dot="4">Ready</span>
                    </div>
                </div>
            </div>
        </div>

        <div id="pj3dFallback" class="pj3d-fallback container py-4 d-none">
            <div class="row g-3">
                <div class="col-md-6 col-lg-3">
                    <div class="clean-card p-4 h-100">
                        <span class="pj3d-step-tag">01 &bull; SCAN</span>
                        <h5 class="fw-bold mt-2">Scan the Shop QR</h5>
                        <p class="small text-muted mb-0">No app required. Just scan and start.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="clean-card p-4 h-100">
                        <span class="pj3d-step-tag">02 &bull; UPLOAD</span>
                        <h5 class="fw-bold mt-2">Upload Your Document</h5>
                        <p class="small text-muted mb-0">Upload PDF, JPG or PNG in seconds.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="clean-card p-4 h-100">
                        <span class="pj3d-step-tag">03 &bull; PAY</span>
                        <h5 class="fw-bold mt-2">Pay Securely Online</h5>
                        <p class="small text-muted mb-0">Your print job starts after payment verification.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="clean-card p-4 h-100">
                        <span class="pj3d-step-tag">04 &bull; PRINT</span>
                        <h5 class="fw-bold mt-2">Your Print Is Ready!</h5>
                        <p class="small text-muted mb-0">Fast, simple and completely automated.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
