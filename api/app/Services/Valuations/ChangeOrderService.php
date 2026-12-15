<?php

namespace App\Services\Valuations;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\ChangeOrder;
use App\Models\ChangeOrderLine;
use App\Models\ItemTemplate;
use App\Models\Project;
use App\Services\Projects\BudgetService;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Actas de modificación: aumentos y disminuciones de partidas contratadas y obras extras (partidas nuevas).
 *
 * El presupuesto protegido no se toca: es el contrato original. Cada acta varía la cantidad contratada de sus partidas
 * al precio del contrato, y las obras extras se valoran con su propio análisis (de la base de precios, con los
 * parámetros y la tasa de la obra) o con un precio convenido. Flujo: borrador → enviada → aprobada, aprueba otra
 * persona y una sola acta abierta por obra. Una aprobada no se reabre: se corrige con otra acta.
 */
final class ChangeOrderService
{
    public function __construct(private ContractService $contracts, private BudgetService $budget) {}

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HALF_UP);
    }

    // --- Consultas --------------------------------------------------------------------------------

    public function overview(Project $p): array
    {
        $list = ChangeOrder::where('project_id', $p->id)->orderBy('number')->get();

        return [
            'contract' => $this->contracts->totals($p),
            'canCreate' => $p->is_protected && ! $list->contains(fn ($c) => $c->status !== 'APPROVED'),
            'orders' => $list->map(fn (ChangeOrder $c) => $this->header($c))->values()->all(),
        ];
    }

    public function title(ChangeOrder $c): string
    {
        return "Acta de modificación Nº {$c->number}";
    }

    public function header(ChangeOrder $c): array
    {
        $names = DB::table('users')->whereIn('id', array_filter([$c->created_by, $c->submitted_by, $c->approved_by]))->pluck('name', 'id');

        return array_intersect_key($c->toArray(), array_flip(['id', 'number', 'title', 'order_date', 'reason', 'status', 'increases', 'decreases', 'extras', 'net',
            'submitted_at', 'approved_at', 'return_reason', 'notes', 'created_by', 'submitted_by', 'approved_by']))
            + ['name' => $this->title($c), 'people' => [
                'createdBy' => $names[$c->created_by] ?? null, 'submittedBy' => $names[$c->submitted_by] ?? null, 'approvedBy' => $names[$c->approved_by] ?? null,
            ]];
    }

    /** Cantidad valuada de cada partida: valuaciones aprobadas más la que está abierta. */
    private function valued(Project $p): Collection
    {
        return DB::table('valuation_items as i')->join('valuations as v', 'v.id', '=', 'i.valuation_id')->where('v.project_id', $p->id)
            ->groupBy('i.budget_item_id')->selectRaw('i.budget_item_id, sum(i.quantity)::text as q')->pluck('q', 'budget_item_id');
    }

    /** El acta sobre el contrato: cada partida con lo contratado antes, la variación, lo contratado después y lo valuado. */
    public function detail(Project $p, ChangeOrder $c): array
    {
        $lines = ChangeOrderLine::where('change_order_id', $c->id)->get()->keyBy('budget_item_id');
        $valued = $this->valued($p);
        $rows = [];
        foreach ($this->contracts->rows($p, $c) as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $rows[] = $r;

                continue;
            }
            $l = $lines[$r['id']] ?? null;
            $change = BigDecimal::of($l?->quantity ?? 0);
            $after = BigDecimal::of($r['quantity'])->plus($change);
            $price = $c->status === 'APPROVED' && $l ? $l->unit_price : $r['unit_price'];
            $own = $r['origin'] === 'EXTRA' && ($r['change_order_id'] ?? null) === $c->id;
            $rows[] = array_diff_key($r, ['utility_unit' => 1]) + [
                'contracted' => $r['quantity'], 'change' => (string) $change, 'after' => (string) $after, 'unit_price' => $price,
                'kind' => $l?->kind, 'amount' => $l?->amount ?? '0.0000', 'valued' => $valued[$r['id']] ?? '0', 'own_extra' => $own,
                'below_valued' => $after->isLessThan($valued[$r['id']] ?? 0),
            ];
        }
        $t = $this->contracts->totals($p);
        // Contrato antes de esta acta: el original más las actas aprobadas anteriores.
        $prev = ChangeOrder::where('project_id', $p->id)->where('status', 'APPROVED')->where('number', '<', $c->number)->sum('net') ?: 0;
        $beforeAmount = BigDecimal::of($t['original'])->plus($prev);
        $afterAmount = $beforeAmount->plus($c->net);
        $orig = BigDecimal::of($t['original']);

        return [
            'order' => $this->header($c),
            'rows' => $rows,
            'summary' => [
                'original' => $t['original'], 'previousChanges' => self::money(BigDecimal::of($prev)), 'before' => self::money($beforeAmount),
                'increases' => $c->increases, 'decreases' => $c->decreases, 'extras' => $c->extras, 'net' => $c->net, 'after' => self::money($afterAmount),
                'variationPct' => $orig->isZero() ? '0.00' : (string) $afterAmount->minus($orig)->multipliedBy(100)->dividedBy($orig, 2, RoundingMode::HALF_UP),
                'currency' => $p->currency_code,
            ],
        ];
    }

    // --- Cambios ----------------------------------------------------------------------------------

    private function mutate(Project $project, ChangeOrder $order, array $statuses, callable $fn, bool $recompute = true): mixed
    {
        return DB::transaction(function () use ($project, $order, $statuses, $fn, $recompute) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $c = ChangeOrder::where('project_id', $p->id)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($c->status, $statuses, true)) {
                throw ApiException::conflict('CHANGE_ORDER_STATUS', match ($c->status) {
                    'APPROVED' => 'El acta está aprobada: sus cantidades y precios están congelados. Corrija con otra acta.',
                    'SUBMITTED' => 'El acta está enviada para aprobación. Devuélvala a borrador para modificarla.',
                    default => 'El acta está en borrador.',
                });
            }
            $out = $fn($p, $c);
            if ($recompute && $c->exists) {
                $this->recompute($p, $c);
            }

            return $out;
        });
    }

    public function create(Project $project, array $d): ChangeOrder
    {
        return DB::transaction(function () use ($project, $d) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            \App\Models\Closing::assertOpen($p->id);
            if (! $p->is_protected) {
                throw ApiException::conflict('BUDGET_NOT_PROTECTED', 'Proteja el presupuesto antes de modificarlo: el presupuesto protegido es el contrato original.');
            }
            $all = ChangeOrder::where('project_id', $p->id)->orderBy('number')->get();
            if ($open = $all->first(fn ($c) => $c->status !== 'APPROVED')) {
                throw ApiException::conflict('CHANGE_ORDER_OPEN', "Termine primero el {$this->title($open)}: solo puede haber un acta abierta por obra.");
            }

            return ChangeOrder::create([
                'project_id' => $p->id, 'number' => ($all->last()?->number ?? 0) + 1, 'title' => $d['title'],
                'order_date' => $d['order_date'] ?? now()->toDateString(), 'reason' => $d['reason'] ?? null, 'notes' => $d['notes'] ?? null, 'status' => 'DRAFT',
            ]);
        });
    }

    public function update(Project $p, ChangeOrder $c, array $d): void
    {
        $this->mutate($p, $c, ['DRAFT'], fn (Project $p, ChangeOrder $c) => $c->update(array_intersect_key($d, array_flip(['title', 'order_date', 'reason', 'notes']))), false);
    }

    /** Variación (con signo) de partidas ya contratadas; 0 la quita. Las obras extras del acta se cambian aparte. */
    public function setQuantities(Project $p, ChangeOrder $c, array $lines): int
    {
        return $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) use ($lines) {
            $rows = collect($this->contracts->rows($p, $c))->where('row_type', 'ITEM')->keyBy('id');
            foreach ($lines as $l) {
                $r = $rows[$l['budget_item_id']] ?? null;
                if (! $r || ($r['origin'] === 'EXTRA' && ($r['change_order_id'] ?? null) === $c->id)) {
                    throw ApiException::unprocessable('ITEM', 'Alguna partida no pertenece al contrato de la obra.');
                }
                $q = BigDecimal::of($l['quantity'])->toScale(4, RoundingMode::HALF_UP);
                if ($q->isZero()) {
                    ChangeOrderLine::where('change_order_id', $c->id)->where('budget_item_id', $r['id'])->delete();

                    continue;
                }
                if (BigDecimal::of($r['quantity'])->plus($q)->isNegative()) {
                    throw ApiException::unprocessable('NEGATIVE', "La partida {$r['number']} quedaría con cantidad negativa: se pueden disminuir hasta {$r['quantity']}.");
                }
                ChangeOrderLine::updateOrCreate(['change_order_id' => $c->id, 'budget_item_id' => $r['id']],
                    ['project_id' => $p->id, 'kind' => $q->isNegative() ? 'DECREASE' : 'INCREASE', 'quantity' => (string) $q]);
            }

            return count($lines);
        });
    }

    /**
     * Agrega una obra extra: desde una partida de la base de precios (con su análisis) o escrita a mano con su precio.
     *
     * @param  array{template_id?: string|null, description?: string|null, unit_code?: string|null, unit_price?: mixed, quantity: mixed, notes?: string|null}  $d
     */
    public function addExtra(Project $p, ChangeOrder $c, array $d): BudgetItem
    {
        return $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) use ($d) {
            $pos = (int) BudgetItem::where('project_id', $p->id)->max('position') + 1;
            if (! empty($d['template_id'])) {
                $tpl = ItemTemplate::findOrFail($d['template_id']);
                $item = $this->budget->addFromTemplate($p, $tpl, '0', $pos);
                $item->update(['origin' => 'EXTRA', 'change_order_id' => $c->id]);
            } else {
                if (empty($d['description']) || ! isset($d['unit_price'])) {
                    throw ApiException::unprocessable('EXTRA', 'Escriba la descripción y el precio de la obra extra, o elíjala de la base de precios.');
                }
                $item = BudgetItem::create([
                    'project_id' => $p->id, 'row_type' => 'ITEM', 'origin' => 'EXTRA', 'change_order_id' => $c->id, 'position' => $pos,
                    'description' => $d['description'], 'unit_code' => $d['unit_code'] ?? null, 'quantity' => 0, 'yield' => 1,
                ]);
            }
            $this->applyExtra($p, $c, $item, $d);

            return $item->refresh();
        });
    }

    public function updateExtra(Project $p, ChangeOrder $c, string $itemId, array $d): void
    {
        $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) use ($itemId, $d) {
            $this->applyExtra($p, $c, $this->extra($c, $itemId), $d);
        });
    }

    private function applyExtra(Project $p, ChangeOrder $c, BudgetItem $item, array $d): void
    {
        $fill = array_intersect_key($d, array_flip(['description', 'unit_code', 'notes']));
        if (array_key_exists('unit_price', $d)) {
            $price = $d['unit_price'] === null || $d['unit_price'] === '' ? null : (string) BigDecimal::of($d['unit_price'])->toScale(max(2, (int) $p->unit_price_decimals), RoundingMode::HALF_UP);
            if ($price === null && ! $item->lines()->exists()) {
                throw ApiException::unprocessable('EXTRA_PRICE', 'La obra extra no tiene análisis de precio: escriba su precio.');
            }
            $fill['assumed_price'] = $price;
        }
        $item->update($fill);
        $this->budget->recalculate($p, [$item->id]);
        if (array_key_exists('quantity', $d)) {
            $q = BigDecimal::of($d['quantity'])->toScale(4, RoundingMode::HALF_UP);
            if (! $q->isPositive()) {
                throw ApiException::unprocessable('QUANTITY', 'La cantidad de la obra extra debe ser mayor que 0.');
            }
            ChangeOrderLine::updateOrCreate(['change_order_id' => $c->id, 'budget_item_id' => $item->id], ['project_id' => $p->id, 'kind' => 'EXTRA', 'quantity' => (string) $q]);
        }
    }

    public function deleteExtra(Project $p, ChangeOrder $c, string $itemId): void
    {
        $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) use ($itemId) {
            $item = $this->extra($c, $itemId);
            ChangeOrderLine::where('budget_item_id', $item->id)->delete();
            $item->delete(); // su análisis se borra en cascada
        });
    }

    private function extra(ChangeOrder $c, string $itemId): BudgetItem
    {
        return BudgetItem::where('change_order_id', $c->id)->whereKey($itemId)->first()
            ?? throw ApiException::notFound('La obra extra no pertenece a esta acta.');
    }

    public function submit(Project $p, ChangeOrder $c): void
    {
        $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) {
            $this->assertValid($p, $c);
            $c->update(['status' => 'SUBMITTED', 'submitted_by' => app(RequestContext::class)->userId(), 'submitted_at' => now(), 'return_reason' => null]);
        });
    }

    public function returnToDraft(Project $p, ChangeOrder $c, ?string $reason): void
    {
        $this->mutate($p, $c, ['SUBMITTED'], fn (Project $p, ChangeOrder $c) => $c->update(['status' => 'DRAFT', 'return_reason' => $reason, 'submitted_by' => null, 'submitted_at' => null]), false);
    }

    public function approve(Project $p, ChangeOrder $c): void
    {
        $this->mutate($p, $c, ['SUBMITTED'], function (Project $p, ChangeOrder $c) {
            $me = app(RequestContext::class)->userId();
            if (in_array($me, [$c->created_by, $c->submitted_by], true)) {
                throw ApiException::forbidden('Quien elabora o envía un acta de modificación no puede aprobarla. Debe aprobarla otra persona.', 'SELF_APPROVAL');
            }
            $this->assertValid($p, $c);
            $this->recompute($p, $c);
            $c->update(['status' => 'APPROVED', 'approved_by' => $me, 'approved_at' => now()]);
        }, false);
    }

    public function delete(Project $p, ChangeOrder $c): void
    {
        $this->mutate($p, $c, ['DRAFT'], function (Project $p, ChangeOrder $c) {
            ChangeOrderLine::where('change_order_id', $c->id)->delete();
            BudgetItem::where('change_order_id', $c->id)->delete();
            $c->delete();
        }, false);
    }

    /** Un acta con variaciones, extras con precio, y ninguna partida por debajo de lo ya valuado. */
    private function assertValid(Project $p, ChangeOrder $c): void
    {
        $lines = ChangeOrderLine::where('change_order_id', $c->id)->get();
        if ($lines->isEmpty()) {
            throw ApiException::unprocessable('EMPTY', 'El acta no tiene aumentos, disminuciones ni obras extras.');
        }
        $rows = collect($this->contracts->rows($p, $c))->where('row_type', 'ITEM')->keyBy('id');
        $valued = $this->valued($p);
        $below = $noPrice = [];
        foreach ($lines as $l) {
            $r = $rows[$l->budget_item_id] ?? throw ApiException::unprocessable('ITEM', 'Alguna partida del acta ya no pertenece al contrato.');
            $label = $r['number'].' '.mb_strimwidth($r['description'], 0, 60, '…');
            $after = BigDecimal::of($r['quantity'])->plus($l->quantity);
            if ($after->isNegative() || $after->isLessThan($valued[$l->budget_item_id] ?? 0)) {
                $below[] = $label;
            }
            if ($l->kind === 'EXTRA' && ! BigDecimal::of($r['unit_price'])->isPositive()) {
                $noPrice[] = $label;
            }
        }
        if ($below) {
            throw ApiException::unprocessable('BELOW_VALUED', 'La disminución dejaría '.count($below).' partida(s) por debajo de lo ya valuado.', ['items' => $below]);
        }
        if ($noPrice) {
            throw ApiException::unprocessable('EXTRA_PRICE', count($noPrice).' obra(s) extra(s) no tienen precio.', ['items' => $noPrice]);
        }
    }

    /** Precio vigente de cada partida y montos del acta. */
    public function recompute(Project $p, ChangeOrder $c): void
    {
        $prices = BudgetItem::whereIn('id', ChangeOrderLine::where('change_order_id', $c->id)->pluck('budget_item_id'))->pluck('unit_price', 'id');
        $sum = ['INCREASE' => BigDecimal::zero(), 'DECREASE' => BigDecimal::zero(), 'EXTRA' => BigDecimal::zero()];
        foreach (ChangeOrderLine::where('change_order_id', $c->id)->get() as $l) {
            $price = $prices[$l->budget_item_id];
            $amount = BigDecimal::of($l->quantity)->multipliedBy($price)->toScale(2, RoundingMode::HALF_UP);
            $l->update(['unit_price' => $price, 'amount' => (string) $amount]);
            $sum[$l->kind] = $sum[$l->kind]->plus($amount);
        }
        $c->update([
            'increases' => self::money($sum['INCREASE']), 'decreases' => self::money($sum['DECREASE']), 'extras' => self::money($sum['EXTRA']),
            'net' => self::money($sum['INCREASE']->plus($sum['DECREASE'])->plus($sum['EXTRA'])),
        ]);
    }
}
