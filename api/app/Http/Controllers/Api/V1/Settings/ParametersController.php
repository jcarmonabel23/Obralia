<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Parameter;
use App\Services\Companies\ParameterService;
use App\Support\Context\RequestContext;
use App\Support\ParameterCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParametersController extends Controller
{
    public function index(ParameterService $svc): JsonResponse
    {
        $values = $svc->all();
        $stored = Parameter::pluck('key')->flip();

        return response()->json(['data' => array_map(fn ($d) => $d + [
            'value' => $values[$d['key']], 'isDefault' => ! isset($stored[$d['key']]),
        ], ParameterCatalog::all())]);
    }

    public function update(Request $request, ParameterService $svc): JsonResponse
    {
        $request->validate(['values' => ['required', 'array']]);
        $errors = [];
        $clean = [];
        foreach ($request->input('values') as $key => $value) {
            $def = ParameterCatalog::find($key);
            if (! $def) {
                $errors[$key] = ['Parámetro desconocido.'];

                continue;
            }
            [$v, $err] = ParameterCatalog::normalize($def, $value);
            $err ? $errors[$key] = [$err] : $clean[$key] = [$v, $def];
        }
        if ($errors) {
            throw ApiException::unprocessable('VALIDATION', 'Revise los parámetros.', $errors);
        }
        DB::transaction(function () use ($clean) {
            $uid = app(RequestContext::class)->userId();
            foreach ($clean as $key => [$v, $def]) {
                if ($v === $def['default']) {
                    Parameter::where('key', $key)->delete();
                } else {
                    Parameter::updateOrCreate(['key' => $key], ['value' => $v, 'updated_by' => $uid]);
                }
            }
        });
        $svc->forget();

        return $this->index($svc);
    }
}
