{{--
    Standard card (same pattern as the Noor project's np-card):
    tinted header strip with optional icon chip, bold title, muted subtitle, actions on the right.

    <x-card title="Today's schedule" subtitle="12 appointments" icon="ti ti-calendar-time" flush>
        <x-slot:actions> <a class="btn btn-sm btn-light">View all</a> </x-slot:actions>
        ...body...
        <x-slot:footer> ... </x-slot:footer>
    </x-card>

    flush → body without padding (full-width tables / lists)
--}}
@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'flush' => false,
])

<section {{ $attributes->class(['card', 'app-card']) }}>
    @if ($title || isset($actions))
        <div class="card-header">
            <div class="card-head-main">
                @if ($icon)
                    <span class="card-head-icon"><i class="{{ $icon }}"></i></span>
                @endif
                <div class="min-w-0">
                    <h3 class="card-title">{{ $title }}</h3>
                    @if ($subtitle)
                        <span class="card-subtitle">{{ $subtitle }}</span>
                    @endif
                </div>
            </div>
            @isset($actions)
                <div class="card-head-actions">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['card-body', 'p-0' => $flush])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="card-footer">{{ $footer }}</div>
    @endisset
</section>
