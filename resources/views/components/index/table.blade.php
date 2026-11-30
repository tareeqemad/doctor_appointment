{{--
    Index table: tinted header, striped rows, rounded frame.
    <x-index.table body-id="patientRows">
        <x-slot:head> <th>Name</th> ... </x-slot:head>
        @include('patients.partials.rows', ['rows' => $patients])
    </x-index.table>

    body-id → id of <tbody>, the target that infinite scroll appends rows to.
--}}
@props(['bodyId' => null])

<div class="index-table-wrap">
    <table {{ $attributes->class(['index-table']) }}>
        <thead>
            <tr>{{ $head }}</tr>
        </thead>
        <tbody @if ($bodyId) id="{{ $bodyId }}" @endif>
            {{ $slot }}
        </tbody>
    </table>
</div>
