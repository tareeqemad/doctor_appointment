{{-- One labelled field in the filter grid. Shows the validation error for "name" when present. --}}
@props(['label', 'for', 'name' => null])

<div {{ $attributes->class(['filter-field']) }}>
    <label class="form-label" for="{{ $for }}">{{ $label }}</label>
    {{ $slot }}
    @if ($name)
        @error($name)<small class="invalid-feedback d-block">{{ $message }}</small>@enderror
    @endif
</div>
