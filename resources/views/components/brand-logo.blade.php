{{--
    App logo: rounded gradient tile with a medical cross + wordmark from config('app.name').
    With more than one word, the last word is tinted ("Vistora Health" → "Vistora" + blue "Health").

    The theme shows/hides these by class depending on menu colour and collapsed state:
      desktop-logo                 → full logo on light backgrounds
      desktop-dark / desktop-white → full logo on dark backgrounds
      toggle-*                     → mark only (collapsed sidebar / mobile)

    Each SVG gets its own gradient id: browsers don't paint a gradient defined
    inside a hidden (display:none) SVG, and several copies are hidden at once.
--}}
@php
    $words = explode(' ', config('app.name'));
    $accent = count($words) > 1 ? array_pop($words) : null;
    $lead = implode(' ', $words);
    $width = 50 + (int) (mb_strlen(config('app.name')) * 11.2);
    $uid = 'logo'.substr(md5(uniqid('', true)), 0, 6);

    $mark = fn (string $id) => <<<SVG
        <defs>
            <linearGradient id="{$id}" x1="0" y1="0" x2="40" y2="40" gradientUnits="userSpaceOnUse">
                <stop stop-color="#3B82F6"/><stop offset="1" stop-color="#4F46E5"/>
            </linearGradient>
        </defs>
        <rect width="40" height="40" rx="11" fill="url(#{$id})"/>
        <circle cx="9" cy="8" r="12" fill="#fff" opacity=".12"/>
        <rect x="16" y="8.5" width="8" height="23" rx="4" fill="#fff"/>
        <rect x="8.5" y="16" width="23" height="8" rx="4" fill="#fff"/>
        <circle cx="20" cy="20" r="2.6" fill="url(#{$id})"/>
    SVG;
@endphp

@foreach (['desktop-logo' => ['#0F172A', '#2563EB'], 'desktop-dark' => ['#FFFFFF', '#93C5FD'], 'desktop-white' => ['#FFFFFF', '#93C5FD']] as $class => [$ink, $tint])
    <svg class="{{ $class }}" viewBox="0 0 {{ $width }} 40" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="{{ config('app.name') }}">
        {!! $mark("{$uid}{$loop->index}") !!}
        <text x="50" y="27" font-family="'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', sans-serif" font-size="19" letter-spacing="-0.4">
            <tspan fill="{{ $ink }}" font-weight="800">{{ $lead }}</tspan>@if ($accent)<tspan fill="{{ $tint }}" font-weight="600"> {{ $accent }}</tspan>@endif
        </text>
    </svg>
@endforeach

@foreach (['toggle-logo', 'toggle-dark', 'toggle-white'] as $class)
    <svg class="{{ $class }}" viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="{{ config('app.name') }}">
        {!! $mark("{$uid}t{$loop->index}") !!}
    </svg>
@endforeach
