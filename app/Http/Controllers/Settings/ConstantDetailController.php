<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreConstantDetailRequest;
use App\Http\Requests\Settings\UpdateConstantDetailRequest;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Illuminate\Http\RedirectResponse;

/** Values of a lookup list. A value is never deleted, only retired (is_active = false). */
class ConstantDetailController extends Controller
{
    public function store(StoreConstantDetailRequest $request, Constant $constant): RedirectResponse
    {
        ConstantDetail::create([
            'organization_id' => tenant_id(),
            'constant_id' => $constant->id,
            'code' => $request->code(),
            'name' => $request->validated('name'),
            'sort_order' => ConstantDetail::of($constant->code)->max('sort_order') + 10,
        ]);

        return back()->with('success', 'Value added.');
    }

    public function update(UpdateConstantDetailRequest $request, Constant $constant, string $code): RedirectResponse
    {
        ConstantDetail::findInList($constant, $code)->update($request->validated());

        return back()->with('success', 'Value saved.');
    }
}
