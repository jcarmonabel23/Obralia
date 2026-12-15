<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Web\Api;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Descargas (PDF/Excel) servidas por las mismas acciones de la API, con sus permisos. */
class DownloadController extends Controller
{
    public function budget(Request $request, string $id): Response
    {
        return Api::call('GET', "projects/{$id}/budget/export", $request->only(['doc', 'format', 'vat', 'itemId']));
    }

    /** Programa (gantt), desembolsos (cashflow) o recursos (resources). */
    public function schedule(Request $request, string $id, string $what): Response
    {
        abort_unless(in_array($what, ['gantt', 'cashflow', 'resources'], true), 404);

        return Api::call('GET', "schedule/{$id}/{$what}/export", $request->only(['format', 'unit']));
    }

    /** Mediciones (measurements), cierre (closing) o un documento con $vid: valuación (valuation), acta (change) o reconsideración (escalation). */
    public function valuations(Request $request, string $what, string $id, ?string $vid = null): Response
    {
        return match ($what) {
            'measurements' => Api::call('GET', "measurements/{$id}/export", $request->only(['format', 'budget_item_id', 'status'])),
            'valuation' => $vid ? Api::call('GET', "valuations/{$id}/{$vid}/export", $request->only(['doc', 'format'])) : abort(404),
            'change' => $vid ? Api::call('GET', "change-orders/{$id}/{$vid}/export", $request->only(['format'])) : abort(404),
            'escalation' => $vid ? Api::call('GET', "escalations/{$id}/{$vid}/export", $request->only(['format'])) : abort(404),
            'closing' => Api::call('GET', "closings/{$id}/export", $request->only(['doc', 'format'])),
            default => abort(404),
        };
    }

    /** Cartera de obras del tablero. */
    public function portfolio(Request $request): Response
    {
        return Api::call('GET', 'dashboard/portfolio/export', $request->only(['format']));
    }

    /** Un reporte del catálogo: los de la empresa se generan en el tablero; los de una obra, en la descarga de su módulo. */
    public function report(Request $request, string $code): Response
    {
        $r = collect(Api::json('GET', 'dashboard/reports')['data'])->firstWhere('code', $code) ?? abort(404);
        $path = ltrim((string) $r['path'], '/');
        if ($r['scope'] === 'project') {
            $project = (string) $request->query('project', '');
            abort_unless(\Illuminate\Support\Str::isUuid($project), 404);
            $path = str_replace('{id}', $project, $path);
        }

        return Api::call('GET', $path, (array) $r['params'] + $request->only(['format']));
    }
}
