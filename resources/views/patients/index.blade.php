<x-layouts.app title="Patients" :breadcrumbs="['Patients' => null]">
    <x-card title="Patient records" icon="ti ti-users">
        @if (Route::has('patients.create'))
            <x-slot:actions>
                <a href="{{ route('patients.create') }}" class="btn btn-primary"><i class="ti ti-user-plus"></i> New patient</a>
            </x-slot:actions>
        @endif

        <x-index.filters :action="route('patients.filter')" :filters="$filters">
            <x-index.filter-field label="Search" for="filterSearch" name="search">
                <input type="search" class="form-control @error('search') is-invalid @enderror" id="filterSearch" name="search"
                       value="{{ old('search', $filters->value('search')) }}" placeholder="Name, MRN or phone" autocomplete="off">
            </x-index.filter-field>

            <x-index.filter-field label="Date of birth" for="filterDob" name="date_of_birth">
                <input type="text" class="form-control @error('date_of_birth') is-invalid @enderror" id="filterDob" name="date_of_birth"
                       value="{{ old('date_of_birth', $filters->value('date_of_birth')) }}" placeholder="MM/DD/YYYY"
                       data-datepicker data-max-date="today" autocomplete="off">
            </x-index.filter-field>

            <x-index.filter-field label="Status" for="filterStatus" name="status">
                <select class="form-select @error('status') is-invalid @enderror" id="filterStatus" name="status">
                    <option value="">All statuses</option>
                    @foreach (App\Enums\PatientStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(old('status', $filters->value('status')) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-index.filter-field>
        </x-index.filters>

        <hr class="index-rule">

        <x-index.figures :items="$figures" />

        <x-index.table body-id="patientRows">
            <x-slot:head>
                <th>Patient</th>
                <th>Date of birth</th>
                <th>Sex</th>
                <th>Phone</th>
                <th>Status</th>
                <th>Registered</th>
            </x-slot:head>

            @include('patients.partials.rows', ['rows' => $patients])

            @if ($patients->isEmpty())
                <x-index.empty-row :colspan="6" :filters="$filters" icon="ti ti-users"
                                   message="No patients yet. Registered patients will appear here." />
            @endif
        </x-index.table>

        <x-index.load-more :paginator="$patients" target="patientRows" />

        <x-index.footer :loaded="$patients->count()" :total="$total" noun="patient" target="patientRows" />
    </x-card>
</x-layouts.app>
