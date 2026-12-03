{{-- Shell data ($user, $inPlatform, $homeRoute, $roleLabel, $canSwitchClinic) comes from ShellComposer. --}}
<header class="shell-header">
    {{-- Left: menu toggle, the product (phones, where the sidebar is hidden), patient search --}}
    <div class="header-left">
        <button type="button" class="header-icon-button" data-sidebar-toggle aria-controls="sidebar" aria-label="Show or hide the menu" title="Menu">
            <x-icon name="panel-left" />
        </button>

        <a href="{{ route($homeRoute) }}" class="header-brand"><x-brand-logo /></a>

        {{-- Global search: live matches as you type, and POST like every index filter, so names/DOBs never reach the URL --}}
        @can('patients.view')
            {{-- phones: the search opens under the bar --}}
            <button type="button" class="header-icon-button header-search-toggle" data-search-toggle aria-controls="globalSearchForm" aria-expanded="false" aria-label="{{ clinic_words('Search :people') }}" title="Search">
                <x-icon name="search" />
            </button>
            <form id="globalSearchForm" class="header-search" role="search" action="{{ route('patients.filter') }}" method="POST">
                @csrf
                <x-icon name="search" />
                <input
                    name="search"
                    placeholder="{{ clinic_words('Search :people by name or phone') }}"
                    type="search"
                    aria-label="{{ clinic_words('Search :people') }}"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="globalSearchResults"
                    autocomplete="off"
                    data-global-search
                    data-lookup-url="{{ route('patients.lookup') }}"
                    data-people-url="{{ route('patients.index') }}"
                    data-all-label="{{ clinic_words('See all :people matching') }}"
                    data-none-label="{{ clinic_words('No :person matches yet.') }}"
                >
                <kbd>/</kbd>
                {{-- live matches as you type (shell.js); Enter with none picked lists them all --}}
                <ul id="globalSearchResults" class="search-results" role="listbox" hidden></ul>
            </form>
        @endcan
    </div>

    {{-- Right: light / dark, then the user menu --}}
    <div class="header-right">
        <div class="theme-switch" role="group" aria-label="Colour mode">
            <button type="button" data-theme-set="light" title="Light mode" aria-label="Light mode"><x-icon name="sun" /></button>
            <button type="button" data-theme-set="dark" title="Dark mode" aria-label="Dark mode"><x-icon name="moon" /></button>
        </div>

        @if ($user)
            <div class="dropdown">
                <button type="button" class="header-user" id="userMenu" data-bs-toggle="dropdown" aria-expanded="false">
                    <x-avatar :user="$user" />
                    <span class="header-user-text">
                        <b>{{ $user->name }}</b>
                        <small>{{ $roleLabel ?: $user->email }}</small>
                    </span>
                    <x-icon name="chevrons" class="header-user-chevron" />
                </button>
                <ul class="dropdown-menu dropdown-menu-end user-menu" aria-labelledby="userMenu">
                    <li class="user-menu-who">
                        <b>{{ $user->name }}</b>
                        <small>{{ $user->email }}</small>
                    </li>
                    <li><a class="dropdown-item" href="{{ route($inPlatform ? 'platform.account.security' : 'account.security') }}"><i class="ti ti-lock" aria-hidden="true"></i>Sign-in security</a></li>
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
                        <form method="POST" action="{{ route('logout') }}" data-sign-out>
                            @csrf
                            <button type="submit" class="dropdown-item is-danger"><i class="ti ti-logout" aria-hidden="true"></i><span data-sign-out-label>Sign out</span></button>
                        </form>
                    </li>
                </ul>
            </div>
        @endif
    </div>
</header>
