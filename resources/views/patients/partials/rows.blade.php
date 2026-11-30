{{-- Patient rows. Used for the first page and for every infinite-scroll batch ($rows). --}}
@foreach ($rows as $patient)
    <tr data-row-id="{{ $patient->ulid }}">
        <td>
            <div class="patient-cell">
                <span class="patient-initials">{{ $patient->initials }}</span>
                <div>
                    <div class="fw-semibold">{{ $patient->full_name }}</div>
                    <div class="fs-12 text-muted">{{ $patient->mrn }}</div>
                </div>
            </div>
        </td>
        <td>
            {{ $patient->date_of_birth->format('m/d/Y') }}
            <span class="text-muted">({{ $patient->age }}y)</span>
        </td>
        <td title="{{ $patient->sex_at_birth->label() }}">{{ $patient->sex_at_birth->short() }}</td>
        <td>{{ $patient->primaryPhone?->formatted ?? '—' }}</td>
        <td><x-status-badge :status="$patient->status" /></td>
        <td class="text-muted">{{ $patient->created_at->format('M j, Y') }}</td>
    </tr>
@endforeach
