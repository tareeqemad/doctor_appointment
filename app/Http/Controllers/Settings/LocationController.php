<?php

namespace App\Http\Controllers\Settings;

use App\Filters\LocationFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LocationRequest;
use App\Http\Resources\Settings\LocationResource;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Locations: the clinic's sites (address, phone, time zone), opened and closed. */
class LocationController extends Controller
{
    public function index(): Response
    {
        $filters = LocationFilter::current();

        $query = Location::query()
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
        $location = Location::create($request->locationAttributes());

        return back()->with('success', "{$location->name} added.");
    }

    public function update(LocationRequest $request, Location $location): RedirectResponse
    {
        $location->update($request->locationAttributes());

        return back()->with('success', "{$location->name} saved.");
    }
}
