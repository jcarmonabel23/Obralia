<?php

namespace App\Http\Controllers\Api\V1\Valuations;

use App\Http\Controllers\Controller;
use App\Models\Measurement;
use App\Models\Project;
use App\Services\Projects\ProjectAccess;
use App\Services\Valuations\MeasurementService;
use App\Services\Valuations\ValuationExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Mediciones (cómputos métricos) de una obra. */
class MeasurementsController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'is_protected'];

    public function __construct(private ProjectAccess $access, private MeasurementService $measurements) {}

    private function project(string $id): Project
    {
        return $this->access->find($id, ['PRJ_MEASUREMENTS']);
    }

    private function filters(Request $request): array
    {
        return $request->validate(['budget_item_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['DRAFT', 'APPROVED'])]]);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $f = $this->filters($request);
        $p = $this->project($id);

        return response()->json(['project' => $p->only(self::FIELDS), 'data' => [
            'summary' => $this->measurements->summary($p), 'rows' => $this->measurements->list($p, $f),
        ]]);
    }

    private function rules(bool $create): array
    {
        $dim = ['nullable', 'numeric', 'min:-99999999', 'max:99999999'];

        return [
            'budget_item_id' => [$create ? 'required' : 'sometimes', 'uuid'], 'measured_on' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:300'], 'length' => $dim, 'width' => $dim, 'height' => $dim,
            'times' => ['nullable', 'numeric', 'min:-99999999', 'max:99999999'], 'quantity' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
        ];
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $d = $request->validate($this->rules(true));
        $m = $this->measurements->save($this->project($id), null, $d);

        return response()->json(['data' => $m], 201);
    }

    public function update(Request $request, string $id, string $mid): JsonResponse
    {
        $d = $request->validate($this->rules(false));
        $p = $this->project($id);
        $m = $this->measurements->save($p, Measurement::where('project_id', $p->id)->findOrFail($mid), $d);

        return response()->json(['data' => $m]);
    }

    public function destroy(string $id, string $mid): Response
    {
        $p = $this->project($id);
        $this->measurements->delete($p, Measurement::where('project_id', $p->id)->findOrFail($mid));

        return response()->noContent();
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['uuid']]);

        return response()->json(['data' => ['approved' => $this->measurements->approve($this->project($id), $d['ids'])]]);
    }

    public function unapprove(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['uuid']]);

        return response()->json(['data' => ['unapproved' => $this->measurements->unapprove($this->project($id), $d['ids'])]]);
    }

    public function export(Request $request, ValuationExporter $exporter, string $id): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        $f = $this->filters($request);

        return $exporter->measurements($this->project($id), $d['format'], $f);
    }
}
