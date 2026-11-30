@php
    $inPlatform = request()->routeIs('platform.*');
    $clinic = $inPlatform ? null : App\Models\Organization::find(tenant_id());
    $canSwitchClinic = ! $inPlatform && auth()->user()?->clinics()->count() > 1;
@endphp

<aside class="app-sidebar sticky" id="sidebar">
    <div class="main-sidebar-header">
        <a href="{{ route($inPlatform ? 'platform.dashboard' : 'dashboard') }}" class="header-logo">
            <x-brand-logo />
        </a>
    </div>

    <div class="main-sidebar" id="sidebar-scroll">
        <nav class="main-menu-container nav nav-pills flex-column sub-open" aria-label="Main">
            <div class="slide-left" id="slide-left">
                <i class="ti ti-chevron-left fs-20"></i>
            </div>

            {{-- Where the user is working: their clinic (switchable when they have several) or the platform console --}}
            <a href="{{ $canSwitchClinic ? route('clinics.choose') : '#' }}" class="sidebar-workspace" @unless ($canSwitchClinic) aria-disabled="true" @endunless>
                <span class="workspace-avatar"><i class="ti {{ $inPlatform ? 'ti-shield-lock' : 'ti-building-hospital' }}"></i></span>
                <span class="workspace-text">
                    <b>{{ $inPlatform ? config('app.name') : $clinic?->name }}</b>
                    <small>{{ $inPlatform ? 'Platform console' : 'Clinic workspace' }}</small>
                </span>
                @if ($canSwitchClinic)
                    <i class="ti ti-selector workspace-switch" title="Switch clinic"></i>
                @endif
            </a>

            <ul class="main-menu">
                @foreach (config($inPlatform ? 'navigation.platform' : 'navigation.clinic') as $item)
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
