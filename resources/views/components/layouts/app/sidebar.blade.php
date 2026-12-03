{{-- Shell data ($user, $badges, $inPlatform, $homeRoute, $workspaceName, $roleLabel, $canSwitchClinic) comes from ShellComposer. --}}
@php
    $menu = App\Support\Navigation::visible($inPlatform ? 'platform' : 'clinic');
    $initials = collect(preg_split('/\s+/', (string) $workspaceName))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
@endphp

<aside class="shell-sidebar" id="sidebar" aria-label="Main menu">
    <div class="sidebar-brand">
        <a href="{{ route($homeRoute) }}"><x-brand-logo /></a>
    </div>

    <div class="sidebar-scroll">
        {{-- Where the user is working: their clinic (switchable when they have several) or the platform console --}}
        <a href="{{ $canSwitchClinic ? route('clinics.choose') : '#' }}" class="sidebar-workspace" title="{{ $workspaceName }}" @unless ($canSwitchClinic) aria-disabled="true" @endunless>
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

        <nav>
            <ul class="sidebar-nav">
                @foreach ($menu as $item)
                    <x-layouts.app.sidebar-item :item="$item" :badges="$badges" />
                @endforeach
            </ul>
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
            <form method="POST" action="{{ route('logout') }}" data-sign-out>
                @csrf
                <button type="submit" class="sidebar-user-out" title="Sign out" aria-label="Sign out"><i class="ti ti-logout" aria-hidden="true"></i></button>
            </form>
        </div>
    @endif
</aside>
