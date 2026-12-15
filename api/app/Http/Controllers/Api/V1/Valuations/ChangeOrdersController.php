<?php

namespace App\Http\Controllers\Api\V1\Valuations;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\BudgetItem;
use App\Models\ChangeOrder;
use App\Models\ItemTemplate;
use App\Models\Project;
use App\Services\Projects\BudgetService;
use App\Services\Projects\ProjectAccess;
use App\Services\Valuations\ChangeOrderService;
use App\Services\Valuations\ValuationExporter;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Actas de modificación de una obra: aumentos, disminuciones y obras extras. */
class ChangeOrdersController extends Controller
{
    private const FIELDS = ['id', 'code', 'name', 'status', 'currency_code', 'subtotal', 'vat_pct', 'total', 'is_protected', 'rate_type', 'start_date', 'price_book_id'];

    public function __construct(private ProjectAccess $access, private ChangeOrderService $orders) {}

    private function project(string $id): Project
    {
        return $this->access->find($id, ['VAL_CHANGES']);
    }

    private function order(Project $p, string $cid): ChangeOrder
    {
        return ChangeOrder::where('project_id', $p->id)->findOrFail($cid);
    }

    private function answer(Project $p, array $data): JsonResponse
    {
        return response()->json(['project' => $p->fresh()->only(self::FIELDS), 'data' => $data]);
    }

    public function index(string $id): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->orders->overview($p));
    }

    private function headerRules(string $presence): array
    {
        return [
            'title' => [$presence, 'string', 'max:200'], 'order_date' => [$presence, 'date'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:4000'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $d = $request->validate($this->headerRules('required'));
        $c = $this->orders->create($this->project($id), $d);

        return response()->json(['data' => ['id' => $c->id, 'number' => $c->number]], 201);
    }

    public function show(string $id, string $cid): JsonResponse
    {
        $p = $this->project($id);

        return $this->answer($p, $this->orders->detail($p, $this->order($p, $cid)));
    }

    public function update(Request $request, string $id, string $cid): JsonResponse
    {
        $d = $request->validate($this->headerRules('sometimes'));
        $p = $this->project($id);
        $this->orders->update($p, $this->order($p, $cid), $d);

        return $this->show($id, $cid);
    }

    public function items(Request $request, string $id, string $cid): JsonResponse
    {
        $d = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:2000'],
            'lines.*.budget_item_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'min:-9999999999', 'max:9999999999'],
        ]);
        $p = $this->project($id);
        $this->orders->setQuantities($p, $this->order($p, $cid), $d['lines']);

        return $this->show($id, $cid);
    }

    private function extraRules(string $presence): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'], 'unit_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'unit_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999'], 'quantity' => [$presence, 'numeric', 'gt:0', 'max:9999999999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function storeExtra(Request $request, string $id, string $cid): JsonResponse
    {
        $d = $request->validate($this->extraRules('required') + ['template_id' => ['nullable', 'uuid']]);
        $p = $this->project($id);
        $item = $this->orders->addExtra($p, $this->order($p, $cid), $d);

        return response()->json(['data' => ['id' => $item->id]], 201);
    }

    public function updateExtra(Request $request, string $id, string $cid, string $itemId): JsonResponse
    {
        $d = $request->validate($this->extraRules('sometimes'));
        $p = $this->project($id);
        $this->orders->updateExtra($p, $this->order($p, $cid), $itemId, $d);

        return $this->show($id, $cid);
    }

    public function destroyExtra(string $id, string $cid, string $itemId): JsonResponse
    {
        $p = $this->project($id);
        $this->orders->deleteExtra($p, $this->order($p, $cid), $itemId);

        return $this->show($id, $cid);
    }

    /** Análisis de precio de una partida del contrato (original o extra), en solo lectura. */
    public function apu(BudgetService $budget, string $id, string $cid, string $itemId): JsonResponse
    {
        $p = $this->project($id);
        $this->order($p, $cid);
        $item = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->findOrFail($itemId);

        return response()->json(['data' => ['item' => $item->only(['id', 'code', 'description', 'unit_code', 'unit_price', 'assumed_price', 'origin']), 'apu' => $budget->apu($p, $item)]]);
    }

    /** Partidas de la base de precios de la obra, para agregar obras extras con su análisis. */
    public function templates(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $p = $this->project($id);
        if (! $p->price_book_id) {
            return response()->json(['data' => []]);
        }
        $q = ItemTemplate::query()->where('is_active', true)->where('price_book_id', $p->price_book_id);
        if ($s = trim((string) ($d['q'] ?? ''))) {
            $q->where(fn ($w) => $w->where('code', 'ilike', "%{$s}%")->orWhere('description', 'ilike', "%{$s}%")->orWhere('covenin_code', 'ilike', "%{$s}%"));
        }

        return response()->json(['data' => $q->orderBy('code')->limit(50)->get(['id', 'code', 'covenin_code', 'description', 'unit_code', 'reference_price'])]);
    }

    public function submit(string $id, string $cid): JsonResponse
    {
        $p = $this->project($id);
        $this->orders->submit($p, $this->order($p, $cid));

        return $this->show($id, $cid);
    }

    public function returnToDraft(Request $request, string $id, string $cid): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $p = $this->project($id);
        $c = $this->order($p, $cid);
        $ctx = app(RequestContext::class);
        $approver = $ctx->can('VAL_CHANGES', 'approve');
        if (! $approver && ! ($ctx->can('VAL_CHANGES', 'edit') && $c->submitted_by === $ctx->userId())) {
            throw ApiException::forbidden();
        }
        if ($approver && $c->submitted_by !== $ctx->userId() && blank($d['reason'] ?? null)) {
            throw ApiException::unprocessable('REASON', 'Escriba el motivo de la devolución.');
        }
        $this->orders->returnToDraft($p, $c, $d['reason'] ?? null);

        return $this->show($id, $cid);
    }

    public function approve(string $id, string $cid): JsonResponse
    {
        $p = $this->project($id);
        $this->orders->approve($p, $this->order($p, $cid));

        return $this->show($id, $cid);
    }

    public function destroy(string $id, string $cid): Response
    {
        $p = $this->project($id);
        $this->orders->delete($p, $this->order($p, $cid));

        return response()->noContent();
    }

    public function export(Request $request, ValuationExporter $exporter, string $id, string $cid): Response
    {
        $d = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]]);
        $p = $this->project($id);

        return $exporter->changeOrder($p, $this->order($p, $cid), $d['format']);
    }
}
