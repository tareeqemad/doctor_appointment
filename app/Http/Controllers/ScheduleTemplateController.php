<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentCategory;
use App\Enums\BlockType;
use App\Filters\ScheduleTemplateFilter;
use App\Http\Requests\Schedules\ScheduleTemplateRequest;
use App\Http\Resources\ScheduleTemplateResource;
use App\Models\Location;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Schedules: each provider's working week at a location (the hours availability is computed from). */
class ScheduleTemplateController extends Controller
{
    public function index(): Response
    {
        $filters = ScheduleTemplateFilter::current();

        $query = ScheduleTemplate::query()
            ->with('provider', 'location', 'blocks')
            ->where('is_date_override', false)
            ->filter($filters)
            ->orderBy(Provider::select('last_name')->whereColumn('providers.id', 'schedule_templates.provider_id'))
            ->orderByDesc('starts_on')
            ->orderBy('id');

        return Inertia::render('schedules/Index', [
            'templates' => Inertia::scroll(fn () => ScheduleTemplateResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'periods' => collect(ScheduleTemplateFilter::PERIODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'providers' => fn () => Provider::query()->with('locations:id,ulid')->where('is_active', true)->orderBy('last_name')->get()
                ->map(fn (Provider $provider) => [
                    'value' => $provider->ulid,
                    'label' => trim("{$provider->first_name} {$provider->last_name}, {$provider->credential_suffix}", ', '),
                    'locations' => $provider->locations->pluck('ulid'),
                ]),
            'locations' => fn () => Location::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Location $location) => ['value' => $location->ulid, 'label' => $location->name]),
            'blockTypes' => enum_options(BlockType::class),
            'categories' => enum_options(AppointmentCategory::class),
            'figures' => fn () => [
                ['label' => 'Schedules', 'value' => ScheduleTemplate::where('is_date_override', false)->count()],
                ['label' => 'Providers with hours', 'value' => ScheduleTemplate::where('is_date_override', false)->distinct('provider_id')->count('provider_id'), 'tone' => 'success'],
                ['label' => 'Active providers without hours', 'value' => Provider::where('is_active', true)->whereDoesntHave('scheduleTemplates')->count(), 'tone' => 'warning'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        ScheduleTemplateFilter::remember($request);

        return to_route('schedules.index');
    }

    public function store(ScheduleTemplateRequest $request): RedirectResponse
    {
        $this->save(new ScheduleTemplate, $request);

        return back()->with('success', 'Schedule added.');
    }

    public function update(ScheduleTemplateRequest $request, ScheduleTemplate $scheduleTemplate): RedirectResponse
    {
        $this->save($scheduleTemplate, $request);

        return back()->with('success', 'Schedule saved.');
    }

    /** The blocks are replaced as a whole: the week is edited as one form. */
    private function save(ScheduleTemplate $template, ScheduleTemplateRequest $request): void
    {
        DB::transaction(function () use ($template, $request) {
            $template->fill($request->templateAttributes())->save();
            $template->blocks()->delete();
            $template->blocks()->createMany($request->blocks()->all());
        });
    }
}
