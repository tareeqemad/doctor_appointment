<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\MoveConstantDetail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\MoveConstantDetailRequest;
use App\Models\Constant;
use App\Models\ConstantDetail;
use Illuminate\Http\RedirectResponse;

class MoveConstantDetailController extends Controller
{
    public function __invoke(MoveConstantDetailRequest $request, Constant $constant, string $code, MoveConstantDetail $move): RedirectResponse
    {
        $move->handle(ConstantDetail::findInList($constant, $code), $request->direction());

        return back();
    }
}
