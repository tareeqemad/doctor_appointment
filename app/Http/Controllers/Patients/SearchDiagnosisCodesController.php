<?php

namespace App\Http\Controllers\Patients;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\SearchDiagnosisCodesRequest;
use App\Models\DiagnosisCode;
use Illuminate\Http\JsonResponse;

/**
 * The ICD-10-CM codes that match what a clinician typed (a code's start, the words of its description, an
 * abbreviation); before they type, the codes they give most (asked when they open Add, not on every chart).
 */
class SearchDiagnosisCodesController extends Controller
{
    private const SHOWN = 12;

    public function __invoke(SearchDiagnosisCodesRequest $request): JsonResponse
    {
        $search = $request->validated('search');
        $codes = $search === null
            ? DiagnosisCode::oftenGivenBy($request->user()->provider, self::SHOWN)
            : DiagnosisCode::query()->matching($search)->limit(self::SHOWN)->get();

        return response()->json($codes->map(fn (DiagnosisCode $code) => ['code' => $code->code, 'description' => $code->description])->values());
    }
}
