<?php

namespace App\Services\Valuations;

use App\Exceptions\ApiException;
use App\Models\Advance;
use App\Models\BudgetItem;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\Valuation;
use App\Models\ValuationDeduction;
use App\Models\ValuationItem;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Valuaciones de obra.
 *
 *   Monto valuado (bruto)  = Σ cantidad del período × precio unitario del presupuesto protegido (o de la obra extra)
 *   Tope de cada partida   = cantidad contratada: la original más los aumentos y disminuciones aprobados
 *   Amortización           = bruto × % de anticipo, sin pasar del saldo por amortizar (la final amortiza todo el saldo)
 *   Neto                   = bruto − amortización
 *   IVA                    = neto × IVA %   (si la obra aplica el IVA a la utilidad: la utilidad valuada, en la proporción del neto)
 *   Retenciones            = cada una sobre el bruto, el neto o el IVA
 *   A pagar                = neto + IVA − retenciones
 *
 * Flujo: borrador → enviada → aprobada. Aprueba otra persona (segregación de funciones), y al aprobar se congelan los
 * montos y la tasa del día de la valuación. Solo una valuación abierta por obra, de modo que lo "anterior" de cada
 * partida es siempre lo aprobado.
 */
final class ValuationService
{
    public const DEDUCTION_BASES = ['GROSS' => 'monto valuado', 'NET' => 'neto', 'VAT' => 'IVA'];

    public function __construct(private RateService $rates, private ContractService $contracts) {}

