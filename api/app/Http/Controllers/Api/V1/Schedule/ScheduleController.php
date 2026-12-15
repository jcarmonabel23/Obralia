<?php

namespace App\Http\Controllers\Api\V1\Schedule;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Services\Projects\ProjectAccess;
use App\Services\Schedule\ScheduleExporter;
use App\Services\Schedule\ScheduleService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cronograma de una obra: programa, desembolsos y recursos. El alcance ("view" / "view_all") es el de cada
 * pantalla del cronograma, no el del presupuesto.
 */
class ScheduleController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'start_date', 'duration_days'];

    public function __construct(private ProjectAccess $access, private ScheduleService $schedule) {}

    private function project(string $id, string $module = 'SCH_GANTT'): Project
    {
        return $this->access->find($id, [$module]);
    }

    private function answer(Project $p, array $data): JsonResponse
    {
        return response()->json(['project' => $p->only(self::FIELDS), 'data' => $data]);
    }

    /** Obras que el usuario puede abrir en la pantalla indicada (?module=SCH_GANTT…). */
    public function projects(Request $request): JsonResponse
    {
        $d = $request->validate([
            'module' => ['required', Rule::in(['SCH_GANTT', 'SCH_CASHFLOW', 'SCH_RESOURCES'])],
            'q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $q = $this->access->query([$d['module']]);
        CrudController::applySearch($q, (string) ($d['q'] ?? ''), ['code', 'name', 'client_name']);
        $page = $q->orderBy('code')->paginate(25, [...self::FIELDS, 'client_name', 'city']);

        return response()->json(['data' => $page->items(), 'meta' => [
            'total' => $page->total(), 'page' => $page->currentPage(), 'perPage' => $page->perPage(), 'lastPage' => $page->lastPage(),
        ]]);
    }

    public function gantt(string $id): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->schedule->gantt($p));
    }

    private function unit(Request $request): string
    {
        return $request->validate(['unit' => ['sometimes', Rule::in(['WEEK', 'MONTH'])]])['unit'] ?? 'MONTH';
    }

    public function cashflow(Request $request, string $id): JsonResponse
    {
        $p = $this->project($id, 'SCH_CASHFLOW');

        return $this->answer($p, $this->schedule->cashflow($p, $this->unit($request)));
    }

    public function resources(Request $request, string $id): JsonResponse
    {
        $p = $this->project($id, 'SCH_RESOURCES');

        return $this->answer($p, $this->schedule->resources($p, $this->unit($request)));
    }

    // --- Cambios ----------------------------------------------------------------------------------

    public function settings(Request $request, string $id): JsonResponse
    {
        $p = $this->project($id);
        $this->schedule->saveSettings($p, $request->validate([
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after:1990-01-01', 'before:2100-01-01'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'work_week' => ['sometimes', 'array', 'min:1', 'max:7'],
            'work_week.*' => ['integer', 'between:1,7', 'distinct'],
            'holidays' => ['sometimes', 'array', 'max:500'],
            'holidays.*' => ['date_format:Y-m-d'],
        ]));

        return response()->json(['ok' => true]);
    }

    public function saveTask(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->project($id);
        $this->schedule->saveTask($p, $itemId, $request->validate([
            'crews' => ['sometimes', 'numeric', 'min:0.01', 'max:1000'],
            'duration_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'min_start' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
            'predecessors' => ['sometimes', 'array', 'max:100'],
            'predecessors.*.id' => ['required', 'uuid', 'distinct'],
            'predecessors.*.type' => ['required', Rule::in(['FS', 'SS'])],
            'predecessors.*.pct' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'predecessors.*.lag' => ['nullable', 'integer', 'between:-365,365'],
        ]));

        return response()->json(['ok' => true]);
    }

    public function sequence(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['scope' => ['required', Rule::in(['ALL', 'CHAPTER'])], 'pct' => ['sometimes', 'numeric', 'min:1', 'max:100']]);
        $n = $this->schedule->sequence($this->project($id), $d['scope'], (string) ($d['pct'] ?? 100));

        return response()->json(['dependencies' => $n]);
    }

    public function storeBaseline(Request $request, string $id): JsonResponse
    {
        $p = $this->project($id);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']]);
        try {
            $b = $this->schedule->createBaseline($p, trim($d['name']));
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('DUPLICATE', 'La obra ya tiene una línea base con ese nombre.');
        }

        return response()->json(['data' => ['id' => $b->id]], 201);
    }

    public function activateBaseline(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['id' => ['present', 'nullable', 'uuid']]);
        $this->schedule->activateBaseline($this->project($id), $d['id']);

        return response()->json(['ok' => true]);
    }

    public function destroyBaseline(string $id, string $baselineId): JsonResponse
    {
        ScheduleBaseline::where('project_id', $this->project($id)->id)->findOrFail($baselineId)->delete();

        return response()->json(['ok' => true]);
    }

    // --- Impresión: ?format=pdf|xlsx&unit=WEEK|MONTH ----------------------------------------------

    public function exportGantt(Request $request, ScheduleExporter $exporter, string $id): Response
    {
        return $this->export($request, $exporter, $this->project($id), 'gantt');
    }

    public function exportCashflow(Request $request, ScheduleExporter $exporter, string $id): Response
    {
        return $this->export($request, $exporter, $this->project($id, 'SCH_CASHFLOW'), 'cashflow');
    }

    public function exportResources(Request $request, ScheduleExporter $exporter, string $id): Response
    {
        return $this->export($request, $exporter, $this->project($id, 'SCH_RESOURCES'), 'resources');
    }

    private function export(Request $request, ScheduleExporter $exporter, Project $p, string $doc): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);

        return $exporter->download($p, $doc, $d['format'], $this->unit($request));
    }
}
