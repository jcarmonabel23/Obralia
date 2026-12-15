<?php

namespace App\Http\Controllers\Api\V1\Valuations;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Closing;
use App\Models\Project;
use App\Services\Projects\ProjectAccess;
use App\Services\Valuations\ClosingService;
use App\Services\Valuations\ValuationExporter;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Cierre de una obra: cuadro de cierre, liquidación y acta de terminación. */
class ClosingsController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'subtotal', 'vat_pct', 'total', 'is_protected', 'rate_type', 'start_date',
        'duration_days', 'contract_number', 'client_name'];

    public function __construct(private ProjectAccess $access, private ClosingService $closings) {}

    private function project(string $id): Project
    {
        return $this->access->find($id, ['CLS_CLOSING']);
    }

    public function show(string $id): JsonResponse
    {
        $p = $this->project($id);

        return response()->json(['project' => $p->fresh()->only(self::FIELDS), 'data' => $this->closings->detail($p)]);
    }

    private function rules(string $presence): array
    {
        return [
            'closing_date' => [$presence, 'date'], 'completion_date' => [$presence, 'date'], 'acceptance_date' => ['sometimes', 'nullable', 'date'],
            'observations' => ['sometimes', 'nullable', 'string', 'max:4000'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $d = $request->validate($this->rules('required'));
        $this->closings->create($this->project($id), $d);

        return $this->show($id)->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $d = $request->validate($this->rules('sometimes'));
        $this->closings->update($this->project($id), $d);

        return $this->show($id);
    }

    public function submit(string $id): JsonResponse
    {
        $this->closings->submit($this->project($id));

        return $this->show($id);
    }

    public function returnToDraft(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $p = $this->project($id);
        $c = Closing::where('project_id', $p->id)->firstOrFail();
        $ctx = app(RequestContext::class);
        $approver = $ctx->can('CLS_CLOSING', 'approve');
        if (! $approver && ! ($ctx->can('CLS_CLOSING', 'edit') && $c->submitted_by === $ctx->userId())) {
            throw ApiException::forbidden();
        }
        if ($approver && $c->submitted_by !== $ctx->userId() && blank($d['reason'] ?? null)) {
            throw ApiException::unprocessable('REASON', 'Escriba el motivo de la devolución.');
        }
        $this->closings->returnToDraft($p, $d['reason'] ?? null);

        return $this->show($id);
    }

    public function approve(string $id): JsonResponse
    {
        $this->closings->approve($this->project($id));

        return $this->show($id);
    }

    public function destroy(string $id): Response
    {
        $this->closings->delete($this->project($id));

        return response()->noContent();
    }

    public function export(Request $request, ValuationExporter $exporter, string $id): Response
    {
        $d = $request->validate(['doc' => ['required', Rule::in(['table', 'act'])], 'format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        if ($d['doc'] === 'act' && $d['format'] !== 'pdf') {
            throw ApiException::unprocessable('FORMAT', 'El acta de terminación se descarga en PDF.');
        }

        return $exporter->closing($this->project($id), $d['doc'], $d['format']);
    }
}
