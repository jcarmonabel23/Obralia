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

    /** Mediciones de la obra (measurements) o una valuación (valuation, con $vid). */
    public function valuations(Request $request, string $what, string $id, ?string $vid = null): Response
    {
        return match ($what) {
            'measurements' => Api::call('GET', "measurements/{$id}/export", $request->only(['format', 'budget_item_id', 'status'])),
            'valuation' => $vid ? Api::call('GET', "valuations/{$id}/{$vid}/export", $request->only(['doc', 'format'])) : abort(404),
            default => abort(404),
        };
    }
}
