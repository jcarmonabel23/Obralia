<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\AlertService;
use App\Services\Dashboard\PortfolioService;
use App\Services\Dashboard\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Tablero: indicadores de la cartera de obras, alertas del usuario y catálogo de reportes. */
class DashboardController extends Controller
{
    public function portfolio(PortfolioService $portfolio): JsonResponse
    {
        $rows = $portfolio->projects(['DSH_INDICATORS', 'PRJ_PROJECTS', 'PRJ_BUDGETS']);

        return response()->json(['data' => ['summary' => $portfolio->summary($rows), 'projects' => $rows, 'behindPoints' => PortfolioService::BEHIND_POINTS]]);
    }

    public function alerts(AlertService $alerts): JsonResponse
    {
        return response()->json(['data' => $alerts->list()]);
    }

    public function reports(ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->catalog()]);
    }

    public function report(Request $request, ReportService $reports, string $code): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        abort_unless(in_array($code, ReportService::COMPANY_REPORTS, true), 404);

        return $reports->export($code, $d['format']);
    }

    public function exportPortfolio(Request $request, ReportService $reports): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);

        return $reports->export('PORTFOLIO', $d['format']);
    }
}
