{{--
    Under the table: "Showing 200 of 1,234 patients". The first number grows as rows stream in.
    <x-index.footer :loaded="$patients->count()" :total="$total" noun="patient" target="patientRows" />
--}}
@props(['loaded', 'total', 'noun', 'target'])

@if ($total > 0)
    <div class="index-footer">
        <span>
            Showing <b data-loaded-count="{{ $target }}">{{ number_format($loaded) }}</b>
            of <b>{{ number_format($total) }}</b> {{ str($noun)->plural($total) }}
        </span>
    </div>
@endif
