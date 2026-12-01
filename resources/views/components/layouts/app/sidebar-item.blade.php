{{--
    One entry from config/navigation.php: a section heading, a link, or a group.
    Items whose route doesn't exist yet are hidden (a planned module shouldn't sit in the menu),
    and so are items the user's roles don't allow ('can'). A heading shows only when its section
    has at least one visible link (see sidebar.blade.php).
--}}
@props(['item'])

@php
    $isActive = fn (array $link) => request()->routeIs($link['active'] ?? $link['route']);
    $children = collect($item['children'] ?? [])->filter(fn ($child) => Route::has($child['route']));
    $open = $children->contains(fn ($child) => $isActive($child));
@endphp

@if (isset($item['category']))
    <li class="slide__category"><span class="category-name">{{ $item['category'] }}</span></li>

@elseif (isset($item['children']))
    <li @class(['slide', 'has-sub', 'open active' => $open])>
        <a href="javascript:void(0);" @class(['side-menu__item', 'active' => $open])>
            <i class="{{ $item['icon'] }} side-menu__icon"></i>
            <span class="side-menu__label">{{ $item['label'] }}</span>
            <i class="ti ti-chevron-right side-menu__angle"></i>
        </a>
        <ul class="slide-menu child1" @style(['display: block' => $open])>
            @foreach ($children as $child)
                <li class="slide">
                    <a href="{{ route($child['route']) }}" @class(['side-menu__item', 'active' => $isActive($child)])>{{ $child['label'] }}</a>
                </li>
            @endforeach
        </ul>
    </li>

@else
    <li @class(['slide', 'active' => $isActive($item)])>
        <a href="{{ route($item['route']) }}" @class(['side-menu__item', 'active' => $isActive($item)])>
            <i class="{{ $item['icon'] }} side-menu__icon"></i>
            <span class="side-menu__label">{{ $item['label'] }}</span>
        </a>
    </li>
@endif
