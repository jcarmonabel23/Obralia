<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\BudgetItem;
use App\Models\BudgetItemInput;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Services\Projects\BudgetExporter;
use App\Services\Projects\BudgetService;
use App\Services\Projects\ProjectAccess;
use App\Services\Projects\ProjectService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Presupuesto de una obra: capítulos, partidas, APU, insumos y operaciones. */
class BudgetsController extends Controller
{
    public function __construct(private ProjectAccess $access, private BudgetService $budget, private ProjectService $projects) {}

    public function show(string $id): JsonResponse
    {
        $p = $this->access->find($id);

        return response()->json(['project' => $p, 'data' => $this->budget->budget($p)]);
    }

    // --- Capítulos y partidas ---------------------------------------------------------------------

    private function itemRules(bool $creating): array
    {
        $pct = fn (int $max) => ['nullable', 'numeric', 'min:0', "max:{$max}"];

        return [
            'description' => [$creating ? 'required' : 'sometimes', 'string', 'max:5000'],
            'alt_number' => ['nullable', 'string', 'max:20'],
            'code' => ['nullable', 'string', 'max:30'],
            'covenin_code' => ['nullable', 'string', 'max:30'],
            'unit_code' => ['nullable', 'string', 'max:20'],
            'quantity' => ['sometimes', 'numeric', 'min:0', 'max:999999999'],
            'yield' => ['sometimes', 'numeric', 'gt:0', 'max:99999999'],
            'assumed_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'social_benefits_pct' => $pct(2000),
            'admin_pct' => $pct(100),
            'utility_pct' => $pct(1000),
            'financing_pct' => $pct(100),
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function storeItem(Request $request, string $id): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate($this->itemRules(true) + [
            'row_type' => ['required', Rule::in(['CHAPTER', 'ITEM'])],
            'before_id' => ['nullable', 'uuid'],
        ]);
        if ($d['row_type'] === 'CHAPTER') {
            $d = array_intersect_key($d, array_flip(['row_type', 'before_id', 'description', 'notes']));
        }
        $item = $this->budget->mutate($p, function (Project $p) use ($d) {
            $before = $d['before_id'] ?? null;
            unset($d['before_id']);
            $item = BudgetItem::create($this->clean($d) + ['project_id' => $p->id, 'position' => $this->budget->openSlot($p, $before)]);
            $this->budget->recalculate($p, [$item->id]);

            return $item;
        });

        return response()->json(['data' => ['id' => $item->id]], 201);
    }

    /** Agrega partidas de la base de precios: {"items":[{"template_id":"…","quantity":10}],"before_id":null} */
    public function importTemplates(Request $request, string $id): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.template_id' => ['required', 'uuid'],
            'items.*.quantity' => ['sometimes', 'numeric', 'min:0', 'max:999999999'],
            'before_id' => ['nullable', 'uuid'],
        ]);
        $templates = ItemTemplate::whereIn('id', array_column($d['items'], 'template_id'))->get()->keyBy('id');
        $ids = $this->budget->mutate($p, function (Project $p) use ($d, $templates) {
            $pos = $this->budget->openSlot($p, $d['before_id'] ?? null, count($d['items']));
            $ids = [];
            foreach ($d['items'] as $row) {
                $tpl = $templates->get($row['template_id']) ?? throw ApiException::unprocessable('INVALID_TEMPLATE', 'Una de las partidas ya no existe en la base de precios.');
                $ids[] = $this->budget->addFromTemplate($p, $tpl, (string) ($row['quantity'] ?? 1), $pos++)->id;
            }
            $this->budget->recalculate($p, $ids);

            return $ids;
        });

        return response()->json(['data' => ['ids' => $ids]], 201);
    }

    public function showItem(string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $it = $this->item($p, $itemId);
        $lines = $it->lines()->with('input')->get();

        return response()->json([
            'project' => $p,
            'data' => $it->toArray() + [
                'number' => (string) BudgetItem::where('project_id', $p->id)->original()->where('row_type', 'ITEM')->where('position', '<=', $it->position)->count(),
                'lines' => $lines->map(fn ($l) => [
                    'project_input_id' => $l->project_input_id, 'quantity' => $l->quantity, 'waste_pct' => $l->waste_pct, 'depreciation' => $l->depreciation,
                    'input' => $l->input->only(['id', 'input_type', 'code', 'description', 'unit_code', 'price', 'currency_code', 'waste_pct', 'depreciation']),
                ]),
            ],
            'apu' => $it->isItem() ? $this->budget->apu($p, $it, $lines) : null,
        ]);
    }

    public function updateItem(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate($this->itemRules(false));
        $this->budget->mutate($p, function (Project $p) use ($d, $itemId) {
            $it = $this->item($p, $itemId);
            $it->update($this->clean($it->isItem() ? $d : array_intersect_key($d, array_flip(['description', 'notes']))));
            $this->budget->recalculate($p, [$it->id]);
        });

        return response()->json(['ok' => true]);
    }

    /** ?withItems=1 elimina también las partidas del capítulo; si no, pasan al capítulo anterior. */
    public function destroyItem(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $this->budget->mutate($p, function (Project $p) use ($request, $itemId) {
            $it = $this->item($p, $itemId);
            if (! $it->isItem() && $request->boolean('withItems')) {
                $next = BudgetItem::where('project_id', $p->id)->where('row_type', 'CHAPTER')->where('position', '>', $it->position)->min('position');
                BudgetItem::where('project_id', $p->id)->where('position', '>', $it->position)
                    ->when($next !== null, fn ($q) => $q->where('position', '<', $next))->delete();
            }
            $it->delete();
            $this->budget->compact($p);
        });

        return response()->json(['ok' => true]);
    }

    public function moveItem(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate(['before_id' => ['nullable', 'uuid']]);
        $this->budget->mutate($p, fn (Project $p) => $this->budget->move($p, $this->item($p, $itemId), $d['before_id'] ?? null));

        return response()->json(['ok' => true]);
    }

    /** Reemplaza el APU. Cada línea usa un insumo de la obra (project_input_id) o uno de la base de precios (input_id). */
    public function saveLines(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate([
            'lines' => ['present', 'array', 'max:500'],
            'lines.*.project_input_id' => ['nullable', 'uuid', 'required_without:lines.*.input_id'],
            'lines.*.input_id' => ['nullable', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.waste_pct' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'lines.*.depreciation' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $this->budget->mutate($p, function (Project $p) use ($d, $itemId) {
            $it = $this->item($p, $itemId);
            if (! $it->isItem()) {
                throw ApiException::unprocessable('NOT_AN_ITEM', 'Un capítulo no tiene análisis de precio.');
            }
            $own = ProjectInput::where('project_id', $p->id)->pluck('id')->flip();
            $lines = [];
            foreach ($d['lines'] as $l) {
                $pid = $l['project_input_id'] ?? null;
                if ($pid === null) {
                    $src = Input::find($l['input_id']) ?? throw ApiException::unprocessable('INVALID_INPUT', 'Uno de los insumos ya no existe en la base de precios.');
                    $pid = $this->budget->adoptInput($p, $src)->id;
                } elseif (! isset($own[$pid])) {
                    throw ApiException::unprocessable('INVALID_INPUT', 'Uno de los insumos no pertenece a esta obra.');
                }
                if (isset($lines[$pid])) {
                    throw ApiException::unprocessable('DUPLICATE_INPUT', 'Hay insumos repetidos en la partida. Sume sus cantidades en una sola línea.');
                }
                $lines[$pid] = $l;
            }
            $this->budget->writeLines($it, $lines);
            $this->budget->recalculate($p, [$it->id]);
        });

        return response()->json(['ok' => true]);
    }

    /** Recálculo inverso. Con apply=false solo simula. */
    public function solve(Request $request, string $id, string $itemId): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate([
            'target_price' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'method' => ['required', Rule::in(['UTILITY', 'YIELD'])],
            'apply' => ['sometimes', 'boolean'],
        ]);
        if (! ($d['apply'] ?? false)) {
            return response()->json(['data' => $this->budget->solveForPrice($p, $this->item($p, $itemId), (string) $d['target_price'], $d['method'])]);
        }
        $res = $this->budget->mutate($p, function (Project $p) use ($d, $itemId) {
            $it = $this->item($p, $itemId);
            $r = $this->budget->solveForPrice($p, $it, (string) $d['target_price'], $d['method']);
            $it->update([$r['field'] => $r['value'], 'assumed_price' => null]);
            $this->budget->recalculate($p, [$it->id]);

            return $r;
        });

        return response()->json(['data' => $res]);
    }

    // --- Operaciones sobre todo el presupuesto ----------------------------------------------------

    public function recalculate(string $id): JsonResponse
    {
        $n = $this->budget->mutate($this->access->find($id), fn (Project $p) => $this->budget->recalculate($p));

        return response()->json(['changed' => $n]);
    }

    public function sort(string $id): JsonResponse
    {
        $this->budget->mutate($this->access->find($id), fn (Project $p) => $this->budget->sortByCovenin($p));

        return response()->json(['ok' => true]);
    }

    /** Trae los precios vigentes de la base de precios a los insumos de la obra. */
    public function refreshPrices(string $id): JsonResponse
    {
        [$inputs, $items] = $this->budget->mutate($this->access->find($id), fn (Project $p) => [$this->budget->refreshPrices($p), $this->budget->recalculate($p)]);

        return response()->json(['inputs' => $inputs, 'changed' => $items]);
    }

    /** Vuelve a tomar la tasa aprobada a la fecha del presupuesto. */
    public function refreshRate(string $id): JsonResponse
    {
        $n = $this->budget->mutate($this->access->find($id), function (Project $p) {
            $this->projects->freezeRate($p);
            if ($p->budget_rate === null) {
                throw ApiException::unprocessable('RATE_MISSING', 'No hay una tasa aprobada para la fecha del presupuesto.');
            }
            $p->save();

            return $this->budget->recalculate($p);
        });

        return response()->json(['changed' => $n]);
    }

    /** Copia de nuevo los porcentajes y bonos de la empresa. */
    public function syncParameters(string $id): JsonResponse
    {
        $n = $this->budget->mutate($this->access->find($id), function (Project $p) {
            $this->projects->syncParameters($p);

            return $this->budget->recalculate($p);
        });

        return response()->json(['changed' => $n]);
    }

    public function protect(string $id): JsonResponse
    {
        $this->budget->setProtected($this->access->find($id), true);

        return response()->json(['ok' => true]);
    }

    public function unprotect(string $id): JsonResponse
    {
        $this->budget->setProtected($this->access->find($id), false);

        return response()->json(['ok' => true]);
    }

    // --- Insumos de la obra -----------------------------------------------------------------------

    public function inputs(string $id): JsonResponse
    {
        return response()->json($this->budget->explosion($this->access->find($id)));
    }

    private function inputRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return ($creating ? ['input_type' => ['required', Rule::in(Input::TYPES)]] : []) + [
            'code' => [$req, 'string', 'max:30'],
            'description' => [$req, 'string', 'max:500'],
            'unit_code' => ['nullable', 'string', 'max:20'],
            'price' => [$req, 'numeric', 'min:0', 'max:99999999999'],
            'currency_code' => [$req, Rule::in(['USD', 'VES'])],
            'waste_pct' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'depreciation' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function storeInput(Request $request, string $id): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $this->clean($request->validate($this->inputRules(true)));
        $in = $this->unique(fn () => $this->budget->mutate($p, fn (Project $p) => ProjectInput::create($d + ['project_id' => $p->id])));

        return response()->json(['data' => $in->refresh()], 201);
    }

    /** Cambia un insumo de la obra y recalcula todas las partidas que lo usan. */
    public function updateInput(Request $request, string $id, string $inputId): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $this->clean($request->validate($this->inputRules(false)));
        $n = $this->unique(fn () => $this->budget->mutate($p, function (Project $p) use ($d, $inputId) {
            ProjectInput::where('project_id', $p->id)->findOrFail($inputId)->update($d);

            return $this->budget->recalculate($p, BudgetItemInput::where('project_input_id', $inputId)->pluck('budget_item_id')->all());
        }));

        return response()->json(['changed' => $n]);
    }

    public function destroyInput(string $id, string $inputId): JsonResponse
    {
        $this->budget->mutate($this->access->find($id), function (Project $p) use ($inputId) {
            $in = ProjectInput::where('project_id', $p->id)->findOrFail($inputId);
            if (BudgetItemInput::where('project_input_id', $in->id)->exists()) {
                throw ApiException::conflict('IN_USE', 'El insumo se usa en alguna partida. Quítelo primero de sus análisis.');
            }
            $in->delete();
        });

        return response()->json(['ok' => true]);
    }

    // --- Impresión --------------------------------------------------------------------------------

    /** ?doc=budget|apu|inputs&format=pdf|xlsx&vat=1&itemId=… */
    public function export(Request $request, BudgetExporter $exporter, string $id): Response
    {
        $d = $request->validate([
            'doc' => ['required', Rule::in(['budget', 'apu', 'inputs'])],
            'format' => ['required', Rule::in(['pdf', 'xlsx'])],
            'itemId' => ['sometimes', 'uuid'],
        ]);

        return $exporter->download($this->access->find($id), $d['doc'], $d['format'], $request->boolean('vat', true), $d['itemId'] ?? null);
    }

    // ----------------------------------------------------------------------------------------------

    private function item(Project $p, string $itemId): BudgetItem
    {
        return BudgetItem::where('project_id', $p->id)->findOrFail($itemId);
    }

    private function clean(array $d): array
    {
        foreach (['code', 'covenin_code'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = mb_strtoupper(trim($d[$k]));
            }
        }

        return $d;
    }

    private function unique(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('DUPLICATE', 'La obra ya tiene un insumo de ese tipo con ese código.');
        }
    }
}
