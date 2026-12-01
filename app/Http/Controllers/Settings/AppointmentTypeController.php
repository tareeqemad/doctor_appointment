<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Filters\AppointmentTypeFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AppointmentTypeRequest;
use App\Http\Resources\Settings\AppointmentTypeResource;
use App\Models\AppointmentType;
use App\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Visit types: what can be booked, how long it takes, who offers it, and what Pulse may book. */
class AppointmentTypeController extends Controller
{
    public function index(): Response
    {
        $filters = AppointmentTypeFilter::current();

        $query = AppointmentType::query()
            ->with(['providers' => fn ($providers) => $providers->orderBy('last_name')])
            ->filter($filters)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('settings/VisitTypes', [
            'types' => Inertia::scroll(fn () => AppointmentTypeResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.code'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => collect(AppointmentTypeFilter::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'categories' => enum_options(AppointmentCategory::class),
            'modes' => enum_options(AllowedVisitMode::class),
            'approvalPolicies' => collect(ApprovalPolicy::cases())->map(fn (ApprovalPolicy $policy) => ['value' => $policy->value, 'label' => $policy->label(), 'description' => $policy->description()]),
            'colors' => config('ui.calendar_colors'),
            'providers' => fn () => Provider::query()->where('is_active', true)->orderBy('last_name')->get()
                ->map(fn (Provider $provider) => ['value' => $provider->ulid, 'label' => trim("{$provider->first_name} {$provider->last_name}, {$provider->credential_suffix}", ', ')]),
            'figures' => fn () => [
                ['label' => 'Visit types', 'value' => AppointmentType::count()],
                ['label' => 'Offered', 'value' => AppointmentType::where('is_active', true)->count(), 'tone' => 'success'],
                ['label' => 'Pulse can book', 'value' => AppointmentType::where('is_active', true)->where('can_agent_book', true)->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        AppointmentTypeFilter::remember($request);

        return to_route('settings.visit-types.index');
    }

    public function store(AppointmentTypeRequest $request): RedirectResponse
    {
        $type = $this->save(new AppointmentType, $request);

        return back()->with('success', "{$type->name} added.");
    }

    public function update(AppointmentTypeRequest $request, AppointmentType $appointmentType): RedirectResponse
    {
        $this->save($appointmentType, $request);

        return back()->with('success', "{$appointmentType->name} saved.");
    }

    private function save(AppointmentType $type, AppointmentTypeRequest $request): AppointmentType
    {
        return DB::transaction(function () use ($type, $request) {
            $type->fill($request->typeAttributes())->save();
            $type->providers()->sync($request->providerIds());

            return $type;
        });
    }
}
