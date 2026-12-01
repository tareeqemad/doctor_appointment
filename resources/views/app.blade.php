{{--
    Inertia root view. The shell (header, sidebar, footer) stays Blade because the
    theme's vendor scripts in public/theme expect it in the HTML on first load.
    Each page is a Vue component from resources/js/pages, rendered where @inertia is.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr"
      data-nav-layout="vertical" data-theme-mode="light" data-header-styles="light"
      data-menu-styles="light" data-toggled="close" loader="enable">
<head>
    <x-layouts.app.head />
    @inertiaHead
</head>
<body>
    <x-layouts.app.loader />

    <div class="page">
        <x-layouts.app.header />
        <x-layouts.app.sidebar />

        <div class="main-content app-content">
            <div class="main-container container-fluid">
                @inertia
            </div>
        </div>

        <x-layouts.app.footer />
    </div>

    <div class="scrollToTop">
        <span class="arrow"><i class="ti ti-chevron-up fs-20"></i></span>
    </div>
    <div id="responsive-overlay"></div>

    <x-layouts.app.scripts />
</body>
</html>
