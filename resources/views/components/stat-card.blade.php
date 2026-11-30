{{--
    KPI tile.
    <x-stat-card label="Today's appointments" :value="18" icon="ti ti-calendar" color="primary" hint="6 remaining" />

    color → primary | success | info | warning | danger | purple (tints icon, corner and hint pill)
--}}
@props([
    'label',
    'value',
    'icon',
    'color' => 'primary',
    'hint' => null,
])

<div {{ $attributes->class(['card', 'app-card', 'stat-card', "tone-{$color}"]) }}>
    <div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon"><i class="{{ $icon }}"></i></span>
        <div class="min-w-0">
            <div class="stat-label">{{ $label }}</div>
            <div class="stat-value">{{ $value }}</div>
            @if ($hint)
                <span class="stat-hint">{{ $hint }}</span>
            @endif
        </div>
    </div>
</div>
