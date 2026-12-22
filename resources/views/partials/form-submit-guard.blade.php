<script>
(function initGlobalFormSubmitGuard() {
    if (window.__pkSubmitGuardInstalled) return;
    window.__pkSubmitGuardInstalled = true;

    function lockSubmitControls(form, activeBtn) {
        const controls = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
        controls.forEach(function (ctrl) {
            if (!ctrl.dataset.pkOrigSaved) {
                ctrl.dataset.pkOrigSaved = '1';
                ctrl.dataset.pkOrigDisabled = ctrl.disabled ? '1' : '0';
                if (ctrl.tagName === 'INPUT') {
                    ctrl.dataset.pkOrigValue = ctrl.value;
                } else {
                    ctrl.dataset.pkOrigHtml = ctrl.innerHTML;
                }
            }
            ctrl.style.pointerEvents = 'none';
            if (ctrl !== activeBtn) {
                ctrl.setAttribute('aria-disabled', 'true');
            }
        });

        // Defer setting disabled=true by 0ms so the clicked submitter's name/value still submits in the POST body
        setTimeout(function () {
            controls.forEach(function (ctrl) {
                ctrl.disabled = true;
            });
            if (activeBtn) {
                if (activeBtn.tagName === 'INPUT') {
                    activeBtn.value = activeBtn.dataset.loadingText || 'Processing...';
                } else {
                    const customLabel = activeBtn.dataset.loadingText;
                    const visibleText = (activeBtn.textContent || '').trim();
                    const spinner = document.createElement('span');
                    spinner.className = 'spinner-border spinner-border-sm' + (customLabel || visibleText.length > 2 ? ' me-1' : '');
                    spinner.setAttribute('role', 'status');
                    spinner.setAttribute('aria-hidden', 'true');

                    if (customLabel) {
                        activeBtn.replaceChildren(spinner, document.createTextNode(customLabel));
                    } else if (visibleText.length <= 2) {
                        activeBtn.replaceChildren(spinner);
                    } else {
                        activeBtn.replaceChildren(spinner, document.createTextNode('Processing...'));
                    }
                }
            }
        }, 0);
    }

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        // Already submitted -> block duplicate clicks cleanly
        if (form.dataset.pkSubmitting === '1') {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }

        // Respect cancelled confirm() dialogs or AJAX handlers that called preventDefault()
        if (e.defaultPrevented) return;
        if (form.hasAttribute('data-no-loading')) return;

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET' && !form.hasAttribute('data-submit-lock')) return;

        // Skip file downloads / new-tab exports unless explicitly opted in
        const target = (form.getAttribute('target') || '').toLowerCase();
        if (target === '_blank' && !form.hasAttribute('data-submit-lock')) return;

        form.dataset.pkSubmitting = '1';
        const submitter = e.submitter || form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
        lockSubmitControls(form, submitter);
    });

    // Reset forms & buttons cleanly if restored from browser Back/Forward cache (bfcache)
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-pk-submitting="1"]').forEach(function (form) {
            delete form.dataset.pkSubmitting;
            form.querySelectorAll('[data-pk-orig-saved="1"]').forEach(function (ctrl) {
                ctrl.style.pointerEvents = '';
                ctrl.removeAttribute('aria-disabled');
                ctrl.disabled = ctrl.dataset.pkOrigDisabled === '1';
                if (ctrl.tagName === 'INPUT' && ctrl.dataset.pkOrigValue !== undefined) {
                    ctrl.value = ctrl.dataset.pkOrigValue;
                } else if (ctrl.dataset.pkOrigHtml !== undefined) {
                    ctrl.innerHTML = ctrl.dataset.pkOrigHtml;
                }
            });
        });
    });
})();
</script>
