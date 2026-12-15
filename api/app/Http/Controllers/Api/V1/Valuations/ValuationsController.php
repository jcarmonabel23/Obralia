<?php

namespace App\Http\Controllers\Api\V1\Valuations;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Project;
use App\Models\Valuation;
use App\Services\Projects\ProjectAccess;
use App\Services\Valuations\ValuationExporter;
use App\Services\Valuations\ValuationService;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Valuaciones, anticipos y retenciones de una obra. Cada pantalla tiene su propio alcance ("view" / "view_all").
 */
class ValuationsController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'subtotal', 'vat_pct', 'total', 'is_protected', 'advance_pct', 'rate_type', 'start_date'];

    public function __construct(private ProjectAccess $access, private ValuationService $valuations) {}

    private function project(string $id, string $module = 'VAL_VALUATIONS'): Project
    {
        return $this->access->find($id, [$module]);
    }

    private function valuation(Project $p, string $vid): Valuation
    {
        return Valuation::where('project_id', $p->id)->findOrFail($vid);
    }

    private function answer(Project $p, array $data): JsonResponse
    {
        return response()->json(['project' => $p->fresh()->only(self::FIELDS), 'data' => $data]);
    }

    public function index(string $id): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->valuations->overview($p));
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'period_start' => ['nullable', 'date'], 'period_end' => ['nullable', 'date'], 'valuation_date' => ['nullable', 'date'],
            'label' => ['nullable', 'string', 'max:40'], 'is_final' => ['sometimes', 'boolean'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $p = $this->project($id);
        $v = $this->valuations->create($p, $d);

        return response()->json(['data' => ['id' => $v->id, 'number' => $v->number]], 201);
    }

    public function show(string $id, string $vid): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->valuations->detail($p, $this->valuation($p, $vid)));
    }

    public function update(Request $request, string $id, string $vid): JsonResponse
    {
        $d = $request->validate([
            'period_start' => ['sometimes', 'date'], 'period_end' => ['sometimes', 'date'], 'valuation_date' => ['sometimes', 'date'],
            'label' => ['sometimes', 'nullable', 'string', 'max:40'], 'is_final' => ['sometimes', 'boolean'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...self::deductionRules('deductions', 'sometimes'),
        ]);
        $p = $this->project($id);
        $this->valuations->update($p, $this->valuation($p, $vid), $d);

        return $this->show($id, $vid);
    }

    public static function deductionRules(string $key, string $presence = 'present'): array
    {
        return [
            $key => [$presence, 'array', 'max:20'],
            "{$key}.*.name" => ['required', 'string', 'max:120'],
            "{$key}.*.base" => ['required', Rule::in(array_keys(ValuationService::DEDUCTION_BASES))],
            "{$key}.*.pct" => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function items(Request $request, string $id, string $vid): JsonResponse
    {
        $d = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:2000'],
            'lines.*.budget_item_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'min:-9999999999', 'max:9999999999'],
        ]);
        $p = $this->project($id);
        $this->valuations->setQuantities($p, $this->valuation($p, $vid), $d['lines']);

        return $this->show($id, $vid);
    }

    public function fromMeasurements(string $id, string $vid): JsonResponse
    {
        $p = $this->project($id);
        $res = $this->valuations->loadMeasurements($p, $this->valuation($p, $vid));

        return response()->json(['data' => $res]);
    }

    public function submit(string $id, string $vid): JsonResponse
    {
        $p = $this->project($id);
        $this->valuations->submit($p, $this->valuation($p, $vid));

        return $this->show($id, $vid);
    }

    /** Devolver a borrador: quien aprueba (con motivo) o quien la envió. */
    public function returnToDraft(Request $request, string $id, string $vid): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $p = $this->project($id);
        $v = $this->valuation($p, $vid);
        $ctx = app(RequestContext::class);
        $approver = $ctx->can('VAL_VALUATIONS', 'approve');
        if (! $approver && ! ($ctx->can('VAL_VALUATIONS', 'edit') && $v->submitted_by === $ctx->userId())) {
            throw ApiException::forbidden();
        }
        if ($approver && $v->submitted_by !== $ctx->userId() && blank($d['reason'] ?? null)) {
            throw ApiException::unprocessable('REASON', 'Escriba el motivo de la devolución.');
        }
        $this->valuations->returnToDraft($p, $v, $d['reason'] ?? null);

        return $this->show($id, $vid);
    }

    public function approve(string $id, string $vid): JsonResponse
    {
        $p = $this->project($id);
        $this->valuations->approve($p, $this->valuation($p, $vid));

        return $this->show($id, $vid);
    }

    public function reopen(string $id, string $vid): JsonResponse
    {
        $p = $this->project($id);
        $this->valuations->reopen($p, $this->valuation($p, $vid));

        return $this->show($id, $vid);
    }

    public function destroy(string $id, string $vid): Response
    {
        $p = $this->project($id);
        $this->valuations->delete($p, $this->valuation($p, $vid));

        return response()->noContent();
    }

    public function export(Request $request, ValuationExporter $exporter, string $id, string $vid): Response
    {
        $d = $request->validate(['doc' => ['required', Rule::in(['cover', 'detail'])], 'format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        $p = $this->project($id);

        return $exporter->valuation($p, $this->valuation($p, $vid), $d['doc'], $d['format']);
    }

    // --- Anticipos --------------------------------------------------------------------------------

    public function advances(string $id): JsonResponse
    {
        $p = $this->project($id, 'VAL_ADVANCES');

        return $this->answer($p, [
            'status' => $this->valuations->advanceStatus($p),
            'rows' => Advance::where('project_id', $p->id)->orderBy('received_on')->orderBy('created_at')->get(['id', 'received_on', 'reference', 'amount', 'notes'])->toArray(),
        ]);
    }

    public function advanceTerms(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['advance_pct' => ['required', 'numeric', 'min:0', 'max:100']]);
        $p = $this->project($id, 'VAL_ADVANCES');
        DB::transaction(function () use ($p, $d) {
            $p->update(['advance_pct' => $d['advance_pct']]);
            $this->valuations->recomputeOpen($p);
        });

        return $this->advances($id);
    }

    private function advanceRules(): array
    {
        return [
            'received_on' => ['required', 'date'], 'reference' => ['nullable', 'string', 'max:60'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'], 'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function storeAdvance(Request $request, string $id): JsonResponse
    {
        $d = $request->validate($this->advanceRules());
        $p = $this->project($id, 'VAL_ADVANCES');
        DB::transaction(function () use ($p, $d) {
            Advance::create($d + ['project_id' => $p->id]);
            $this->valuations->recomputeOpen($p);
        });

        return $this->advances($id);
    }

    public function updateAdvance(Request $request, string $id, string $aid): JsonResponse
    {
        $d = $request->validate($this->advanceRules());
        $p = $this->project($id, 'VAL_ADVANCES');
        DB::transaction(function () use ($p, $aid, $d) {
            Advance::where('project_id', $p->id)->findOrFail($aid)->update($d);
            $this->assertAdvanceCovers($p);
            $this->valuations->recomputeOpen($p);
        });

        return $this->advances($id);
    }

    public function destroyAdvance(string $id, string $aid): JsonResponse
    {
        $p = $this->project($id, 'VAL_ADVANCES');
        DB::transaction(function () use ($p, $aid) {
            Advance::where('project_id', $p->id)->findOrFail($aid)->delete();
            $this->assertAdvanceCovers($p);
            $this->valuations->recomputeOpen($p);
        });

        return $this->advances($id);
    }

    /** Lo ya amortizado en valuaciones aprobadas no puede quedar sin anticipo que lo respalde. */
    private function assertAdvanceCovers(Project $p): void
    {
        $s = $this->valuations->advanceStatus($p);
        if ((float) $s['balance'] < 0) {
            throw ApiException::conflict('ADVANCE_AMORTIZED', 'Las valuaciones aprobadas ya amortizaron más de lo que quedaría de anticipo.');
        }
    }

    // --- Retenciones ------------------------------------------------------------------------------

    public function deductions(string $id): JsonResponse
    {
        $p = $this->project($id, 'VAL_DEDUCTIONS');

        return $this->answer($p, ['rows' => $p->deductions ?? [], 'bases' => ValuationService::DEDUCTION_BASES]);
    }

    public function saveDeductions(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(self::deductionRules('rows'));
        $p = $this->project($id, 'VAL_DEDUCTIONS');
        $p->update(['deductions' => array_map(fn ($x) => ['name' => trim($x['name']), 'base' => $x['base'], 'pct' => (string) $x['pct']], array_values($d['rows']))]);

        return $this->deductions($id);
    }
}
