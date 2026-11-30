{{--
    Empty list row. Two cases:
      - filters are active → "no results" + Clear filters (resets the page's filter form)
      - nothing exists yet → explain the first step, optional action button
--}}
@props([
    'colspan',
    'filters',
    'message',
    'icon' => 'ti ti-database-off',
    'action' => null,
    'actionUrl' => null,
])

<tr class="index-empty-row">
    <td colspan="{{ $colspan }}">
        <div class="index-empty">
            @if ($filters->isActive())
                <span class="index-empty-icon"><i class="ti ti-search-off" aria-hidden="true"></i></span>
                <p>No results match your filters.</p>
                <button type="button" class="btn btn-light" data-filter-reset>
                    <i class="ti ti-eraser" aria-hidden="true"></i> Clear filters
                </button>
            @else
                <span class="index-empty-icon"><i class="{{ $icon }}" aria-hidden="true"></i></span>
                <p>{{ $message }}</p>
                @if ($action && $actionUrl)
                    <a class="btn btn-primary" href="{{ $actionUrl }}"><i class="ti ti-plus" aria-hidden="true"></i> {{ $action }}</a>
                @endif
            @endif
        </div>
    </td>
</tr>
