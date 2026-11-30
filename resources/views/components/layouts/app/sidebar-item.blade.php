{{-- One entry from config/navigation.php: a category heading, a link, or a dropdown. --}}
@props(['item'])

@php
    $isActive = fn (array $link) => request()->routeIs($link['active'] ?? $link['route']);
    $url = fn (array $link) => Route::has($link['route']) ? route($link['route']) : null;

    $children = $item['children'] ?? [];
    $open = collect($children)->contains(fn ($child) => $isActive($child));
    $soon = '<span class="side-menu__soon">Soon</span>';
@endphp

@if (isset($item['can']) && Gate::denies($item['can']))
    {{-- hidden: the user's roles don't include this permission --}}

@elseif (isset($item['category']))
    <li class="slide__category"><span class="category-name">{{ $item['category'] }}</span></li>

@elseif ($children)
    <li @class(['slide', 'has-sub', 'open active' => $open])>
        <a href="javascript:void(0);" @class(['side-menu__item', 'active' => $open])>
            <i class="{{ $item['icon'] }} side-menu__icon"></i>
            <span class="side-menu__label">{{ $item['label'] }}</span>
            <i class="fe fe-chevron-right side-menu__angle"></i>
        </a>
        <ul class="slide-menu child1" @style(['display: block' => $open])>
            <li class="slide side-menu__label1"><a href="javascript:void(0)">{{ $item['label'] }}</a></li>
            @foreach ($children as $child)
                <li class="slide">
                    <a href="{{ $url($child) ?? '#' }}"
                       @class(['side-menu__item', 'active' => $isActive($child), 'is-soon' => ! $url($child)])
                       @if (! $url($child)) aria-disabled="true" tabindex="-1" @endif>
                        {{ $child['label'] }}
                        @unless ($url($child)) {!! $soon !!} @endunless
                    </a>
                </li>
            @endforeach
        </ul>
    </li>

@else
    <li @class(['slide', 'active' => $isActive($item)])>
        <a href="{{ $url($item) ?? '#' }}"
           @class(['side-menu__item', 'active' => $isActive($item), 'is-soon' => ! $url($item)])
           @if (! $url($item)) aria-disabled="true" tabindex="-1" @endif>
            <i class="{{ $item['icon'] }} side-menu__icon"></i>
            <span class="side-menu__label">{{ $item['label'] }}</span>
            @unless ($url($item)) {!! $soon !!} @endunless
        </a>
    </li>
@endif
