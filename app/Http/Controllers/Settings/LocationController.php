<?php

namespace App\Http\Controllers\Settings;

use App\Filters\LocationFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LocationRequest;
use App\Http\Resources\Settings\LocationResource;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Locations: the clinic's sites (address, phone, time zone, office hours), opened and closed. */
class LocationController extends Controller
{
    public function index(): Response
    {
        $filters = LocationFilter::current();

        $query = Location::query()
            ->with('hours')
            ->withCount('providers')
            ->filter($filters)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('settings/Locations', [
            'locations' => Inertia::scroll(fn () => LocationResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => collect(LocationFilter::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'timezones' => config('ui.timezones'),
            'states' => config('ui.us_states'),
            'figures' => fn () => [
                ['label' => 'Locations', 'value' => Location::count()],
                ['label' => 'Open', 'value' => Location::where('is_active', true)->count(), 'tone' => 'success'],
                ['label' => 'Closed', 'value' => Location::where('is_active', false)->count(), 'tone' => 'warning'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        LocationFilter::remember($request);

        return to_route('settings.locations.index');
    }

    public function store(LocationRequest $request): RedirectResponse
    {
        $location = DB::transaction(function () use ($request) {
            $location = Location::create($request->locationAttributes());
            $this->saveHours($location, $request->officeHours());

            return $location;
        });

        return back()->with('success', "{$location->name} added.");
    }

    public function update(LocationRequest $request, Location $location): RedirectResponse
    {
        DB::transaction(function () use ($request, $location) {
            $location->update($request->locationAttributes());
            $this->saveHours($location, $request->officeHours());
        });

        return back()->with('success', "{$location->name} saved.");
    }

    /** @param  list<array{day_of_week: int, opens_at: string, closes_at: string}>|null  $week the open days (the rest are closed); null keeps the hours as they are */
    private function saveHours(Location $location, ?array $week): void
    {
        if ($week === null) {
            return;
        }

        $location->hours()->whereNotIn('day_of_week', array_column($week, 'day_of_week'))->get()->each->delete();
        foreach ($week as $day) {
            $location->hours()->updateOrCreate(['day_of_week' => $day['day_of_week']], [...$day, 'organization_id' => $location->organization_id]);
        }
    }
}
