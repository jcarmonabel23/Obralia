<?php

namespace App\Http\Controllers\Api\V1\Valuations;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Escalation;
use App\Models\Project;
use App\Services\Projects\ProjectAccess;
use App\Services\Valuations\EscalationService;
use App\Services\Valuations\ValuationExporter;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Reconsideraciones de precios de una obra: por fórmula polinómica, por insumos y por diferencial cambiario. */
class EscalationsController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'subtotal', 'vat_pct', 'total', 'is_protected', 'rate_type', 'start_date',
        'budget_date', 'budget_rate', 'budget_rate_date', 'advance_pct'];

    public function __construct(private ProjectAccess $access, private EscalationService $escalations) {}

    private function project(string $id): Project
    {
        return $this->access->find($id, ['ESC_ESCALATIONS']);
    }

    private function escalation(Project $p, string $eid): Escalation
    {
        return Escalation::where('project_id', $p->id)->findOrFail($eid);
    }

    private function answer(Project $p, array $data): JsonResponse
    {
        return response()->json(['project' => $p->fresh()->only(self::FIELDS), 'data' => $data]);
    }

    public function index(string $id): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->escalations->overview($p));
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'valuation_id' => ['required', 'uuid'], 'method' => ['required', Rule::in(Escalation::METHODS)],
            'escalation_date' => ['sometimes', 'date'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $e = $this->escalations->create($this->project($id), $d);

        return response()->json(['data' => ['id' => $e->id, 'number' => $e->number]], 201);
    }

    public function show(string $id, string $eid): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->escalations->detail($p, $this->escalation($p, $eid)));
    }

    public function update(Request $request, string $id, string $eid): JsonResponse
    {
        $d = $request->validate([
            'escalation_date' => ['sometimes', 'date'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'base_month' => ['sometimes', 'date'], 'current_month' => ['sometimes', 'date'],
            'base_rate' => ['sometimes', 'numeric', 'gt:0', 'max:9999999999'], 'current_rate' => ['sometimes', 'numeric', 'gt:0', 'max:9999999999'],
        ]);
        $p = $this->project($id);
        $this->escalations->update($p, $this->escalation($p, $eid), $d);

        return $this->show($id, $eid);
    }

    public function prices(Request $request, string $id, string $eid): JsonResponse
    {
        $d = $request->validate([
            'prices' => ['required', 'array', 'min:1', 'max:2000'],
            'prices.*.project_input_id' => ['required', 'uuid'],
            'prices.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ]);
        $p = $this->project($id);
        $this->escalations->setPrices($p, $this->escalation($p, $eid), $d['prices']);

        return $this->show($id, $eid);
    }

    public function submit(string $id, string $eid): JsonResponse
    {
        $p = $this->project($id);
        $this->escalations->submit($p, $this->escalation($p, $eid));

        return $this->show($id, $eid);
    }

    public function returnToDraft(Request $request, string $id, string $eid): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $p = $this->project($id);
        $e = $this->escalation($p, $eid);
        $ctx = app(RequestContext::class);
        $approver = $ctx->can('ESC_ESCALATIONS', 'approve');
        if (! $approver && ! ($ctx->can('ESC_ESCALATIONS', 'edit') && $e->submitted_by === $ctx->userId())) {
            throw ApiException::forbidden();
        }
        if ($approver && $e->submitted_by !== $ctx->userId() && blank($d['reason'] ?? null)) {
            throw ApiException::unprocessable('REASON', 'Escriba el motivo de la devolución.');
        }
        $this->escalations->returnToDraft($p, $e, $d['reason'] ?? null);

        return $this->show($id, $eid);
    }

    public function approve(string $id, string $eid): JsonResponse
    {
        $p = $this->project($id);
        $this->escalations->approve($p, $this->escalation($p, $eid));

        return $this->show($id, $eid);
    }

    public function destroy(string $id, string $eid): Response
    {
        $p = $this->project($id);
        $this->escalations->delete($p, $this->escalation($p, $eid));

        return response()->noContent();
    }

    public function export(Request $request, ValuationExporter $exporter, string $id, string $eid): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        $p = $this->project($id);

        return $exporter->escalation($p, $this->escalation($p, $eid), $d['format']);
    }
}