    private function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HALF_UP);
    }

    // --- Consultas --------------------------------------------------------------------------------

    /** Valuaciones de la obra con el avance acumulado y el estado del anticipo. */
    public function overview(Project $p): array
    {
        $list = Valuation::where('project_id', $p->id)->orderBy('number')->get();
        $approved = $list->where('status', 'APPROVED');
        $valued = $approved->reduce(fn (BigDecimal $c, Valuation $v) => $c->plus($v->gross), BigDecimal::zero());

        return [
            'contract' => $this->contract($p, $valued),
            'advance' => $this->advanceStatus($p),
            'canCreate' => $p->is_protected && ! $list->contains(fn ($v) => $v->status !== 'APPROVED' || $v->is_final),
            'valuations' => $list->map(fn (Valuation $v) => $this->header($v))->values()->all(),
        ];
    }

    private function contract(Project $p, BigDecimal $valued): array
    {
        $t = $this->contracts->totals($p);
        $sub = BigDecimal::of($t['subtotal']);

        return [
            'original' => $t['original'], 'changes' => $t['changes'], 'orders' => $t['orders'],
            'subtotal' => $t['subtotal'], 'vatPct' => $p->vat_pct, 'total' => $t['total'], 'protected' => $p->is_protected,
            'valued' => self::money($valued), 'valuedPct' => $sub->isZero() ? '0.00' : (string) $valued->multipliedBy(100)->dividedBy($sub, 2, RoundingMode::HALF_UP),
            'remaining' => self::money($sub->minus($valued)),
        ];
    }

    /** Anticipo: pactado, recibido, amortizado en valuaciones aprobadas y saldo. */
    public function advanceStatus(Project $p): array
    {
        $received = BigDecimal::of(Advance::where('project_id', $p->id)->sum('amount') ?: 0);
        $amortized = BigDecimal::of(Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->sum('amortization') ?: 0);

        return [
            'pct' => $p->advance_pct,
            'agreed' => self::money(BigDecimal::of($p->subtotal)->multipliedBy($p->advance_pct)->dividedBy(100, 4, RoundingMode::HALF_UP)),
            'received' => self::money($received), 'amortized' => self::money($amortized), 'balance' => self::money($received->minus($amortized)),
        ];
    }

    public function header(Valuation $v): array
    {
        return array_intersect_key($v->toArray(), array_flip(['id', 'number', 'label', 'period_start', 'period_end', 'valuation_date', 'is_final', 'status', 'currency_code',
            'vat_pct', 'advance_pct', 'gross', 'amortization', 'net', 'vat', 'deductions', 'payable', 'rate_type', 'rate', 'rate_date',
            'submitted_at', 'approved_at', 'return_reason', 'notes', 'created_by', 'submitted_by', 'approved_by']))
            + ['title' => $this->title($v), 'people' => $this->people($v)];
    }

    public function title(Valuation $v): string
    {
        return $v->label ?: "Valuación Nº {$v->number}";
    }

    private function people(Valuation $v): array
    {
        $names = DB::table('users')->whereIn('id', array_filter([$v->created_by, $v->submitted_by, $v->approved_by]))->pluck('name', 'id');

        return ['createdBy' => $names[$v->created_by] ?? null, 'submittedBy' => $names[$v->submitted_by] ?? null, 'approvedBy' => $names[$v->approved_by] ?? null];
    }

    /** Cantidades aprobadas de cada partida en las valuaciones anteriores a la indicada. */
    public function previous(Project $p, int $beforeNumber): Collection
    {
        return DB::table('valuation_items as i')->join('valuations as v', 'v.id', '=', 'i.valuation_id')
            ->where('v.project_id', $p->id)->where('v.status', 'APPROVED')->where('v.number', '<', $beforeNumber)
            ->groupBy('i.budget_item_id')->selectRaw('i.budget_item_id, sum(i.quantity)::text as q, sum(i.amount)::text as a')
            ->get()->keyBy('budget_item_id');
    }

    /** Valuación completa: renglones del presupuesto con lo anterior, lo de este período y lo acumulado, y su carátula. */
    public function detail(Project $p, Valuation $v): array
    {
        $prev = $this->previous($p, $v->number);
        $mine = ValuationItem::where('valuation_id', $v->id)->get()->keyBy('budget_item_id');
        $measured = Measurement::where('valuation_id', $v->id)->groupBy('budget_item_id')
            ->selectRaw('budget_item_id, sum(quantity)::text as q')->pluck('q', 'budget_item_id');
        $rows = [];
        $over = 0;
        foreach ($this->contracts->rows($p) as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $rows[] = $r;

                continue;
            }
            $id = $r['id'];
            $line = $mine[$id] ?? null;
            $before = BigDecimal::of($prev[$id]->q ?? 0);
            $now = BigDecimal::of($line?->quantity ?? 0);
            $acc = $before->plus($now);
            $budget = BigDecimal::of($r['quantity']);
            $price = $line?->unit_price ?? $r['unit_price'];
            $exceeds = $acc->isGreaterThan($budget);
            $over += $exceeds ? 1 : 0;
            $rows[] = [
                'id' => $id, 'row_type' => 'ITEM', 'origin' => $r['origin'], 'number' => $r['number'], 'code' => $r['code'], 'description' => $r['description'],
                'unit_code' => $r['unit_code'], 'unit_price' => $price, 'budget' => $r['quantity'], 'original' => $r['original'], 'changes' => $r['changes'],
                'previous' => (string) $before, 'quantity' => (string) $now, 'accumulated' => (string) $acc, 'remaining' => (string) $budget->minus($acc),
                'pct' => $budget->isZero() ? null : (string) $acc->multipliedBy(100)->dividedBy($budget, 2, RoundingMode::HALF_UP),
                'previousAmount' => self::money(BigDecimal::of($prev[$id]->a ?? 0)), 'amount' => $line?->amount ?? '0.0000',
                'accumulatedAmount' => self::money(BigDecimal::of($prev[$id]->a ?? 0)->plus($line?->amount ?? 0)),
                'measured' => $measured[$id] ?? null, 'exceeds' => $exceeds,
            ];
        }
        $before = Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->where('number', '<', $v->number);
        $prevGross = BigDecimal::of((clone $before)->sum('gross') ?: 0);
        $t = $this->contracts->totals($p);
        $sub = BigDecimal::of($t['subtotal']);
        $acc = $prevGross->plus($v->gross);

        return [
            'valuation' => $this->header($v),
            'rows' => $rows,
            'deductions' => $v->deductionLines()->get(['id', 'name', 'base', 'pct', 'amount'])->toArray(),
            'summary' => [
                'original' => $t['original'], 'changes' => $t['changes'], 'contract' => self::money($sub), 'previous' => self::money($prevGross), 'current' => $v->gross, 'accumulated' => self::money($acc),
                'accumulatedPct' => $sub->isZero() ? '0.00' : (string) $acc->multipliedBy(100)->dividedBy($sub, 2, RoundingMode::HALF_UP),
                'remaining' => self::money($sub->minus($acc)),
                'advance' => $this->advanceAt($p, $v),
                'over' => $over,
                'pendingMeasurements' => $v->status === 'DRAFT' ? $this->pendingMeasurements($p, $v)->count() : 0,
            ],
            'equivalent' => $this->equivalent($p, $v),
        ];
    }

    /** Anticipo visto desde una valuación: recibido a su fecha, amortizado antes, en ella y saldo. */
    private function advanceAt(Project $p, Valuation $v): array
    {
        $received = BigDecimal::of(Advance::where('project_id', $p->id)->where('received_on', '<=', $v->valuation_date)->sum('amount') ?: 0);
        $before = BigDecimal::of(Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->where('number', '<', $v->number)->sum('amortization') ?: 0);

        return [
            'pct' => $v->advance_pct, 'received' => self::money($received), 'previous' => self::money($before), 'current' => $v->amortization,
            'balance' => self::money($received->minus($before)->minus($v->amortization)),
        ];
    }

    /** Montos en la otra moneda: con la tasa congelada si está aprobada; si no, con la del día de la valuación (estimado). */
    public function equivalent(Project $p, Valuation $v): ?array
    {
        $rate = $v->rate;
        $date = $v->rate_date?->toDateString();
        if ($rate === null) {
            $r = $this->rates->rateFor($v->rate_type, $v->valuation_date->toDateString());
            [$rate, $date] = [$r?->rate, $r?->rate_date?->toDateString()];
        }
        if ($rate === null) {
            return null;
        }
        $to = $v->currency_code === 'USD' ? 'VES' : 'USD';
        $conv = fn ($x) => self::money($to === 'VES' ? BigDecimal::of($x)->multipliedBy($rate) : BigDecimal::of($x)->dividedBy($rate, 8, RoundingMode::HALF_UP));

        return [
            'currency' => $to, 'rate' => (string) $rate, 'rateType' => $v->rate_type, 'rateDate' => $date, 'estimated' => $v->rate === null,
            'gross' => $conv($v->gross), 'net' => $conv($v->net), 'vat' => $conv($v->vat), 'deductions' => $conv($v->deductions), 'payable' => $conv($v->payable),
        ];
    }

    // --- Cambios ----------------------------------------------------------------------------------

    /**
     * Bloquea la obra y la valuación, exige el estado indicado y recalcula después del cambio.
     *
     * @template T
     *
     * @param  callable(Project, Valuation): T  $fn
     * @return T
     */
    private function mutate(Project $project, Valuation $valuation, array $statuses, callable $fn, bool $recompute = true): mixed
    {
        return DB::transaction(function () use ($project, $valuation, $statuses, $fn, $recompute) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $v = Valuation::where('project_id', $p->id)->whereKey($valuation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($v->status, $statuses, true)) {
                throw ApiException::conflict('VALUATION_STATUS', match ($v->status) {
                    'APPROVED' => 'La valuación está aprobada: sus montos están congelados.',
                    'SUBMITTED' => 'La valuación está enviada para aprobación. Devuélvala a borrador para modificarla.',
                    default => 'La valuación está en borrador.',
                });
            }
            $out = $fn($p, $v);
            if ($recompute && $v->exists) {
                $this->recompute($p, $v);
            }

            return $out;
        });
    }

    public function create(Project $project, array $d): Valuation
    {
        return DB::transaction(function () use ($project, $d) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            \App\Models\Closing::assertOpen($p->id);
            if (! $p->is_protected) {
                throw ApiException::conflict('BUDGET_NOT_PROTECTED', 'Proteja el presupuesto antes de valuar: los precios de la valuación son los del presupuesto.');
            }
            $all = Valuation::where('project_id', $p->id)->orderBy('number')->get();
            if ($open = $all->first(fn ($v) => $v->status !== 'APPROVED')) {
                throw ApiException::conflict('VALUATION_OPEN', "Termine primero la {$this->title($open)}: solo puede haber una valuación abierta por obra.");
            }
            $last = $all->last();
            if ($last?->is_final) {
                throw ApiException::conflict('VALUATION_FINAL', 'La obra ya tiene su valuación final.');
            }
            $start = $d['period_start'] ?? ($last ? $last->period_end->addDay()->toDateString() : ($p->start_date?->toDateString() ?? $p->budget_date->toDateString()));
            $end = $d['period_end'] ?? max($start, now()->toDateString());
            if ($last && $start <= $last->period_end->toDateString()) {
                throw ApiException::unprocessable('PERIOD_OVERLAP', 'El período empieza antes de que termine el de la valuación anterior ('.$last->period_end->format('d/m/Y').').');
            }
            if ($end < $start) {
                throw ApiException::unprocessable('PERIOD', 'El período termina antes de empezar.');
            }
            $v = Valuation::create([
                'project_id' => $p->id, 'number' => ($last?->number ?? 0) + 1, 'label' => $d['label'] ?? null,
                'period_start' => $start, 'period_end' => $end, 'valuation_date' => $d['valuation_date'] ?? $end,
                'is_final' => (bool) ($d['is_final'] ?? false), 'status' => 'DRAFT', 'currency_code' => $p->currency_code,
                'vat_pct' => $p->vat_pct, 'advance_pct' => $p->advance_pct, 'rate_type' => $p->rate_type, 'notes' => $d['notes'] ?? null,
            ]);
            foreach (array_values($p->deductions ?? []) as $i => $x) {
                ValuationDeduction::create(['project_id' => $p->id, 'valuation_id' => $v->id, 'name' => $x['name'], 'base' => $x['base'], 'pct' => $x['pct'], 'order_list' => $i + 1]);
            }
            $this->recompute($p, $v);

            return $v;
        });
    }

    /** Encabezado (período, fecha, texto alterno, final, notas) y retenciones de una valuación en borrador. */
    public function update(Project $p, Valuation $v, array $d): void
    {
        $this->mutate($p, $v, ['DRAFT'], function (Project $p, Valuation $v) use ($d) {
            $v->fill(array_intersect_key($d, array_flip(['label', 'period_start', 'period_end', 'valuation_date', 'is_final', 'notes'])));
            $prev = Valuation::where('project_id', $p->id)->where('number', '<', $v->number)->orderByDesc('number')->first();
            if ($prev && $v->period_start->toDateString() <= $prev->period_end->toDateString()) {
                throw ApiException::unprocessable('PERIOD_OVERLAP', 'El período empieza antes de que termine el de la valuación anterior ('.$prev->period_end->format('d/m/Y').').');
            }
            if ($v->period_end->lt($v->period_start)) {
                throw ApiException::unprocessable('PERIOD', 'El período termina antes de empezar.');
            }
            $v->save();
            if (array_key_exists('deductions', $d)) {
                ValuationDeduction::where('valuation_id', $v->id)->delete();
                foreach (array_values($d['deductions']) as $i => $x) {
                    ValuationDeduction::create(['project_id' => $p->id, 'valuation_id' => $v->id, 'name' => $x['name'], 'base' => $x['base'], 'pct' => $x['pct'], 'order_list' => $i + 1]);
                }
            }
        });
    }

    /** Fija la cantidad del período de varias partidas; 0 la quita. */
    public function setQuantities(Project $p, Valuation $v, array $lines): int
    {
        return $this->mutate($p, $v, ['DRAFT'], function (Project $p, Valuation $v) use ($lines) {
            $ids = array_column($lines, 'budget_item_id');
            $items = $this->contracts->quantities($p)->only($ids);
            if (count($items) !== count(array_unique($ids))) {
                throw ApiException::unprocessable('ITEM', 'Alguna partida no pertenece al contrato de la obra.');
            }
            foreach ($lines as $l) {
                $q = BigDecimal::of($l['quantity']);
                if ($q->isZero()) {
                    ValuationItem::where('valuation_id', $v->id)->where('budget_item_id', $l['budget_item_id'])->delete();
                } else {
                    ValuationItem::updateOrCreate(['valuation_id' => $v->id, 'budget_item_id' => $l['budget_item_id']],
                        ['project_id' => $p->id, 'quantity' => (string) $q->toScale(4, RoundingMode::HALF_UP), 'unit_price' => 0, 'amount' => 0]);
                }
            }

            return count($lines);
        });
    }

    /** Mediciones aprobadas, aún sin valuar, hasta el fin del período. */
    private function pendingMeasurements(Project $p, Valuation $v): \Illuminate\Database\Eloquent\Builder
    {
        return Measurement::where('project_id', $p->id)->where('status', 'APPROVED')->whereNull('valuation_id')
            ->where('measured_on', '<=', $v->period_end->toDateString());
    }

    /** Suma a la valuación las mediciones aprobadas pendientes y las marca como valuadas. */
    public function loadMeasurements(Project $p, Valuation $v): array
    {
        return $this->mutate($p, $v, ['DRAFT'], function (Project $p, Valuation $v) {
            $rows = $this->pendingMeasurements($p, $v)->lockForUpdate()->get();
            foreach ($rows->groupBy('budget_item_id') as $itemId => $ms) {
                $sum = $ms->reduce(fn (BigDecimal $c, Measurement $m) => $c->plus($m->quantity), BigDecimal::zero());
                $line = ValuationItem::firstOrNew(['valuation_id' => $v->id, 'budget_item_id' => $itemId], ['project_id' => $p->id, 'quantity' => 0, 'unit_price' => 0, 'amount' => 0]);
                $line->quantity = (string) BigDecimal::of($line->quantity)->plus($sum);
                $line->save();
            }
            Measurement::whereIn('id', $rows->pluck('id'))->update(['valuation_id' => $v->id]);

            return ['measurements' => $rows->count(), 'items' => $rows->pluck('budget_item_id')->unique()->count()];
        });
    }

    public function submit(Project $p, Valuation $v): void
    {
        $this->mutate($p, $v, ['DRAFT'], function (Project $p, Valuation $v) {
            $this->assertQuantities($p, $v);
            $v->update(['status' => 'SUBMITTED', 'submitted_by' => $this->ctx()->userId(), 'submitted_at' => now(), 'return_reason' => null]);
        });
    }

    /** Devuelve a borrador una valuación enviada (quien la envió, para corregir; o quien aprueba, con un motivo). */
    public function returnToDraft(Project $p, Valuation $v, ?string $reason): void
    {
        $this->mutate($p, $v, ['SUBMITTED'], function (Project $p, Valuation $v) use ($reason) {
            $v->update(['status' => 'DRAFT', 'return_reason' => $reason, 'submitted_by' => null, 'submitted_at' => null]);
        }, false);
    }

    public function approve(Project $p, Valuation $v): void
    {
        $this->mutate($p, $v, ['SUBMITTED'], function (Project $p, Valuation $v) {
            $me = $this->ctx()->userId();
            if (in_array($me, [$v->created_by, $v->submitted_by], true)) {
                throw ApiException::forbidden('Quien elabora o envía una valuación no puede aprobarla. Debe aprobarla otra persona.', 'SELF_APPROVAL');
            }
            $this->assertQuantities($p, $v);
            $rate = $this->rates->rateFor($v->rate_type, $v->valuation_date->toDateString());
            if (! $rate) {
                throw ApiException::conflict('NO_RATE', 'No hay tasa '.($v->rate_type === 'BCV' ? 'BCV' : 'paralela').' aprobada para el '.$v->valuation_date->format('d/m/Y').'. Cárguela antes de aprobar.');
            }
            $this->recompute($p, $v);
            $v->update(['status' => 'APPROVED', 'approved_by' => $me, 'approved_at' => now(), 'rate' => $rate->rate, 'rate_date' => $rate->rate_date]);
            if ($p->status === 'BUDGET') {
                $p->update(['status' => 'IN_PROGRESS']);
            }
        }, false);
    }

    /** Reabre la última valuación aprobada (vuelve a borrador y suelta la tasa congelada). */
    public function reopen(Project $p, Valuation $v): void
    {
        $this->mutate($p, $v, ['APPROVED'], function (Project $p, Valuation $v) {
            if (Valuation::where('project_id', $p->id)->where('number', '>', $v->number)->exists()) {
                throw ApiException::conflict('NOT_LAST', 'Solo se reabre la última valuación. Elimine o reabra primero las posteriores.');
            }
            $v->update(['status' => 'DRAFT', 'approved_by' => null, 'approved_at' => null, 'submitted_by' => null, 'submitted_at' => null, 'rate' => null, 'rate_date' => null]);
        });
    }

    public function delete(Project $p, Valuation $v): void
    {
        $this->mutate($p, $v, ['DRAFT'], function (Project $p, Valuation $v) {
            if (Valuation::where('project_id', $p->id)->where('number', '>', $v->number)->exists()) {
                throw ApiException::conflict('NOT_LAST', 'Solo se elimina la última valuación.');
            }
            $v->delete(); // las mediciones que tomó quedan libres (ON DELETE SET NULL)
        }, false);
    }

    /** Lo acumulado de cada partida no puede pasar de lo presupuestado ni quedar negativo. */
    private function assertQuantities(Project $p, Valuation $v): void
    {
        $lines = ValuationItem::where('valuation_id', $v->id)->get();
        if ($lines->isEmpty()) {
            throw ApiException::unprocessable('EMPTY', 'La valuación no tiene cantidades.');
        }
        $prev = $this->previous($p, $v->number);
        $items = collect($this->contracts->rows($p))->where('row_type', 'ITEM')->keyBy('id');
        $over = $neg = [];
        foreach ($lines as $l) {
            $it = $items[$l->budget_item_id] ?? null;
            if (! $it) {
                throw ApiException::unprocessable('ITEM', 'Alguna partida de la valuación ya no pertenece al contrato de la obra.');
            }
            $acc = BigDecimal::of($prev[$it['id']]->q ?? 0)->plus($l->quantity);
            $label = $it['number'].' '.mb_strimwidth($it['description'], 0, 60, '…');
            if ($acc->isGreaterThan($it['quantity'])) {
                $over[] = $label;
            } elseif ($acc->isNegative()) {
                $neg[] = $label;
            }
        }
        if ($over) {
            throw ApiException::unprocessable('OVER_BUDGET', 'Lo valuado pasaría de lo contratado en '.count($over).' partida(s). La diferencia requiere un aumento de obra.', ['items' => $over]);
        }
        if ($neg) {
            throw ApiException::unprocessable('NEGATIVE', 'Lo valuado quedaría negativo en '.count($neg).' partida(s).', ['items' => $neg]);
        }
    }

    /** Precios del presupuesto, montos de cada partida y carátula de la valuación. */
    public function recompute(Project $p, Valuation $v): void
    {
        $items = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->get(['id', 'unit_price', 'utility_unit'])->keyBy('id');
        $gross = $utility = BigDecimal::zero();
        foreach (ValuationItem::where('valuation_id', $v->id)->get() as $l) {
            $it = $items[$l->budget_item_id];
            $amount = BigDecimal::of($l->quantity)->multipliedBy($it->unit_price)->toScale(2, RoundingMode::HALF_UP);
            $l->update(['unit_price' => $it->unit_price, 'amount' => (string) $amount]);
            $gross = $gross->plus($amount);
            $utility = $utility->plus(BigDecimal::of($l->quantity)->multipliedBy($it->utility_unit ?? 0));
        }

        $v->fill(['vat_pct' => $p->vat_pct, 'advance_pct' => $p->advance_pct, 'currency_code' => $p->currency_code, 'rate_type' => $p->rate_type]);
        $received = BigDecimal::of(Advance::where('project_id', $p->id)->where('received_on', '<=', $v->valuation_date->toDateString())->sum('amount') ?: 0);
        $before = BigDecimal::of(Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->where('number', '<', $v->number)->sum('amortization') ?: 0);
        $balance = BigDecimal::max(BigDecimal::zero(), $received->minus($before));
        $amort = match (true) {
            ! $gross->isPositive() => BigDecimal::zero(),
            $v->is_final => BigDecimal::min($balance, $gross),
            default => BigDecimal::min($balance, $gross->multipliedBy($v->advance_pct)->dividedBy(100, 2, RoundingMode::HALF_UP)),
        };
        $net = $gross->minus($amort);
        $base = $p->vat_application === 'UTILITY'
            ? ($gross->isZero() ? BigDecimal::zero() : $utility->multipliedBy($net)->dividedBy($gross, 4, RoundingMode::HALF_UP))
            : $net;
        $vat = $base->multipliedBy($v->vat_pct)->dividedBy(100, 2, RoundingMode::HALF_UP);
        $ded = BigDecimal::zero();
        foreach (ValuationDeduction::where('valuation_id', $v->id)->get() as $x) {
            $b = match ($x->base) { 'GROSS' => $gross, 'NET' => $net, 'VAT' => $vat };
            $a = $b->multipliedBy($x->pct)->dividedBy(100, 2, RoundingMode::HALF_UP);
            $x->update(['amount' => (string) $a]);
            $ded = $ded->plus($a);
        }
        $v->fill([
            'gross' => self::money($gross), 'amortization' => self::money($amort), 'net' => self::money($net), 'vat' => self::money($vat),
            'deductions' => self::money($ded), 'payable' => self::money($net->plus($vat)->minus($ded)),
        ])->save();
    }

    /** Las condiciones de pago cambian lo que aún no está aprobado. */
    public function recomputeOpen(Project $p): void
    {
        foreach (Valuation::where('project_id', $p->id)->where('status', '<>', 'APPROVED')->get() as $v) {
            $this->recompute($p, $v);
        }
    }
}
