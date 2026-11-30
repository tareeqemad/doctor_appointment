{{--
    Filter form for an index page (fields grid + Search / Clear buttons).
    Posts to the resource's filter route; values are kept in the session, never in the URL.

    <x-index.filters :action="route('patients.filter')" :filters="$filters">
        <x-index.filter-field label="Search" for="filterSearch"> <input ...> </x-index.filter-field>
        ...
    </x-index.filters>
--}}
@props(['action', 'filters'])

<form method="POST" action="{{ $action }}" role="search" {{ $attributes->class(['index-filters']) }} data-index-filters>
    @csrf
    <div class="filter-fields">
        {{ $slot }}
    </div>
    <div class="filter-actions">
        <button type="submit" class="btn btn-primary"><i class="ti ti-search" aria-hidden="true"></i> Search</button>
        <button type="button" class="btn btn-reset" data-filter-reset @disabled(! $filters->isActive())>
            <i class="ti ti-eraser" aria-hidden="true"></i> Clear filters
        </button>
    </div>
</form>
