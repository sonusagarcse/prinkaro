@if($activatedPopup = session('plan_activated_popup'))
<div class="modal fade" id="planActivatedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #0B3B8C 0%, #1976FF 100%);">
                <div class="mx-auto mb-2 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px; background: rgba(255, 106, 0, 0.22); border: 2px solid #FF6A00; color: #FF8A3D;">
                    <i class="bi bi-check-lg fs-2"></i>
                </div>
                <h4 class="fw-bold mb-1">Congratulations, {{ $activatedPopup['shop_name'] }}!</h4>
                <p class="mb-0 small text-white-50">
                    Your <strong class="text-white">{{ $activatedPopup['plan_name'] }}</strong> plan is now activated.
                </p>
            </div>
            <div class="modal-body p-4 text-center">
                @php
                    $popupKey = $activatedPopup['activation_key'] ?? $activatedPopup['license_code'] ?? '';
                @endphp
                @if(!empty($popupKey))
                    <div class="small text-muted mb-1">{{ !empty($activatedPopup['activation_key']) ? 'Agent Activation Key' : 'License Code' }}</div>
                    <div class="p-2 px-3 rounded-3 d-inline-flex align-items-center gap-2 mb-2" style="background: #F8FAFF; border: 1px dashed #93b4eb;">
                        <code class="fw-bold fs-6 user-select-all" style="color: #0B3B8C;">{{ $popupKey }}</code>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-copy-key="{{ $popupKey }}" onclick="copyActivatedPlanKey(this)">Copy</button>
                    </div>
                    @if(!empty($activatedPopup['license_code']))
                        <div class="small text-muted mb-3">License ID: <code>{{ $activatedPopup['license_code'] }}</code></div>
                    @endif
                @endif
                <div class="d-flex gap-2 justify-content-center mt-2">
                    @if(!empty($inSetupGuide))
                        <button type="button" class="btn fw-semibold px-4 text-white" style="background: #FF6A00; border-radius: 10px;" data-bs-dismiss="modal">
                            Continue Setup <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    @else
                        <a href="{{ route('shop.dashboard') }}" class="btn fw-semibold px-4 text-white" style="background: #FF6A00; border-radius: 10px;">
                            Go to Dashboard
                        </a>
                    @endif
                    <button type="button" class="btn btn-outline-secondary px-3" style="border-radius: 10px;" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    function copyActivatedPlanKey(btn) {
        const key = btn?.dataset?.copyKey || '';
        if (!key) return;
        const markCopied = function () {
            btn.textContent = 'Copied';
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-success');
            setTimeout(function () {
                btn.textContent = 'Copy';
                btn.classList.remove('btn-success');
                btn.classList.add('btn-outline-primary');
            }, 2000);
        };

        const fallbackCopy = function () {
            const container = btn.closest('.modal-content') || document.body;
            const ta = document.createElement('textarea');
            ta.value = key;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            container.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, key.length);
            try {
                document.execCommand('copy');
                markCopied();
            } finally {
                container.removeChild(ta);
            }
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(key).then(markCopied).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('planActivatedModal');
        if (el && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(el).show();
        }
    });
</script>
@endif
