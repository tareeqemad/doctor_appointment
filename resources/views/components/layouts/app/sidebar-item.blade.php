{{--
    One entry of the sidebar: a section heading, a link, or a group of links (opened by shell.js).
    Entries arrive already filtered by App\Support\Navigation (built, allowed, not empty).
    A title on every link: the collapsed sidebar shows icons only.
--}}
@props(['item', 'badges' => []])

@php
    $isActive = fn (array $link) => request()->routeIs($link['active'] ?? $link['route']);
    $children = collect($item['children'] ?? []);
    $open = $children->contains(fn ($child) => $isActive($child));
    $badge = isset($item['count']) ? ($badges[$item['count']] ?? null) + ['count' => 0, 'urgent' => false] : null;
@endphp

@if (isset($item['category']))
    <li class="nav-section">{{ $item['category'] }}</li>

@elseif ($children->isNotEmpty())
    <li @class(['nav-group', 'is-open' => $open, 'has-active' => $open])>
        <button type="button" class="nav-link" data-nav-group aria-expanded="{{ $open ? 'true' : 'false' }}" title="{{ $item['label'] }}">
            <i class="{{ $item['icon'] }} nav-icon" aria-hidden="true"></i>
            <span class="nav-label">{{ $item['label'] }}</span>
            <i class="ti ti-chevron-right nav-chevron" aria-hidden="true"></i>
        </button>
        <ul class="nav-sub">
            @foreach ($children as $child)
                <li>
                    <a href="{{ route($child['route']) }}" @class(['nav-link', 'is-active' => $isActive($child)]) @if ($isActive($child)) aria-current="page" @endif>
                        <span class="nav-label">{{ $child['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </li>

@else
    <li>
        <a href="{{ route($item['route']) }}" @class(['nav-link', 'is-active' => $isActive($item)]) title="{{ $item['label'] }}" @if ($isActive($item)) aria-current="page" @endif>
            <i class="{{ $item['icon'] }} nav-icon" aria-hidden="true"></i>
            <span class="nav-label">{{ $item['label'] }}</span>
            @if ($badge)
                {{-- kept up to date on every page visit by shell.js (the 'waiting' prop) --}}
                <span @class(['nav-count', 'is-urgent' => $badge['urgent']]) data-nav-count="{{ $item['count'] }}" @if (! $badge['count']) hidden @endif>{{ $badge['count'] > 99 ? '99+' : $badge['count'] }}</span>
            @endif
        </a>
    </li>
@endif
