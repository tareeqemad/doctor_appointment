<?php

namespace App\Http\Controllers\Settings;

use App\Filters\ConstantFilter;
use App\Http\Controllers\Controller;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Lookup lists: the lists (parent) with their values (child) for the current clinic. */
class ConstantController extends Controller
{
    public function index(): Response
    {
        $filters = ConstantFilter::current();

        $query = Constant::query()
            ->with(['details' => fn ($details) => $details
                ->where('organization_id', tenant_id())
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->filter($filters)
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('settings/Constants', [
            'lists' => Inertia::scroll(fn () => tap(
                (clone $query)->simplePaginate(config('ui.index.per_page')),
                fn ($page) => $page->through(fn (Constant $list) => [
                    'code' => $list->code,
                    'name' => $list->name,
                    // a list of standard codes (CPT): the code is typed, in this format
                    'entered_code' => $list->enteredCode() === null ? null : collect($list->enteredCode())->only('label', 'example'),
                    'values' => $list->details->map(fn (ConstantDetail $value) => $value->only('code', 'name', 'is_active')),
                ]),
            ))->matchOn('data.code'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'states' => collect(ConstantFilter::STATES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'figures' => fn () => [
                ['label' => 'Lists', 'value' => Constant::count()],
                ['label' => 'Active values', 'value' => ConstantDetail::where('organization_id', tenant_id())->where('is_active', true)->count(), 'tone' => 'success'],
                ['label' => 'Turned off', 'value' => ConstantDetail::where('organization_id', tenant_id())->where('is_active', false)->count(), 'tone' => 'warning'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        ConstantFilter::remember($request);

        return to_route('settings.constants.index');
    }
}
