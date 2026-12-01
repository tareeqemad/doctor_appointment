{{--
    Line icons for the app shell (header): one stroke weight, rounded ends, drawn in currentColor.
    <x-icon name="search" />      names: panel-left, search, sun, moon, chevrons
    Pages keep using Tabler (ti ti-*); these are for the chrome, where every pixel shows.
--}}
@props(['name'])

<svg {{ $attributes->class('ui-icon') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('panel-left')
            <rect x="3" y="3.5" width="18" height="17" rx="3.5" />
            <path d="M9.5 3.5v17" />
            <path d="M14.5 10l2 2-2 2" />
            @break
        @case('search')
            <circle cx="11" cy="11" r="6.5" />
            <path d="M20 20l-4.2-4.2" />
            @break
        @case('sun')
            <circle cx="12" cy="12" r="3.75" />
            <path d="M12 3v1.5M12 19.5V21M3 12h1.5M19.5 12H21M5.6 5.6l1.1 1.1M17.3 17.3l1.1 1.1M5.6 18.4l1.1-1.1M17.3 6.7l1.1-1.1" />
            @break
        @case('moon')
            <path d="M20.5 14.2A8.5 8.5 0 1 1 9.8 3.5a6.8 6.8 0 0 0 10.7 10.7z" />
            @break
        @case('chevrons')
            <path d="M8 9.5l4-4 4 4" />
            <path d="M8 14.5l4 4 4-4" />
            @break
    @endswitch
</svg>
