{{-- Shell data ($user, $inPlatform, $homeRoute, $roleLabel, $canSwitchClinic) comes from ShellComposer. --}}
<header class="app-header">
    <div class="main-header-container container-fluid">

        {{-- Left: logo (phones), sidebar toggle, patient search --}}
        <div class="header-content-left align-items-center">
            <div class="header-element">
                <div class="horizontal-logo">
                    <a href="{{ route($homeRoute) }}" class="header-logo">
                        <x-brand-logo />
                    </a>
                </div>
            </div>

            <div class="header-element">
                <button type="button" class="sidemenu-toggle header-icon-button" data-bs-toggle="sidebar" aria-label="Show or hide the menu" title="Menu">
                    <x-icon name="panel-left" />
                </button>
            </div>

            {{-- Global patient search: POST like every index filter, so names/DOBs never reach the URL --}}
            @can('patients.view')
                <form class="header-search d-none d-lg-flex" role="search" action="{{ route('patients.filter') }}" method="POST">
                    @csrf
                    <x-icon name="search" />
                    <input name="search" placeholder="Search patients by name, MRN or phone" type="search" aria-label="Search patients" data-global-search>
                    <kbd>/</kbd>
                </form>
            @endcan
        </div>

        {{-- Right: light / dark, then the user menu --}}
        <div class="header-content-right">
            <div class="header-element">
                <div class="theme-switch" role="group" aria-label="Colour mode">
                    <button type="button" data-theme-set="light" title="Light mode" aria-label="Light mode"><x-icon name="sun" /></button>
                    <button type="button" data-theme-set="dark" title="Dark mode" aria-label="Dark mode"><x-icon name="moon" /></button>
                </div>
            </div>

            @if ($user)
                <div class="header-element">
                    <a href="#" class="header-user dropdown-toggle" id="mainHeaderProfile" data-bs-toggle="dropdown" aria-expanded="false">
                        <x-avatar :user="$user" />
                        <span class="header-user-text d-none d-xl-grid">
                            <b>{{ $user->name }}</b>
                            <small>{{ $roleLabel ?: $user->email }}</small>
                        </span>
                        <x-icon name="chevrons" class="header-user-chevron d-none d-xl-block" />
                    </a>
                    <ul class="main-header-dropdown dropdown-menu dropdown-menu-end" aria-labelledby="mainHeaderProfile">
                        <li class="dropdown-user">
                            <b>{{ $user->name }}</b>
                            <small>{{ $user->email }}</small>
                        </li>
                        <li><a class="dropdown-item" href="#"><i class="ti ti-user-circle" aria-hidden="true"></i>Profile</a></li>
                        @if ($canSwitchClinic)
                            <li><a class="dropdown-item" href="{{ route('clinics.choose') }}"><i class="ti ti-switch-horizontal" aria-hidden="true"></i>Switch clinic</a></li>
                        @endif
                        @if (! $inPlatform && $user->isPlatformStaff())
                            <li><a class="dropdown-item" href="{{ route('platform.dashboard') }}"><i class="ti ti-shield-lock" aria-hidden="true"></i>Platform console</a></li>
                        @elseif ($inPlatform && $user->clinics()->isNotEmpty())
                            <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="ti ti-building-hospital" aria-hidden="true"></i>Clinic workspace</a></li>
                        @endif
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item is-danger"><i class="ti ti-logout" aria-hidden="true"></i>Sign out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            @endif
        </div>
    </div>
</header>
