<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ItemTemplate;
use App\Models\PriceBook;
use App\Services\Projects\ProjectAccess;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    public function health(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (\Throwable) {
            $db = 'down';
        }

        return response()->json(['status' => $db === 'ok' ? 'ok' : 'degraded', 'db' => $db, 'version' => config('obralia.version'), 'time' => now()->toIso8601String()],
            $db === 'ok' ? 200 : 503);
    }

    /** Resumen para el tablero de la empresa activa. */
    public function dashboard(RateService $rates): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $perm = fn ($m) => $ctx->can($m, 'view');

        return response()->json([
            'company' => $ctx->company?->only(['id', 'code', 'name', 'rif']),
            'rates' => $rates->latest(),
            'projects' => $perm('PRJ_PROJECTS') || $perm('PRJ_BUDGETS') ? app(ProjectAccess::class)->query()->count() : null,
            'prices' => $perm('PRC_BOOKS') || $perm('PRC_INPUTS') || $perm('PRC_ITEMS') ? [
                'priceBooks' => PriceBook::count(),
                'materials' => DB::table('inputs')->where('input_type', 'MATERIAL')->count(),
                'equipment' => DB::table('inputs')->where('input_type', 'EQUIPMENT')->count(),
                'labor' => DB::table('inputs')->where('input_type', 'LABOR')->count(),
                'items' => ItemTemplate::count(),
            ] : null,
            'users' => $perm('ADM_USERS') ? DB::table('user_companies')->where('company_id', $ctx->companyId())->where('is_active', true)->count() : null,
        ]);
    }
}
