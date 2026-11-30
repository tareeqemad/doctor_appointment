<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\MoveConstantDetail;
use App\Http\Controllers\Controller;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MoveConstantDetailController extends Controller
{
    public function __invoke(Request $request, Constant $constant, string $code, MoveConstantDetail $move): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $move->handle(ConstantDetail::findInList($constant, $code), $direction);

        return back();
    }
}
