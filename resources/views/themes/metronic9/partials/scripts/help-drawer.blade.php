{{-- Help drawer and the guide keyboard shortcuts. --}}
        function helpDrawerElement() {
            return document.getElementById('helpDrawer');
        }

        function helpDrawerInstance(drawer) {
            if (!drawer || typeof KTDrawer === 'undefined') {
                return null;
            }

            if (typeof KTDrawer.getOrCreateInstance === 'function') {
                return KTDrawer.getOrCreateInstance(drawer);
            }

            if (typeof KTDrawer.getInstance === 'function') {
                return KTDrawer.getInstance(drawer);
            }

            return null;
        }

        function showHelpDrawer(drawer) {
            const instance = helpDrawerInstance(drawer);
            if (instance && typeof instance.show === 'function') {
                instance.show();
                return;
            }

            drawer.classList.remove('hidden');
            drawer.classList.add('open', 'kt-drawer', 'kt-drawer-end', 'flex', 'top-0', 'bottom-0', 'w-full', 'z-[60]');
            document.body.classList.add('overflow-hidden');
        }

        function hideHelpDrawer(drawer) {
            if (!drawer) {
                return;
            }

            const instance = helpDrawerInstance(drawer);
            if (instance && typeof instance.hide === 'function') {
                instance.hide();
                return;
            }

            const dismiss = drawer.querySelector('[data-kt-drawer-dismiss="true"]');
            if (dismiss) {
                dismiss.click();
                return;
            }

            drawer.classList.add('hidden');
            drawer.classList.remove('open', 'kt-drawer', 'kt-drawer-end', 'flex', 'top-0', 'bottom-0', 'w-full', 'z-[60]');
            document.body.classList.remove('overflow-hidden');
        }

        function openHelpDrawer(url) {
            const drawer = helpDrawerElement();
            const body = drawer?.querySelector('[data-help-drawer-body]');
            const title = drawer?.querySelector('[data-help-drawer-title]');

            if (!drawer || !body) {
                return;
            }

            body.innerHTML = '<p class="text-sm text-muted-foreground">{{ __('ui.help_loading') }}</p>';
            if (title) {
                title.textContent = @json(__('ui.help'));
            }

            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error('Help not found');
                    }

                    return response.text();
                })
                .then((html) => {
                    body.innerHTML = html;
                    const embeddedTitle = body.querySelector('[data-help-title]');
                    if (title && embeddedTitle) {
                        title.textContent = embeddedTitle.textContent.trim() || @json(__('ui.help'));
                        embeddedTitle.remove();
                    }
                    showHelpDrawer(drawer);
                })
                .catch(() => {
                    body.innerHTML = '<p class="text-sm text-muted-foreground">{{ __('ui.help_unavailable') }}</p>';
                    showHelpDrawer(drawer);
                });
        }

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-help-url]');
            if (!trigger) {
                return;
            }

            event.preventDefault();
            const url = trigger.getAttribute('data-help-url');
            if (url) {
                openHelpDrawer(url);
            }
        });

        function isHelpDrawerOpen(drawer) {
            if (!drawer) {
                return false;
            }

            if (drawer.classList.contains('open')) {
                return true;
            }

            if (drawer.classList.contains('hidden')) {
                return false;
            }

            const instance = helpDrawerInstance(drawer);
            if (instance && typeof instance.isOpen === 'function') {
                return !!instance.isOpen();
            }

            return window.getComputedStyle(drawer).display !== 'none';
        }

        function shouldIgnoreGuideShortcut() {
            const active = document.activeElement;
            if (!active) {
                return false;
            }

            const tag = active.tagName;
            const isField = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || active.isContentEditable;
            if (!isField) {
                return false;
            }

            const drawer = helpDrawerElement();
            return !(drawer && drawer.contains(active));
        }

        function navigateGuideFromShortcut(nav) {
            const drawer = helpDrawerElement();
            const body = drawer?.querySelector('[data-help-drawer-body]');
            if (!body) {
                return false;
            }

            const link = body.querySelector('.help-guide-nav [data-help-nav="' + nav + '"]');
            const url = link?.getAttribute('data-help-url');
            if (!url) {
                return false;
            }

            openHelpDrawer(url);
            return true;
        }

        document.addEventListener('keydown', function (event) {
            if (!event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }

            const drawer = helpDrawerElement();
            if (!isHelpDrawerOpen(drawer) || shouldIgnoreGuideShortcut()) {
                return;
            }

            const isGuideKey = event.key === 'ArrowRight'
                || event.key === 'ArrowLeft'
                || event.key === 'ArrowUp'
                || event.key === 'Home';

            if (!isGuideKey) {
                return;
            }

            // Always block browser history back/forward while the help drawer is open.
            event.preventDefault();
            event.stopPropagation();

            if (event.key === 'ArrowRight') {
                navigateGuideFromShortcut('next');
            } else if (event.key === 'ArrowLeft') {
                if (!navigateGuideFromShortcut('prev')) {
                    hideHelpDrawer(drawer);
                }
            } else             if (event.key === 'ArrowUp' || event.key === 'Home') {
                navigateGuideFromShortcut('toc');
            }
        });
