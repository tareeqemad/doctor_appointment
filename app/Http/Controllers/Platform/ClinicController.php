<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Imports\CheckPatientImport;
use App\Actions\Platform\CreateClinic;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicHealth;
use App\Enums\ImportEntity;
use App\Enums\SubscriptionStatus;
use App\Filters\ClinicFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreClinicRequest;
use App\Http\Requests\Platform\UpdateClinicStatusRequest;
use App\Http\Resources\Platform\ClinicResource;
use App\Models\Appointment;
use App\Models\DataImport;
use App\Models\Organization;
use App\Models\OrganizationMessagingAccount;
use App\Models\OrganizationUser;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Specialty;
use App\Models\UsageRecord;
use App\Support\Platform\ClinicHealthReport;
use App\Support\Settings\SetupChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;

/** Platform → Clinics: every clinic on the platform, signing new ones up, suspending. */
class ClinicController extends Controller
{
    /** The clinic's latest imports on its page. */
    private const IMPORTS_SHOWN = 5;

    public function index(): Response
    {
        $filters = ClinicFilter::current();

        $query = Organization::query()
            ->with('latestSubscription.plan')
            ->withCount(['providers as active_providers_count' => fn (Builder $q) => $q->where('is_active', true)])
            ->filter($filters)
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('platform/clinics/Index', [
            // each with how it is doing (setup, a stuck import, last sign-in): a few queries for the whole page
            'clinics' => Inertia::scroll(function () use ($query) {
                $page = (clone $query)->simplePaginate(config('ui.index.per_page'));
                $health = ClinicHealthReport::for($page->getCollection());

                return $page->through(fn (Organization $clinic) => [...ClinicResource::make($clinic)->resolve(), ...self::health($health[$clinic->id])]);
            })->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => ClinicFilter::statusOptions(),
            'plans' => fn () => $this->planOptions(),
            'specialties' => fn () => Specialty::orderBy('name')->get(['code', 'name'])->map(fn (Specialty $specialty) => ['value' => $specialty->code, 'label' => $specialty->name]),
            'timezones' => config('ui.timezones'),
            'figures' => fn () => [
                ['label' => 'Clinics', 'value' => Organization::count()],
                ['label' => 'Suspended', 'value' => Organization::where('is_active', false)->count(), 'tone' => 'danger'],
                ['label' => 'Joined this month', 'value' => Organization::where('created_at', '>=', now()->startOfMonth())->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    /**
     * How the clinic is doing: its setup, its staff's last sign-in, how much it uses Vistora, and its
     * imports from an old system (a stuck one is the first thing to look at). Counts only.
     *
     * @return array<string, mixed>
     */
    private function howItIsDoing(Organization $clinic): array
    {
        $report = ClinicHealthReport::for(collect([$clinic]))[$clinic->id];
        $sessions = Appointment::where('organization_id', $clinic->id);
        $stuck = DataImport::where('organization_id', $clinic->id)->stuck()->pluck('id');

        return [
            'health' => self::health($report),
            'setup' => array_map(fn (array $step) => ['label' => $step['label'], 'done' => $step['done']], SetupChecklist::forClinic($clinic->id)),
            // who works there: support can send an invitation again, hand a password, turn access off or on
            'staff' => OrganizationUser::where('organization_id', $clinic->id)->with('user', 'roles')->orderByDesc('is_active')->orderBy('id')->get()
                ->map(fn (OrganizationUser $member) => [
                    'id' => $member->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'roles' => $member->roles->pluck('name')->join(', '),
                    'is_active' => $member->is_active,
                    'last_sign_in' => $member->user->last_login_at?->diffForHumans(),
                    'has_two_factor' => $member->user->hasTwoFactor(),
                    'is_platform_staff' => $member->user->isPlatformStaff(),
                ]),
            'activity' => [
                'clients' => Patient::where('organization_id', $clinic->id)->count(),
                'booked_last_30_days' => (clone $sessions)->where('created_at', '>=', now()->subDays(30))->count(),
                'ahead' => (clone $sessions)->whereIn('status', AppointmentStatus::stillToCome())->where('starts_at', '>', now())->count(),
            ],
            'imports' => DataImport::where('organization_id', $clinic->id)->latest('id')->limit(self::IMPORTS_SHOWN)->get()
                ->map(fn (DataImport $import) => [
                    'id' => $import->id,
                    'what' => $import->entity === ImportEntity::Appointments ? 'Sessions ahead' : 'Clients',
                    'from' => $import->source_system_name,   // the system, never the file's name (it can be a client's)
                    'status' => badge($import->status),
                    'is_stuck' => $stuck->contains($import->id),
                    'when' => $import->created_at->format('M j, Y g:i A'),
                    'counts' => CheckPatientImport::counts($import),
                ]),
        ];
    }

    /**
     * @param  array{health: ClinicHealth, setup: array{done: int, of: int}, has_stuck_import: bool, last_sign_in_at: ?CarbonImmutable, texting: ?OrganizationMessagingAccount}  $report
     * @return array<string, mixed>
     */
    private static function health(array $report): array
    {
        return [
            'health' => badge($report['health']),
            'setup' => $report['setup'],
            'last_sign_in' => $report['last_sign_in_at']?->diffForHumans(),   // "3 days ago"; null: nobody has yet
            'texting' => $report['texting'] ? badge($report['texting']->status) : null,   // null: its Twilio isn't connected
            'texting_paused_reason' => $report['texting']?->paused_reason,
        ];
    }

    public function filter(Request $request): RedirectResponse
    {
        ClinicFilter::remember($request);

        return to_route('platform.clinics.index');
    }

    public function store(StoreClinicRequest $request, CreateClinic $createClinic): RedirectResponse
    {
        $clinic = $createClinic->handle($request->validated());

        return to_route('platform.clinics.show', $clinic)->with('success', "{$clinic->name} is on a free trial. The admin was emailed an invitation.");
    }

    public function show(Organization $organization): Response
    {
        $organization->load('currentSubscription', 'latestSubscription.plan', 'locations')
            ->loadCount([
                'providers as active_providers_count' => fn (Builder $q) => $q->where('is_active', true),
                'users as staff_count' => fn (Builder $q) => $q->where('organization_user.is_active', true),
            ]);

        $subscription = $organization->currentSubscription;

        return Inertia::render('platform/clinics/Show', [
            'clinic' => [
                ...ClinicResource::make($organization)->resolve(),
                'timezone' => config('ui.timezones')[$organization->timezone] ?? $organization->timezone,
                'staff_count' => $organization->staff_count,
                'locations' => $organization->locations->pluck('name'),
            ],
            'subscription' => $subscription ? [
                'plan_id' => $subscription->plan_id,
                'status' => $subscription->status->value,
                'provider_seats' => $subscription->provider_seats,
                'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
                'current_period_ends_on' => $subscription->current_period_ends_on->toDateString(),
                'cancellation_reason' => $subscription->cancellation_reason,
            ] : null,
            'usage' => $this->usageByMonth($organization),
            ...$this->howItIsDoing($organization),
            'plans' => $this->planOptions(),
            'statuses' => enum_options(SubscriptionStatus::class),
            'online_payments' => config('services.stripe.enabled'),
        ]);
    }

    /** Suspend (the clinic's staff can no longer sign in to it) or reactivate. */
    public function updateStatus(UpdateClinicStatusRequest $request, Organization $organization): RedirectResponse
    {
        $organization->update($request->validated());

        return back()->with('success', $organization->is_active ? "{$organization->name} is active again." : "{$organization->name} is suspended.");
    }

    /** @return list<array{value: int, label: string, detail: string, price_cents: int}> plans offered to new clinics */
    private function planOptions(): array
    {
        return Plan::where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (Plan $plan) => [
                'value' => $plan->id,
                'label' => $plan->name,
                'detail' => Number::currency($plan->price_per_provider_cents / 100, 'USD').' per provider',
                'price_cents' => $plan->price_per_provider_cents,
            ])
            ->all();
    }

    /** @return list<array{month: string, values: array<string, int>}> the last six months, newest first */
    private function usageByMonth(Organization $organization): array
    {
        return UsageRecord::monthlyTotals(6, $organization->id)
            ->reverse()
            ->map(fn (array $month) => ['month' => $month['month']->format('M Y'), 'values' => $month['values']])
            ->values()
            ->all();
    }
}
