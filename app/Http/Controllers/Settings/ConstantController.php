<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Lookup lists: the lists (parent) with their values (child) for the current clinic. */
class ConstantController extends Controller
{
    public function index(): Response
    {
        $lists = Constant::query()
            ->with(['details' => fn ($query) => $query
                ->where('organization_id', tenant_id())
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('name')
            ->get();

        return Inertia::render('settings/Constants', [
            'lists' => $lists->map(fn (Constant $list) => [
                'code' => $list->code,
                'name' => $list->name,
                'values' => $list->details->map(fn (ConstantDetail $value) => $value->only('code', 'name', 'is_active')),
            ]),
        ]);
    }
}
