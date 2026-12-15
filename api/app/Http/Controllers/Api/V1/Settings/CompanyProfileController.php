<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Admin\CompaniesController;
use App\Http\Controllers\Controller;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Datos fiscales y de contacto de la empresa activa. */
class CompanyProfileController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => app(RequestContext::class)->company]);
    }

    public function update(Request $request): JsonResponse
    {
        $company = app(RequestContext::class)->company;
        $data = $request->validate(CompaniesController::rulesFor($company, true));
        $company->fill($data)->save();

        return response()->json(['data' => $company->refresh()]);
    }
}
