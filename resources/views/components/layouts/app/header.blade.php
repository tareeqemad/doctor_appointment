@php
    $user = auth()->user();
    $inPlatform = request()->routeIs('platform.*');
@endphp

<header class="app-header">
    <div class="main-header-container container-fluid">

        {{-- Left: logo (mobile), sidebar toggle, search --}}
        <div class="header-content-left align-items-center">
            <div class="header-element">
                <div class="horizontal-logo">
                    <a href="{{ route($inPlatform ? 'platform.dashboard' : 'dashboard') }}" class="header-logo">
                        <x-brand-logo />
                    </a>
                </div>
            </div>

            <div class="header-element">
                <a aria-label="Toggle sidebar" class="sidemenu-toggle header-link animated-arrow hor-toggle horizontal-navtoggle"
                   data-bs-toggle="sidebar" href="javascript:void(0);"><span></span></a>
            </div>

            {{-- Global patient search: POST like every index filter, so names/DOBs never reach the URL --}}
            @can('patients.view')
            <form class="header-search d-none d-lg-flex" role="search" action="{{ route('patients.filter') }}" method="POST">
                @csrf
                <i class="ti ti-search" aria-hidden="true"></i>
                <input name="search" placeholder="Search patients" type="search" aria-label="Search patients" data-global-search>
                <kbd>/</kbd>
            </form>
            @endcan
        </div>

        {{-- Right: light/dark mode and the user menu (notifications come with the AI agent inbox) --}}
        <div class="header-content-right">

            <div class="header-element header-theme-mode">
                <a href="#" class="header-link layout-setting" data-theme-toggle aria-label="Toggle dark mode">
                    <i class="ti ti-moon header-link-icon light-layout"></i>
                    <i class="ti ti-sun header-link-icon dark-layout"></i>
                </a>
            </div>

            <div class="header-element">
                <a href="#" class="header-link dropdown-toggle" id="mainHeaderProfile" data-bs-toggle="dropdown"
                   data-bs-auto-close="outside" aria-expanded="false">
                    <div class="d-flex align-items-center">
                        <div class="me-sm-2 me-0">
                            <span class="header-avatar">
                                <x-avatar :user="$user" />
                                <span class="avatar-status" title="Online"></span>
                            </span>
                        </div>
                        <div class="d-xl-block d-none text-start">
                            <p class="fw-semibold mb-0 lh-1">{{ $user?->name ?? 'Guest' }}</p>
                            <span class="text-muted d-block fs-11 mt-1">{{ $user?->email ?? 'Not signed in' }}</span>
                        </div>
                        <i class="ti ti-chevron-down ms-2 text-muted d-xl-block d-none"></i>
                    </div>
                </a>
                <ul class="main-header-dropdown dropdown-menu pt-0 overflow-hidden header-profile-dropdown dropdown-menu-end"
                    aria-labelledby="mainHeaderProfile">
                    <li><a class="dropdown-item d-flex border-bottom" href="#"><i class="ti ti-user-circle fs-16 me-2 op-7"></i>Profile</a></li>
                    @if ($user?->clinics()->count() > 1)
                        <li><a class="dropdown-item d-flex border-bottom" href="{{ route('clinics.choose') }}"><i class="ti ti-switch-horizontal fs-16 me-2 op-7"></i>Switch clinic</a></li>
                    @endif
                    @if (! $inPlatform && $user?->isPlatformStaff())
                        <li><a class="dropdown-item d-flex border-bottom" href="{{ route('platform.dashboard') }}"><i class="ti ti-shield-lock fs-16 me-2 op-7"></i>Platform console</a></li>
                    @elseif ($inPlatform && $user->clinics()->isNotEmpty())
                        <li><a class="dropdown-item d-flex border-bottom" href="{{ route('dashboard') }}"><i class="ti ti-building-hospital fs-16 me-2 op-7"></i>Clinic workspace</a></li>
                    @endif
                    @if ($user)
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item d-flex"><i class="ti ti-logout fs-16 me-2 op-7"></i>Sign Out</button>
                            </form>
                        </li>
                    @endif
                </ul>
            </div>

        </div>
    </div>
</header>
