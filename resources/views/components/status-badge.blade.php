{{--
    Coloured status pill for any enum implementing App\Contracts\HasBadge.
    <x-status-badge :status="$patient->status" />
--}}
@props(['status'])

<span {{ $attributes->class(['badge', 'badge-status', "bg-{$status->color()}-transparent", "text-{$status->color()}"]) }}>
    {{ $status->label() }}
</span>
