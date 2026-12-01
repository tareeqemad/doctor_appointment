{{-- Shell data ($user, $inPlatform, $homeRoute, $workspaceName, $roleLabel, $canSwitchClinic) comes from ShellComposer. --}}
@php
    $menu = App\Support\Navigation::visible($inPlatform ? 'platform' : 'clinic');
    $initials = collect(preg_split('/\s+/', (string) $workspaceName))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
@endphp

<aside class="app-sidebar sticky" id="sidebar">
    <div class="main-sidebar-header">
        <a href="{{ route($homeRoute) }}" class="header-logo">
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
                <span @class(['workspace-avatar', 'is-platform' => $inPlatform])>
                    @if ($inPlatform)
                        <i class="ti ti-shield-lock" aria-hidden="true"></i>
                    @else
                        {{ $initials }}
                    @endif
                </span>
                <span class="workspace-text">
                    <b>{{ $workspaceName }}</b>
                    <small>{{ $inPlatform ? 'Platform console' : 'Clinic workspace' }}</small>
                </span>
                @if ($canSwitchClinic)
                    <i class="ti ti-selector workspace-switch" title="Switch clinic" aria-hidden="true"></i>
                @endif
            </a>

            <ul class="main-menu">
                @foreach ($menu as $item)
                    <x-layouts.app.sidebar-item :item="$item" />
                @endforeach
            </ul>

            <div class="slide-right" id="slide-right">
                <i class="ti ti-chevron-right fs-20"></i>
            </div>
        </nav>
    </div>

    {{-- Who is signed in, and as what --}}
    @if ($user)
        <div class="sidebar-user">
            <x-avatar :user="$user" />
            <span class="sidebar-user-text">
                <b>{{ $user->name }}</b>
                <small>{{ $roleLabel ?: $user->email }}</small>
            </span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sidebar-user-out" title="Sign out" aria-label="Sign out"><i class="ti ti-logout" aria-hidden="true"></i></button>
            </form>
        </div>
    @endif
</aside>
