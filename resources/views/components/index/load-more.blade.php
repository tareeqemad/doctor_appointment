{{--
    Infinite-scroll sentinel under an index table (behaviour: resources/js/infinite-scroll.js).
    <x-index.load-more :paginator="$patients" target="patientRows" />

    target → id of the <tbody> the next rows are appended to (<x-index.table body-id="...">)
--}}
@props(['paginator', 'target'])

@if ($paginator->hasMorePages())
    <div class="index-more" data-load-more data-target="{{ $target }}" data-next="{{ $paginator->nextPageUrl() }}" aria-busy="false">
        {{-- shown while a batch loads --}}
        <div class="index-loading" aria-hidden="true">
            <span class="index-loading-label"><span class="index-spinner"></span> Loading more…</span>
            @for ($i = 0; $i < 3; $i++)
                <div class="index-skeleton"><i></i><b></b><b></b><b></b></div>
            @endfor
        </div>
        <p class="index-more-status" data-load-status role="status" aria-live="polite" hidden></p>
        <button type="button" class="btn btn-light index-more-button" data-load-button hidden>Load more</button>
    </div>
@endif
