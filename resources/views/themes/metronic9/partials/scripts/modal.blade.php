{{-- The shared modal host (#mianModal): sizes, side sheet, backdrop, open/close, the nested modal stack and record navigation. Part of the one layout script in template.blade.php, so everything here shares its scope with quick-create and help-drawer. --}}
        let modalReturnUrl = null;

        const modalSizeStyles = {
            sm: { maxWidth: '400px' },
            md: { maxWidth: '560px' },
            lg: { maxWidth: '720px' },
            // xl is a legacy alias for Large (full); keep entry for safety.
            xl: { maxWidth: 'min(1400px, calc(100vw - 2rem))' },
            full: { maxWidth: 'min(1400px, calc(100vw - 2rem))' },
            // fullscreen is applied via a dedicated layout branch (viewport fill).
            fullscreen: { maxWidth: '100vw' },
        };

        // Map legacy tokens onto switcher sizes: Small/Medium/Large/Fullscreen/Side.
        function normalizeModalSize(size) {
            if (size === 'xl') {
                return 'full';
            }
            if (size === 'md') {
                return 'lg';
            }
            if (size === 'sheet') {
                return 'end';
            }
            if (size === 'fs' || size === 'modal-fullscreen') {
                return 'fullscreen';
            }

            return size;
        }

        // innerHTML does not run <script> tags; re-insert so modal partials can boot.
        function activateScriptsIn(root) {
            if (!root) {
                return;
            }

            root.querySelectorAll('script').forEach((oldScript) => {
                const script = document.createElement('script');
                Array.from(oldScript.attributes).forEach((attr) => {
                    script.setAttribute(attr.name, attr.value);
                });
                script.textContent = oldScript.textContent;
                oldScript.replaceWith(script);
            });
        }

        function isEndModalSize(size) {
            return size === 'end' || size === 'sheet';
        }

        function isFullscreenModalSize(size) {
            return size === 'fullscreen' || size === 'fs' || size === 'modal-fullscreen';
        }

        const modalSheetModeStorageKey = 'kt-modal-sheet-mode';

        function readStoredModalSheetMode() {
            try {
                const saved = localStorage.getItem(modalSheetModeStorageKey);
                if (saved === 'overlay' || saved === 'push') {
                    return saved;
                }
            } catch (error) {
                // Ignore quota / private-mode failures.
            }
            return 'push';
        }

        function isModalSheetPush(modal) {
            return (modal?.getAttribute('data-modal-sheet-mode') || 'push') !== 'overlay';
        }

        function syncModalSheetModeToggle(container, mode, size) {
            const toggle = container?.querySelector('[data-modal-sheet-mode-toggle]');
            if (!toggle) {
                return;
            }

            const resolvedSize = size || document.getElementById('mianModal')?.getAttribute('data-modal-size');
            const show = isEndModalSize(resolvedSize);
            toggle.classList.toggle('hidden', !show);

            const overlay = mode === 'overlay';
            const label = overlay
                ? @json(__('ui.modal_sheet_push'))
                : @json(__('ui.modal_sheet_float'));
            const icon = toggle.querySelector('[data-modal-sheet-mode-icon]');

            toggle.setAttribute('aria-pressed', overlay ? 'true' : 'false');
            toggle.setAttribute('title', label);
            toggle.setAttribute('aria-label', label);
            toggle.classList.toggle('kt-btn-secondary', overlay);
            toggle.classList.toggle('kt-btn-ghost', !overlay);

            if (icon) {
                // Push = page shifts left; overlay = panel floats on top.
                icon.classList.toggle('ki-arrow-left', !overlay);
                icon.classList.toggle('ki-copy', overlay);
            }
        }

        function applyModalSheetMode(modal, container, mode) {
            if (!modal) {
                return;
            }

            const resolved = mode === 'overlay' ? 'overlay' : 'push';
            modal.setAttribute('data-modal-sheet-mode', resolved);
            try {
                localStorage.setItem(modalSheetModeStorageKey, resolved);
            } catch (error) {
                // Ignore quota / private-mode failures.
            }

            syncModalSheetModeToggle(container, resolved, modal.getAttribute('data-modal-size'));
            syncPageSheetPush(modal, container);
        }

        function syncPageSheetPush(modal, container) {
            const body = document.body;
            const open = !!modal?.classList.contains('open');
            const end = isEndModalSize(modal?.getAttribute('data-modal-size'));
            const push = isModalSheetPush(modal);

            if (!open || !end || !push) {
                body.classList.remove('modal-sheet-push');
                body.style.removeProperty('--modal-sheet-reserve');
                return;
            }

            // Match side-sheet layout: width + inset-inline-end gutter (1.25rem).
            const sheetWidth = container?.offsetWidth || Math.min(600, window.innerWidth - 40);
            const reserve = Math.ceil(sheetWidth + 20);
            body.style.setProperty('--modal-sheet-reserve', reserve + 'px');
            body.classList.add('modal-sheet-push');
        }

        function isLargeModalSize(size) {
            return size === 'full' || size === 'xl';
        }

        function isMediumModalSize(size) {
            return size === 'lg' || size === 'md';
        }

        function syncModalSizeSwitcher(container, size) {
            const switcher = container?.querySelector('[data-modal-size-switcher]');
            if (!switcher) {
                return;
            }

            switcher.querySelectorAll('[data-modal-size-set]').forEach((button) => {
                const mode = button.getAttribute('data-modal-size-set');
                let isActive = false;

                if (mode === 'end') {
                    isActive = isEndModalSize(size);
                } else if (mode === 'fullscreen') {
                    isActive = isFullscreenModalSize(size);
                } else if (mode === 'full') {
                    isActive = isLargeModalSize(size);
                } else if (mode === 'lg') {
                    isActive = isMediumModalSize(size);
                } else {
                    isActive = size === mode;
                }

                button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                button.classList.toggle('kt-btn-secondary', isActive);
                button.classList.toggle('kt-btn-ghost', !isActive);
            });
        }

        function isModalBackdropClear(modal) {
            return modal?.getAttribute('data-modal-clear-backdrop') === '1';
        }

        function syncModalBackdropToggle(container, clear) {
            const toggle = container?.querySelector('[data-modal-backdrop-toggle]');
            if (!toggle) {
                return;
            }

            const icon = toggle.querySelector('[data-modal-backdrop-icon]');
            const label = clear
                ? @json(__('ui.modal_backdrop_dim_page'))
                : @json(__('ui.modal_backdrop_show_page'));

            toggle.setAttribute('aria-pressed', clear ? 'true' : 'false');
            toggle.setAttribute('title', label);
            toggle.setAttribute('aria-label', label);
            toggle.classList.toggle('kt-btn-secondary', clear);
            toggle.classList.toggle('kt-btn-ghost', !clear);

            if (icon) {
                icon.classList.toggle('ki-eye', !clear);
                icon.classList.toggle('ki-eye-slash', clear);
            }
        }

        function applyModalBackdrop(modal, container, { clear = null, size = null } = {}) {
            if (!modal) {
                return;
            }

            const resolvedSize = size || modal.getAttribute('data-modal-size') || 'full';
            const shouldClear = clear === null ? isEndModalSize(resolvedSize) : !!clear;
            const backdrop = modal.querySelector('.kt-modal-backdrop');

            modal.setAttribute('data-modal-clear-backdrop', shouldClear ? '1' : '0');

            if (backdrop) {
                if (shouldClear) {
                    backdrop.removeAttribute('data-kt-modal-dismiss');
                } else {
                    backdrop.setAttribute('data-kt-modal-dismiss', 'true');
                }
            }

            if (modal.classList.contains('open')) {
                document.body.classList.toggle('overflow-hidden', !shouldClear);
            }

            syncModalBackdropToggle(container, shouldClear);
        }

        function applySheetContentLayout(container, enabled) {
            const sheetRoot = container?.firstElementChild;
            const sheetContent = container?.querySelector('[data-modal-size]');
            const sheetBody = sheetContent?.querySelector('.kt-modal-body');
            const sheetHeader = sheetContent?.querySelector('.kt-modal-header');
            const sheetFooter = sheetContent?.querySelector('.kt-modal-footer');

            [sheetRoot, sheetContent].forEach((el) => {
                if (!el) {
                    return;
                }

                if (enabled) {
                    el.classList.add('flex', 'flex-col', 'min-h-0', 'h-full');
                    el.style.height = '100%';
                    el.style.minHeight = '0';
                    el.style.display = 'flex';
                    el.style.flexDirection = 'column';
                    el.style.overflow = 'hidden';
                } else {
                    el.classList.remove('flex', 'flex-col', 'min-h-0', 'h-full');
                    el.style.height = '';
                    el.style.minHeight = '';
                    el.style.display = '';
                    el.style.flexDirection = '';
                    el.style.overflow = '';
                }
            });

            if (sheetBody) {
                if (enabled) {
                    sheetBody.classList.add('flex-1', 'min-h-0', 'overflow-y-auto', 'overscroll-contain');
                    sheetBody.style.flex = '1 1 auto';
                    sheetBody.style.minHeight = '0';
                    sheetBody.style.overflowY = 'auto';
                    sheetBody.style.webkitOverflowScrolling = 'touch';
                } else {
                    sheetBody.classList.remove('flex-1', 'min-h-0', 'overflow-y-auto', 'overscroll-contain');
                    sheetBody.style.flex = '';
                    sheetBody.style.minHeight = '';
                    sheetBody.style.overflowY = '';
                    sheetBody.style.webkitOverflowScrolling = '';
                }
            }

            [sheetHeader, sheetFooter].forEach((el) => {
                if (!el) {
                    return;
                }

                el.classList.toggle('shrink-0', enabled);
            });
        }

        function applyModalSize(modal, container, size) {
            const resolved = normalizeModalSize(size || modal?.getAttribute('data-modal-size') || 'full');

            modal.setAttribute('data-modal-size', resolved);
            modal.style.padding = '';
            modal.classList.remove('overflow-hidden');

            container.className = 'kt-modal-content';
            container.removeAttribute('style');

            const contentSizeEl = container.querySelector('[data-modal-size]');
            if (contentSizeEl) {
                contentSizeEl.setAttribute('data-modal-size', resolved);
            }

            if (isFullscreenModalSize(resolved)) {
                modal.style.padding = '0';
                modal.classList.add('overflow-hidden');
                container.className = 'kt-modal-content flex flex-col overflow-hidden rounded-none';
                container.style.cssText = [
                    'position: fixed',
                    'inset: 0',
                    'margin: 0',
                    'width: 100vw',
                    'max-width: 100vw',
                    'height: 100dvh',
                    'max-height: 100dvh',
                    'border-radius: 0',
                    'display: flex',
                    'flex-direction: column',
                    'overflow: hidden',
                ].join('; ');
                applySheetContentLayout(container, true);
                applyModalBackdrop(modal, container, { clear: false, size: resolved });
                syncModalSizeSwitcher(container, resolved);
                syncModalSheetModeToggle(container, modal.getAttribute('data-modal-sheet-mode') || 'push', resolved);
                syncPageSheetPush(modal, container);
                document.dispatchEvent(new CustomEvent('bassist:modal-resized', {
                    detail: { container, size: resolved },
                }));
                return;
            }

            if (isEndModalSize(resolved)) {
                modal.style.padding = '0';
                modal.classList.add('overflow-hidden');
                /* Explicit width (not w-full + max-width) so container queries
                   measure the side panel (~600px), not the viewport. */
                container.className = 'kt-modal-content flex flex-col rounded-lg overflow-hidden';
                container.style.cssText = [
                    'position: fixed',
                    'inset-block: 1.25rem',
                    'inset-inline-end: 1.25rem',
                    'inset-inline-start: auto',
                    'margin-inline: 0',
                    'width: min(600px, calc(100vw - 2.5rem))',
                    'max-width: min(600px, calc(100vw - 2.5rem))',
                    'height: calc(100vh - 2.5rem)',
                    'max-height: calc(100vh - 2.5rem)',
                    'display: flex',
                    'flex-direction: column',
                    'overflow: hidden',
                ].join('; ');
                applySheetContentLayout(container, true);
                applyModalBackdrop(modal, container, { clear: true, size: resolved });
                syncModalSizeSwitcher(container, resolved);
                syncModalSheetModeToggle(container, modal.getAttribute('data-modal-sheet-mode') || 'push', resolved);
                syncPageSheetPush(modal, container);
                document.dispatchEvent(new CustomEvent('bassist:modal-resized', {
                    detail: { container, size: resolved },
                }));
                return;
            }

            applySheetContentLayout(container, false);

            const width = modalSizeStyles[resolved] || modalSizeStyles.full;
            /* Explicit width + maxWidth so container queries measure the dialog
               box (sm/md stack <640; lg/full spread), not an indefinite shrink. */
            container.style.width = '100%';
            container.style.maxWidth = width.maxWidth;
            container.style.marginBlock = '1.5rem';
            container.style.maxHeight = 'calc(100vh - 3rem)';
            container.style.overflowY = 'auto';
            applyModalBackdrop(modal, container, { clear: false, size: resolved });
            syncModalSizeSwitcher(container, resolved);
            syncModalSheetModeToggle(container, modal.getAttribute('data-modal-sheet-mode') || 'push', resolved);
            syncPageSheetPush(modal, container);
            document.dispatchEvent(new CustomEvent('bassist:modal-resized', {
                detail: { container, size: resolved },
            }));
        }

        function hideOpenDropdowns(fromEl) {
            const host = fromEl?.closest?.('[data-kt-dropdown], [data-kt-dropdown-initialized]');
            if (host && typeof KTDropdown !== 'undefined' && typeof KTDropdown.getInstance === 'function') {
                KTDropdown.getInstance(host)?.hide();
                return;
            }

            document.querySelectorAll('.open[data-kt-dropdown-initialized]').forEach((el) => {
                if (typeof KTDropdown !== 'undefined' && typeof KTDropdown.getInstance === 'function') {
                    KTDropdown.getInstance(el)?.hide();
                }
            });
        }

        @include('pages.partials.modal-record-nav-script')
        @include('pages.partials.modal-close-guard-script')
        @include('pages.partials.modal-stack-script')

        document.addEventListener('click', function (event) {
            document.querySelectorAll('details.spine-cascade-add[open]').forEach(function (el) {
                if (!el.contains(event.target) || event.target.closest('.spine-cascade-add__item')) {
                    el.removeAttribute('open');
                }
            });
        });

        document.addEventListener('click', function (event) {
            if (handleModalRecordNavButtonClick(event, openModal)) {
                return;
            }

            const trigger = event.target.closest('[data-modal-url]');
            if (!trigger) {
                return;
            }

            event.preventDefault();
            hideOpenDropdowns(trigger);

            if (!guardOpenModalAgainstDirtyForm()) {
                return;
            }

            const url = trigger.getAttribute('data-modal-url');
            const size = trigger.getAttribute('data-modal-size');
            const noHistory = trigger.getAttribute('data-modal-no-history') === '1';

            captureModalRecordNavForOpen(trigger, url).then(function (preserve) {
                openModal(url, size, { preserveRecordNav: !!preserve, noHistory });
            });
        });

        window.addEventListener('popstate', function () {
            if (handleModalStackPopState()) {
                return;
            }

            hideModalUi();
            modalReturnUrl = null;
        });

        function restoreListUrl() {
            const returnUrl = history.state?.returnUrl || modalReturnUrl;

            if (locationLooksLikeModalOverlay()) {
                history.replaceState(
                    null,
                    '',
                    returnUrl ? stripUrlHash(returnUrl) : (window.location.pathname + window.location.search)
                );
            }

            modalReturnUrl = null;
        }

        function hideModalUi() {
            const modal = document.getElementById('mianModal');
            if (!modal) {
                return;
            }

            clearModalRecordNav();
            clearModalStack();

            modal.classList.remove('open');
            modal.setAttribute('aria-hidden', 'true');
            modal.setAttribute('data-modal-clear-backdrop', '0');
            document.body.classList.remove('overflow-hidden');
            document.body.classList.remove('modal-sheet-push');
            document.body.style.removeProperty('--modal-sheet-reserve');

            const backdrop = modal.querySelector('.kt-modal-backdrop');
            if (backdrop) {
                backdrop.setAttribute('data-kt-modal-dismiss', 'true');
            }

            const container = modal.querySelector('[data-modal-container]');
            if (container) {
                container.innerHTML = '';
                applyModalSize(modal, container, modal.getAttribute('data-modal-default-size') || 'full');
            }
        }

        function closeModal(options) {
            return closeModalWithStack(options, function () {
                restoreListUrl();
                hideModalUi();
            }) !== false;
        }

        /**
         * Show HTML (string or Element) in #mianModal without fetching a URL.
         * Reuses size / backdrop / stack behavior from openModal.
         */
        function openModalHtml(htmlOrNode, sizeFromTrigger, options) {
            const modal = document.getElementById('mianModal');
            const container = modal?.querySelector('[data-modal-container]');

            if (!modal || !container) {
                return false;
            }

            if (!modal.hasAttribute('data-modal-default-size')) {
                modal.setAttribute('data-modal-default-size', modal.getAttribute('data-modal-size') || 'full');
            }

            const opts = options || {};
            if (!opts.force && !opts.preserveRecordNav && isModalHostOpen(modal) && isModalEditFormDirty()) {
                if (!confirmDiscardModalEdits()) {
                    return false;
                }
                clearModalFormBaseline();
            }

            const stacked = pushModalStackIfNeeded(modal, container, opts);

            if (!opts.preserveRecordNav) {
                clearModalRecordNav();
            }

            clearModalFormBaseline();
            const skipHistory = !!opts.noHistory || !!opts.fromStack;
            if (!opts.fromStack) {
                modalReturnUrl = skipHistory ? null : modalRecordNavHistoryReturnUrl(opts);
            }

            try {
                if (htmlOrNode instanceof Element) {
                    container.replaceChildren();
                    while (htmlOrNode.firstChild) {
                        container.appendChild(htmlOrNode.firstChild);
                    }
                } else {
                    container.innerHTML = String(htmlOrNode ?? '');
                }

                // Cloned editors keep data-bound but lose listeners — allow rebind.
                container.querySelectorAll('[data-swimlane-flow-editor],[data-state-flow-editor],[data-architecture-editor]').forEach((el) => {
                    delete el.dataset.bound;
                });

                activateScriptsIn(container);

                const sizeFromContent = container.querySelector('[data-modal-size]')?.getAttribute('data-modal-size');
                const resolvedSize = normalizeModalSize(
                    sizeFromTrigger || sizeFromContent || modal.getAttribute('data-modal-default-size') || 'full'
                );
                applyModalSize(modal, container, resolvedSize);

                modal.classList.add('open');
                modal.setAttribute('aria-hidden', 'false');
                if (!isModalBackdropClear(modal)) {
                    document.body.classList.add('overflow-hidden');
                } else {
                    document.body.classList.remove('overflow-hidden');
                }
                syncPageSheetPush(modal, container);

                const historyUrl = opts.historyUrl || null;
                if (!skipHistory && historyUrl) {
                    history.pushState({ modal: true, returnUrl: modalReturnUrl }, '', historyUrl);
                }
                rememberOpenedModal(historyUrl || currentModalUrl || window.location.href, opts);

                if (typeof KTSelect !== 'undefined' && typeof KTSelect.createInstances === 'function') {
                    KTSelect.createInstances();
                }
                if (typeof KTDropdown !== 'undefined' && typeof KTDropdown.createInstances === 'function') {
                    KTDropdown.createInstances();
                }

                document.dispatchEvent(new CustomEvent('bassist:modal-loaded', {
                    detail: { container },
                }));

                return true;
            } catch (error) {
                if (stacked) {
                    modalStack.pop();
                }
                console.error(error);
                window.alert('Could not open the dialog. Please try again.');
                return false;
            }
        }

        window.bassistOpenModalHtml = openModalHtml;

        function openModal(url, sizeFromTrigger, options) {
            const modal = document.getElementById('mianModal');
            const container = modal?.querySelector('[data-modal-container]');

            if (!modal || !container) {
                return;
            }

            if (!modal.hasAttribute('data-modal-default-size')) {
                modal.setAttribute('data-modal-default-size', modal.getAttribute('data-modal-size') || 'full');
            }

            const opts = options || {};
            if (!opts.force && !opts.preserveRecordNav && isModalHostOpen(modal) && isModalEditFormDirty()) {
                if (!confirmDiscardModalEdits()) {
                    return;
                }
                clearModalFormBaseline();
            }

            const stacked = pushModalStackIfNeeded(modal, container, opts);

            if (!opts.preserveRecordNav) {
                clearModalRecordNav();
            }

            clearModalFormBaseline();
            const skipHistory = !!opts.noHistory || !!opts.fromStack;
            if (!opts.fromStack) {
                modalReturnUrl = skipHistory ? null : modalRecordNavHistoryReturnUrl(opts);
            }

            fetch(url, {
                headers: {
                    'X-Modal-Request': '1',
                    'Accept': 'text/html',
                },
            })
                .then(async (response) => {
                    const html = await response.text();

                    if (!response.ok) {
                        throw new Error('Modal request failed (' + response.status + ')');
                    }

                    return html;
                })
                .then(html => {
                    // Content already stacked above; inject without stacking again.
                    container.innerHTML = html;
                    activateScriptsIn(container);

                    const sizeFromContent = container.querySelector('[data-modal-size]')?.getAttribute('data-modal-size');
                    const resolvedSize = normalizeModalSize(
                        sizeFromTrigger || sizeFromContent || modal.getAttribute('data-modal-default-size') || 'full'
                    );
                    applyModalSize(modal, container, resolvedSize);

                    modal.classList.add('open');
                    modal.setAttribute('aria-hidden', 'false');
                    if (!isModalBackdropClear(modal)) {
                        document.body.classList.add('overflow-hidden');
                    } else {
                        document.body.classList.remove('overflow-hidden');
                    }
                    syncPageSheetPush(modal, container);
                    if (!skipHistory) {
                        history.pushState({ modal: true, returnUrl: modalReturnUrl }, '', overlayHistoryUrl(url));
                    }
                    rememberOpenedModal(url, opts);

                    if (typeof KTSelect !== 'undefined' && typeof KTSelect.createInstances === 'function') {
                        KTSelect.createInstances();
                    }
                    if (typeof KTDropdown !== 'undefined' && typeof KTDropdown.createInstances === 'function') {
                        KTDropdown.createInstances();
                    }

                    document.dispatchEvent(new CustomEvent('bassist:modal-loaded', {
                        detail: { container },
                    }));
                })
                .catch((error) => {
                    if (stacked) {
                        modalStack.pop();
                    }
                    console.error(error);
                    window.alert('Could not open the editor. Please try again.');
                });
        }

        (function reopenModalFromHash() {
            const url = modalUrlFromHash();
            if (url) {
                openModal(url, null, { noHistory: true });
            }
        })();

        document.getElementById('mianModal')?.addEventListener('click', function (event) {
            const sizeButton = event.target.closest('[data-modal-size-set]');
            if (sizeButton) {
                event.preventDefault();
                event.stopPropagation();

                const modal = document.getElementById('mianModal');
                const container = modal?.querySelector('[data-modal-container]');
                const nextSize = sizeButton.getAttribute('data-modal-size-set');

                if (modal && container && nextSize) {
                    applyModalSize(modal, container, nextSize);
                }

                return;
            }

            const backdropToggle = event.target.closest('[data-modal-backdrop-toggle]');
            if (backdropToggle) {
                event.preventDefault();
                event.stopPropagation();

                const modal = document.getElementById('mianModal');
                const container = modal?.querySelector('[data-modal-container]');

                if (modal && container) {
                    applyModalBackdrop(modal, container, {
                        clear: !isModalBackdropClear(modal),
                        size: modal.getAttribute('data-modal-size'),
                    });
                }

                return;
            }

            const sheetModeToggle = event.target.closest('[data-modal-sheet-mode-toggle]');
            if (sheetModeToggle) {
                event.preventDefault();
                event.stopPropagation();

                const modal = document.getElementById('mianModal');
                const container = modal?.querySelector('[data-modal-container]');
                if (!modal || !container || !isEndModalSize(modal.getAttribute('data-modal-size'))) {
                    return;
                }

                applyModalSheetMode(
                    modal,
                    container,
                    isModalSheetPush(modal) ? 'overlay' : 'push'
                );
                return;
            }

            if (event.target.closest('[data-kt-modal-dismiss]')) {
                requestCloseModal();
            }
        });

        (function initModalHost() {
            const modal = document.getElementById('mianModal');
            const container = modal?.querySelector('[data-modal-container]');
            if (modal) {
                modal.setAttribute('data-modal-sheet-mode', readStoredModalSheetMode());
            }
            if (modal && container) {
                applyModalSize(modal, container, modal.getAttribute('data-modal-size') || 'full');
            }

            window.addEventListener('resize', function () {
                const host = document.getElementById('mianModal');
                const hostContainer = host?.querySelector('[data-modal-container]');
                if (host?.classList.contains('open') && isEndModalSize(host.getAttribute('data-modal-size'))) {
                    syncPageSheetPush(host, hostContainer);
                }
            });
        })();

        function reloadDataTables() {
            if (typeof $ !== 'undefined' && $.fn.dataTable) {
                $.fn.dataTable.tables({ visible: true, api: true }).ajax.reload(null, false);
            }
        }
