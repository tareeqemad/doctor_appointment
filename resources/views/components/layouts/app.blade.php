@props([
    'title' => null,
    'subtitle' => null,
    'breadcrumbs' => [],
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr"
      data-nav-layout="vertical" data-theme-mode="light" data-header-styles="light"
      data-menu-styles="dark" data-toggled="close" loader="enable">
<head>
    <x-layouts.app.head :title="$title" />
    @stack('styles')
</head>
<body>
    <x-layouts.app.loader />

    <div class="page">
        <x-layouts.app.header />
        <x-layouts.app.sidebar />

        <div class="main-content app-content">
            <div class="main-container container-fluid">
                @if ($title)
                    <x-layouts.app.page-header :title="$title" :subtitle="$subtitle" :breadcrumbs="$breadcrumbs">
                        {{ $actions ?? '' }}
                    </x-layouts.app.page-header>
                @endif

                <x-layouts.app.flash />

                {{ $slot }}
            </div>
        </div>

        <x-layouts.app.footer />
    </div>

    <div class="scrollToTop">
        <span class="arrow"><i class="ti ti-chevron-up fs-20"></i></span>
    </div>
    <div id="responsive-overlay"></div>

    <x-layouts.app.scripts />
    @stack('scripts')
</body>
</html>
