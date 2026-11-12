<!DOCTYPE html>
<html class="h-full" data-kt-theme="true" data-kt-theme-mode="light" dir="ltr" lang="en">
<head>
    <title>{{ config('app.name') }}</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link rel="shortcut icon" href="{{ ui_asset('media/app/favicon.ico') }}" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" />
    <link href="{{ ui_asset('vendors/keenicons/styles.bundle.css') }}" rel="stylesheet" />
    <link href="{{ ui_asset('css/styles.css') }}" rel="stylesheet" />
    <link href="{{ ui_asset('css/ui-layout.css') }}?v={{ @filemtime(public_path(config('ui.themes.'.ui_theme().'.asset_prefix').'/css/ui-layout.css')) ?: time() }}" rel="stylesheet" />
    <link href="{{ ui_asset('css/bassist.css') }}?v={{ @filemtime(public_path(config('ui.themes.'.ui_theme().'.asset_prefix').'/css/bassist.css')) ?: time() }}" rel="stylesheet" />
    @stack('styles')
    @livewireStyles
</head>
<body class="antialiased flex h-full text-base text-foreground bg-background demo1 kt-sidebar-fixed kt-header-fixed"
    data-unsaved-changes-leave="{{ __('ui.unsaved_changes_leave') }}"
    data-save-shortcut="{{ __('ui.save_shortcut') }}"
    data-record-saved="{{ __('ui.record_saved') }}">
    <script>
      (function () {
        // IIFE: this script runs again on every wire:navigate, so no top-level declarations.
        const defaultThemeMode = 'light';
        let themeMode;

        if (document.documentElement) {
            if (localStorage.getItem('kt-theme')) {
                themeMode = localStorage.getItem('kt-theme');
            } else if (document.documentElement.hasAttribute('data-kt-theme-mode')) {
                themeMode = document.documentElement.getAttribute('data-kt-theme-mode');
            } else {
                themeMode = defaultThemeMode;
            }

            if (themeMode === 'system') {
                themeMode = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }

            document.documentElement.classList.add(themeMode);
        }

        // Restore desktop sidebar collapse before paint (KTToggle has no built-in sticky).
        // Mobile drawer uses data-kt-drawer and is unaffected by this body class.
        if (localStorage.getItem('kt-sidebar-collapse') === 'on') {
            document.body.classList.add('kt-sidebar-collapse');
        }
      })();
    </script>

    <div class="flex grow">
        {{-- Kept across wire:navigate: the menu is not re-rendered or re-fetched per page (see docs/navigation.md). --}}
        @persist('sidebar')
            {{-- A wire:navigate request already has the sidebar in the browser: do not build it again. --}}
            @if (request()->hasHeader('X-Livewire-Navigate'))
                <div id="sidebar-placeholder" hidden></div>
            @else
                @include('themes.metronic9.partials.sidebar')
            @endif
        @endpersist

        <div class="kt-wrapper flex grow flex-col">
            @include('themes.metronic9.partials.header')

            <main class="grow pt-5" id="content" role="content">
                <div class="kt-container-fluid" id="contentContainer">
                    @if (session('status'))
                        <div class="kt-alert kt-alert-success mb-5" data-bassist-auto-dismiss="4000" role="status">{{ session('status') }}</div>
                    @endif
                    @yield('main')
                </div>
            </main>

            @include('themes.metronic9.partials.footer')
        </div>
    </div>

    @persist('dialogs')
        <x-modal id="mianModal" title=""></x-modal>
        <x-help-drawer />
    @endpersist

    <script src="{{ ui_asset('js/core.bundle.js') }}" data-navigate-once></script>
    <script src="{{ ui_asset('vendors/ktui/ktui.min.js') }}" data-navigate-once></script>
    <script src="{{ ui_asset('vendors/jquery/jquery.min.js') }}" data-navigate-once></script>
    <script src="{{ ui_asset('vendors/datatables-net/dataTables.min.js') }}" data-navigate-once></script>
    <script src="{{ ui_asset('js/layouts/demo1.js') }}" data-navigate-once></script>
    <script data-navigate-once>
        (function () {
            const storageKey = 'kt-sidebar-collapse';
            const collapseClass = 'kt-sidebar-collapse';
            const toggle = document.getElementById('sidebar_toggle');

            if (!toggle) {
                return;
            }

            // Keep KTToggle button state in sync with the early body-class restore.
            if (document.body.classList.contains(collapseClass)) {
                toggle.classList.add('active');
            }

            toggle.addEventListener('click', function () {
                // Run after KTToggle updates body class on the same click.
                setTimeout(function () {
                    localStorage.setItem(
                        storageKey,
                        document.body.classList.contains(collapseClass) ? 'on' : 'off'
                    );
                }, 0);
            });
        })();
    </script>
    @vite(['resources/js/form-safety.js', 'resources/js/state-flow-diagram.js', 'resources/js/swimlane-flow-diagram.js', 'resources/js/architecture-c4-diagram.js', 'resources/js/data-dictionary-diagram.js', 'resources/js/code-editor.js', 'resources/js/livewire-forms.js', 'resources/js/navigation.js', 'resources/js/command-palette.js', 'resources/js/comments.js', 'resources/js/review.js'])
    @stack('scripts')
    <script data-navigate-once>
        {{-- One script, three files: they share one scope (docs/layout-scripts.md). --}}
        @include('themes.metronic9.partials.scripts.modal')
        @include('themes.metronic9.partials.scripts.quick-create')
        @include('themes.metronic9.partials.scripts.help-drawer')
    </script>
    @persist('palette')
        @include('partials.command-palette')
    @endpersist
    @include('partials.auto-dismiss-alerts')
    @livewireScripts
    <script data-navigate-once>
        // wire:navigate swaps the page without a reload: re-initialise what the page needs.
        // `livewire:navigated` also fires on the first page load, where everything is already set up.
        let firstLoad = true;
        document.addEventListener('livewire:navigated', function () {
            if (firstLoad) {
                firstLoad = false;
                return;
            }
            // Arrived from a page without the sidebar (it was skipped for this request): load fully.
            if (!document.getElementById('sidebar_menu')) {
                window.location.reload();
                return;
            }
            if (localStorage.getItem('kt-sidebar-collapse') === 'on') {
                document.body.classList.add('kt-sidebar-collapse');
            }
            window.bassistInitComponents?.();
            window.bassistSyncSidebar?.();
            window.bassistCodeEditor?.init?.(document);
            window.bassistCaptureFormBaseline && document.querySelectorAll('form#form1, form#modalForm').forEach(function (form) { window.bassistCaptureFormBaseline(form); });
        });
    </script>
</body>
</html>
