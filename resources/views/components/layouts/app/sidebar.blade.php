<aside class="app-sidebar sticky" id="sidebar">
    <div class="main-sidebar-header">
        <a href="{{ route('dashboard') }}" class="header-logo">
            <x-brand-logo />
        </a>
    </div>

    <div class="main-sidebar" id="sidebar-scroll">
        <nav class="main-menu-container nav nav-pills flex-column sub-open" aria-label="Main">
            <div class="slide-left" id="slide-left">
                <i class="ti ti-chevron-left fs-20"></i>
            </div>

            {{-- Current clinic (workspace). TODO: becomes the clinic switcher once multi-tenancy lands. --}}
            <div class="sidebar-workspace">
                <span class="workspace-avatar"><i class="ti ti-building-hospital"></i></span>
                <span class="workspace-text">
                    <b>{{ config('app.name') }}</b>
                    <small>Clinic workspace</small>
                </span>
                <i class="ti ti-selector workspace-switch" aria-hidden="true"></i>
            </div>

            <ul class="main-menu">
                @foreach (config('navigation') as $item)
                    <x-layouts.app.sidebar-item :item="$item" />
                @endforeach
            </ul>

            <div class="slide-right" id="slide-right">
                <i class="ti ti-chevron-right fs-20"></i>
            </div>

            <a href="#" class="sidebar-help">
                <span class="sidebar-help-icon"><i class="ti ti-lifebuoy"></i></span>
                <span class="sidebar-help-text">
                    <b>Need help?</b>
                    <small>Guides &amp; support</small>
                </span>
                <i class="ti ti-chevron-right sidebar-help-arrow" aria-hidden="true"></i>
            </a>
        </nav>
    </div>
</aside>
