<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Lookup lists: the lists on the left, the values of the chosen list on the right. */
class ConstantController extends Controller
{
    public function index(Request $request): Response
    {
        $lists = Constant::query()
            ->withCount(['details as active_count' => fn ($query) => $query->where('organization_id', tenant_id())->where('is_active', true)])
            ->orderBy('name')
            ->get();

        $selected = $lists->firstWhere('code', $request->query('list')) ?? $lists->first();

        return Inertia::render('settings/Constants', [
            'lists' => $lists->map->only('code', 'name', 'active_count'),
            'selected' => $selected?->only('code', 'name', 'description'),
            'values' => $selected
                ? ConstantDetail::of($selected->code)->get(['code', 'name', 'is_active'])
                : [],
        ]);
    }
}
