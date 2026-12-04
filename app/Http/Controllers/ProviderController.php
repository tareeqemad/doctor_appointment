<?php

namespace App\Http\Controllers;

use App\Enums\NewPatientPolicy;
use App\Enums\SuperbillShows;
use App\Filters\ProviderFilter;
use App\Http\Requests\Providers\ProviderRequest;
use App\Http\Resources\ProviderResource;
use App\Models\Location;
use App\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Providers: the clinicians patients are booked with, and the locations they work at. */
class ProviderController extends Controller
{
    public function index(): Response
    {
        $filters = ProviderFilter::current();

        $query = Provider::query()
            ->with(['locations' => fn ($locations) => $locations->orderBy('name'), 'licenses', 'supervisor:id,ulid'])
            ->filter($filters)
            ->orderByDesc('is_active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');

        return Inertia::render('providers/Index', [
            'providers' => Inertia::scroll(fn () => ProviderResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => collect(ProviderFilter::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'locations' => fn () => Location::query()->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (Location $location) => ['value' => $location->ulid, 'label' => $location->name, 'is_active' => $location->is_active]),
            'credentials' => fn () => constants('provider_credentials'),
            'disciplines' => fn () => constants('disciplines'),
            'policies' => enum_options(NewPatientPolicy::class),
            // a pre-licensed clinician's supervisor, printed on their superbills
            'supervisors' => fn () => Provider::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Provider $provider) => ['value' => $provider->ulid, 'label' => $provider->display_name, 'is_active' => $provider->is_active]),
            'superbillShows' => enum_options(SuperbillShows::class),
            'colors' => config('ui.calendar_colors'),
            'states' => config('ui.us_states'),
            'figures' => fn () => [
                ['label' => 'Providers', 'value' => Provider::count()],
                ['label' => 'Active', 'value' => Provider::where('is_active', true)->count(), 'tone' => 'success'],
                ['label' => 'Taking new patients', 'value' => Provider::where('is_active', true)->where('new_patient_policy', NewPatientPolicy::Anyone)->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        ProviderFilter::remember($request);

        return to_route('providers.index');
    }

    public function store(ProviderRequest $request): RedirectResponse
    {
        $provider = $this->save(new Provider, $request);

        return back()->with('success', "{$provider->full_name} added.");
    }

    public function update(ProviderRequest $request, Provider $provider): RedirectResponse
    {
        $this->save($provider, $request);

        return back()->with('success', "{$provider->full_name} saved.");
    }

    private function save(Provider $provider, ProviderRequest $request): Provider
    {
        return DB::transaction(function () use ($provider, $request) {
            $provider->fill($request->providerAttributes())->save();
            $provider->locations()->sync($request->locationIds());
            $provider->licenses()->delete();
            $provider->licenses()->createMany($request->licenses());

            return $provider;
        });
    }
}
