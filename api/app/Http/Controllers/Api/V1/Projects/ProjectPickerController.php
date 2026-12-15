<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Http\Controllers\Controller;
use App\Services\Projects\ProjectAccess;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Obras que el usuario puede abrir en una pantalla por obra (?module=VAL_VALUATIONS…), con el alcance de esa pantalla. */
class ProjectPickerController extends Controller
{
    public const MODULES = ['DSH_REPORTS', 'PRJ_MEASUREMENTS', 'VAL_VALUATIONS', 'VAL_ADVANCES', 'VAL_DEDUCTIONS', 'VAL_CHANGES', 'ESC_ESCALATIONS', 'CLS_CLOSING'];

    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'start_date', 'duration_days', 'subtotal', 'is_protected', 'client_name', 'city'];

    public function __invoke(Request $request, ProjectAccess $access): JsonResponse
    {
        $d = $request->validate([
            'module' => ['required', Rule::in(self::MODULES)],
            'q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        if (! app(RequestContext::class)->can($d['module'], 'view')) {
            throw ApiException::forbidden();
        }
        $q = $access->query([$d['module']]);
        CrudController::applySearch($q, (string) ($d['q'] ?? ''), ['code', 'name', 'client_name']);
        $page = $q->orderBy('code')->paginate(25, self::FIELDS);

        return response()->json(['data' => $page->items(), 'meta' => [
            'total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage(),
        ]]);
    }
}
