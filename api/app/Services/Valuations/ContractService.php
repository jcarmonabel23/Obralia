<?php

namespace App\Services\Valuations;

use App\Models\BudgetItem;
use App\Models\ChangeOrder;
use App\Models\Project;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El contrato vigente de una obra: el presupuesto protegido (contrato original) más las actas de modificación aprobadas.
 *
 *   Cantidad contratada de una partida = cantidad original + Σ variaciones aprobadas (aumentos +, disminuciones −)
 *   Obras extras                        = partidas nuevas de las actas aprobadas; se numeran E1, E2… después del original
 */
final class ContractService
{
    /** Variación aprobada de cada partida; con $before, solo la de las actas anteriores a ese número. */
    public function changes(Project $p, ?int $before = null): Collection
    {
        return DB::table('change_order_lines as l')->join('change_orders as c', 'c.id', '=', 'l.change_order_id')
            ->where('c.project_id', $p->id)->where('c.status', 'APPROVED')->when($before !== null, fn ($q) => $q->where('c.number', '<', $before))
            ->groupBy('l.budget_item_id')->selectRaw('l.budget_item_id, sum(l.quantity)::text as q')->pluck('q', 'budget_item_id');
    }

    /**
     * Renglones del contrato: capítulos y partidas del original y, al final, las obras extras aprobadas.
     * Con $at: el contrato tal como estaba antes de esa acta, más las obras extras que ella misma crea.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Project $p, ?ChangeOrder $at = null): array
    {
        $changes = $this->changes($p, $at?->number);
        $approved = ChangeOrder::where('project_id', $p->id)->where('status', 'APPROVED')
            ->when($at, fn ($q) => $q->where('number', '<', $at->number))->pluck('number', 'id');
        $rows = $extras = [];
        $chap = $num = 0;
        foreach (BudgetItem::where('project_id', $p->id)->orderBy('position')->get() as $r) {
            if ($r->origin === 'EXTRA') {
                if (isset($approved[$r->change_order_id]) || ($at && $r->change_order_id === $at->id)) {
                    $extras[] = $r;
                }

                continue;
            }
            if (! $r->isItem()) {
                $rows[] = ['id' => $r->id, 'row_type' => 'CHAPTER', 'number' => (string) ++$chap, 'description' => $r->description];

                continue;
            }
            $num++;
            $rows[] = $this->row($r, $r->alt_number ?: (string) $num, $r->quantity, $changes[$r->id] ?? '0');
        }
        if ($extras) {
            $rows[] = ['id' => 'extras', 'row_type' => 'CHAPTER', 'number' => 'E', 'description' => 'OBRAS EXTRAS'];
            foreach ($extras as $i => $r) {
                $rows[] = $this->row($r, $r->alt_number ?: 'E'.($i + 1), '0', $changes[$r->id] ?? '0') + [
                    'change_order_id' => $r->change_order_id, 'change_order_number' => $approved[$r->change_order_id] ?? $at?->number,
                ];
            }
        }

        return $rows;
    }

    private function row(BudgetItem $r, string $number, string $original, string $change): array
    {
        return [
            'id' => $r->id, 'row_type' => 'ITEM', 'origin' => $r->origin, 'number' => $number, 'code' => $r->code, 'description' => $r->description,
            'unit_code' => $r->unit_code, 'unit_price' => $r->unit_price, 'utility_unit' => $r->utility_unit,
            'original' => (string) BigDecimal::of($original), 'changes' => (string) BigDecimal::of($change),
            'quantity' => (string) BigDecimal::of($original)->plus($change),
        ];
    }

    /** Cantidad contratada de cada partida (solo partidas del contrato vigente). */
    public function quantities(Project $p): Collection
    {
        return collect($this->rows($p))->where('row_type', 'ITEM')->mapWithKeys(fn ($r) => [$r['id'] => $r['quantity']]);
    }

    /** Montos del contrato: original, modificaciones aprobadas y vigente, con su IVA. */
    public function totals(Project $p): array
    {
        $orders = ChangeOrder::where('project_id', $p->id)->where('status', 'APPROVED')->get();
        $sum = fn (string $k) => $orders->reduce(fn (BigDecimal $c, ChangeOrder $o) => $c->plus($o->{$k}), BigDecimal::zero());
        $original = BigDecimal::of($p->subtotal);
        $net = $sum('net');
        $sub = $original->plus($net);
        if ($p->vat_application === 'UTILITY') {
            $u = DB::table('change_order_lines as l')->join('change_orders as c', 'c.id', '=', 'l.change_order_id')
                ->join('budget_items as b', 'b.id', '=', 'l.budget_item_id')->where('c.project_id', $p->id)->where('c.status', 'APPROVED')
                ->selectRaw('coalesce(sum(l.quantity * b.utility_unit), 0)::text as u')->value('u');
            $utility = DB::table('budget_items')->where('project_id', $p->id)->where('row_type', 'ITEM')->where('origin', '<>', 'EXTRA')
                ->selectRaw('coalesce(sum(quantity * utility_unit), 0)::text as u')->value('u');
            $base = BigDecimal::of($utility)->plus($u);
        } else {
            $base = $sub;
        }
        $vat = $base->multipliedBy($p->vat_pct)->dividedBy(100, 2, RoundingMode::HALF_UP);
        $m = fn (BigDecimal $v) => (string) $v->toScale(2, RoundingMode::HALF_UP);

        return [
            'original' => $m($original), 'increases' => $m($sum('increases')), 'decreases' => $m($sum('decreases')), 'extras' => $m($sum('extras')),
            'changes' => $m($net), 'subtotal' => $m($sub), 'vat' => $m($vat), 'total' => $m($sub->plus($vat)),
            'variationPct' => $original->isZero() ? '0.00' : (string) $net->multipliedBy(100)->dividedBy($original, 2, RoundingMode::HALF_UP),
            'orders' => $orders->count(),
        ];
    }
}
