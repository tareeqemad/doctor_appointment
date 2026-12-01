{{--
    Root view of the app (signed in). The shell (sidebar, header, footer) is Blade; each page is a
    Vue component from resources/js/pages, rendered where @inertia is. Layout and behaviour are ours:
    resources/css/app.css (styles) and resources/js/shell.js (menu, light/dark, back to top).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" data-theme-mode="light" data-bs-theme="light">
<head>
    <x-layouts.app.head />
    @inertiaHead
</head>
<body class="app-body">
    <div class="shell">
        <x-layouts.app.sidebar />

        <div class="shell-main">
            <x-layouts.app.header />

            <main class="shell-content">
                <div class="shell-container">
                    @inertia
                </div>
            </main>

            <x-layouts.app.footer />
        </div>

        {{-- Phones: dims the page while the menu is open; a tap closes it --}}
        <div class="shell-overlay" data-sidebar-close></div>
    </div>

    <button type="button" class="back-to-top" data-back-to-top aria-label="Back to top" title="Back to top">
        <i class="ti ti-arrow-up" aria-hidden="true"></i>
    </button>

    <x-layouts.app.scripts />
</body>
</html>
