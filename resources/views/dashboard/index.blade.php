<x-layouts.app title="Dashboard" subtitle="Here's what's happening at your clinic today." :breadcrumbs="['Dashboard' => null]">
    <x-slot:actions>
        <a href="#" class="btn btn-light"><i class="ti ti-user-plus me-1"></i>New patient</a>
        <a href="#" class="btn btn-primary btn-wave"><i class="ti ti-calendar-plus me-1"></i>New appointment</a>
    </x-slot:actions>

    <div class="row">
        @foreach ($stats as $stat)
            <div class="col-sm-6 col-xl-3">
                <x-stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']"
                             :color="$stat['color']" :hint="$stat['hint']" />
            </div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-xl-8">
            <x-card title="Today's schedule" subtitle="{{ now()->format('l, F j') }}" icon="ti ti-calendar-time" flush>
                <x-slot:actions>
                    <a href="#" class="btn btn-sm btn-light"><i class="ti ti-calendar me-1"></i>View calendar</a>
                </x-slot:actions>

                <div class="table-responsive">
                    <table class="table table-hover text-nowrap">
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Visit type</th>
                                <th>Provider</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($appointments as $appointment)
                                <tr>
                                    <td class="fw-semibold">{{ $appointment['time'] }}</td>
                                    <td>
                                        <div class="patient-cell">
                                            <span class="patient-initials">{{ str($appointment['patient'])->explode(' ')->map(fn ($part) => $part[0])->take(-2)->join('') }}</span>
                                            <div>
                                                <div class="fw-semibold">{{ $appointment['patient'] }}</div>
                                                <div class="fs-12 text-muted">{{ $appointment['mrn'] }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $appointment['type'] }}</td>
                                    <td>{{ $appointment['provider'] }}</td>
                                    <td><x-status-badge :status="$appointment['status']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        <div class="col-xl-4">
            <x-card title="AI agent activity" subtitle="Last 24 hours" icon="ti ti-robot">
                <ul class="activity-feed">
                    <li>
                        <span class="activity-icon tone-success"><i class="ti ti-circle-check"></i></span>
                        <div>
                            <div>Booked a follow-up for <b>Sample Patient C</b></div>
                            <div class="activity-time">12 minutes ago</div>
                        </div>
                    </li>
                    <li>
                        <span class="activity-icon tone-primary"><i class="ti ti-calendar-plus"></i></span>
                        <div>
                            <div>Rescheduled <b>Sample Patient D</b> to 10:15 AM</div>
                            <div class="activity-time">1 hour ago</div>
                        </div>
                    </li>
                    <li>
                        <span class="activity-icon tone-warning"><i class="ti ti-headset"></i></span>
                        <div>
                            <div>Handed off an insurance question to the front desk</div>
                            <div class="activity-time">3 hours ago</div>
                        </div>
                    </li>
                </ul>
                <x-slot:footer>
                    <a href="#" class="d-inline-flex align-items-center gap-1 fs-13">Open conversations <i class="ti ti-arrow-right"></i></a>
                </x-slot:footer>
            </x-card>
        </div>
    </div>
</x-layouts.app>
