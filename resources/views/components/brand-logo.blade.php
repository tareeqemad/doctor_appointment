{{--
    The product mark and name. The name is text in the page font and colour, so it works on any
    background, in both modes and in the collapsed sidebar (where only the mark shows).
--}}
@php($gradient = 'brand-'.substr(md5(uniqid('', true)), 0, 6))

<span {{ $attributes->class('brand') }}>
    <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true">
        <defs>
            <linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="40" y2="40" gradientUnits="userSpaceOnUse">
                <stop stop-color="#3B82F6"/><stop offset="1" stop-color="#4F46E5"/>
            </linearGradient>
        </defs>
        <rect width="40" height="40" rx="11" fill="url(#{{ $gradient }})"/>
        <rect x="16" y="8.5" width="8" height="23" rx="4" fill="#fff"/>
        <rect x="8.5" y="16" width="23" height="8" rx="4" fill="#fff"/>
    </svg>
    <span class="brand-name">{{ config('app.name') }}</span>
</span>
