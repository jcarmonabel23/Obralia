<?php

namespace App\Services\Valuations;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\Escalation;
use App\Models\EscalationLine;
use App\Models\FamilyIndex;
use App\Models\Input;
use App\Models\InputFamily;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Models\Valuation;
use App\Models\ValuationItem;
use App\Services\Projects\BudgetService;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reconsideraciones de precios de lo ejecutado en una valuación aprobada.
 *
 *   Fórmula polinómica   variación = Σ (valuado × coeficiente de la familia) × (I1 ÷ I0 − 1)
 *                        coeficiente = parte del costo directo de lo valuado que corresponde a cada familia de insumos,
 *                        sacada de los análisis de precio. I0: índice del mes del presupuesto; I1: del mes de ejecución.
 *   Por insumos          variación = Σ valuado de la partida × (precio recalculado con precios nuevos ÷ precio con los base − 1)
 *   Diferencial cambiario igual, recalculando con la tasa nueva en lugar de la del presupuesto (contratos en Bs.).
 *
 * La parte de la variación que corresponde al anticipo amortizado en la valuación no se reconoce (lo pagado por
 * adelantado no sufrió el alza): advance_share = variación × amortizado ÷ valuado. Partidas sin análisis e insumos
 * sin familia no se ajustan y se avisan. Flujo: borrador → enviada → aprobada; aprueba otra persona.
 */
final class EscalationService
{
    public const METHODS = ['POLYNOMIAL' => 'Fórmula polinómica', 'INPUTS' => 'Variación de precios de insumos', 'EXCHANGE' => 'Diferencial cambiario'];

    private const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function __construct(private BudgetService $budget, private ValuationService $valuations, private ContractService $contracts, private RateService $rates) {}

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HALF_UP);
    }

    public static function monthName(?string $date): string
    {
        if (! $date) {
            return '';
        }
        $d = Carbon::parse($date);

        return self::MONTHS[$d->month - 1].' de '.$d->year;
    }

    /** Métodos que admite la obra: el diferencial cambiario solo en contratos en bolívares. */
    public function methods(Project $p): array
    {
        return array_keys(array_filter(self::METHODS, fn ($m, $k) => $k !== 'EXCHANGE' || $p->currency_code === 'VES', ARRAY_FILTER_USE_BOTH));
    }

    // --- Consultas --------------------------------------------------------------------------------

    public function overview(Project $p): array
    {
        $list = Escalation::where('project_id', $p->id)->orderBy('number')->get();
        $vals = Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->orderBy('number')->get();
        $sum = fn ($rows) => self::money(BigDecimal::of($rows->sum('variation') ?: 0));

        return [
            'methods' => $this->methods($p),
            'valuations' => $vals->map(fn (Valuation $v) => [
                'id' => $v->id, 'number' => $v->number, 'name' => $this->valuations->title($v), 'period_start' => $v->period_start->toDateString(),
                'period_end' => $v->period_end->toDateString(), 'gross' => $v->gross, 'amortization' => $v->amortization,
                'escalations' => $list->where('valuation_id', $v->id)->mapWithKeys(fn ($e) => [$e->method => $e->id])->all(),
            ])->values()->all(),
            'escalations' => $list->map(fn (Escalation $e) => $this->header($e, $vals->firstWhere('id', $e->valuation_id)))->values()->all(),
            'totals' => [
                'approved' => $sum($list->where('status', 'APPROVED')), 'pending' => $sum($list->where('status', '!=', 'APPROVED')),
                'currency' => $p->currency_code,
            ],
        ];
    }

    public function title(Escalation $e): string
    {
        return "Reconsideración Nº {$e->number}";
    }

    public function header(Escalation $e, ?Valuation $v = null): array
    {
        $v ??= Valuation::find($e->valuation_id);
        $names = DB::table('users')->whereIn('id', array_filter([$e->created_by, $e->submitted_by, $e->approved_by]))->pluck('name', 'id');

        return array_intersect_key($e->toArray(), array_flip(['id', 'number', 'valuation_id', 'method', 'escalation_date', 'base_month', 'current_month',
            'base_rate', 'current_rate', 'status', 'valued', 'amortization', 'gross', 'advance_share', 'variation', 'submitted_at', 'approved_at',
            'return_reason', 'notes', 'created_by', 'submitted_by', 'approved_by']))
            + [
                'name' => $this->title($e), 'methodLabel' => self::METHODS[$e->method],
                'valuation' => $v ? ['id' => $v->id, 'name' => $this->valuations->title($v), 'period_start' => $v->period_start->toDateString(), 'period_end' => $v->period_end->toDateString()] : null,
                'people' => ['createdBy' => $names[$e->created_by] ?? null, 'submittedBy' => $names[$e->submitted_by] ?? null, 'approvedBy' => $names[$e->approved_by] ?? null],
            ];
    }

    public function detail(Project $p, Escalation $e): array
    {
        $lines = EscalationLine::where('escalation_id', $e->id)->orderBy('kind')->orderBy('position')->get();
        $pick = fn (string $kind, array $f) => $lines->where('kind', $kind)->map(fn ($l) => $l->only($f))->values()->all();
        $valued = BigDecimal::of($e->valued);

        return [
            'escalation' => $this->header($e),
            'families' => $pick('FAMILY', ['id', 'family_id', 'code', 'description', 'coefficient', 'base_value', 'current_value', 'amount', 'variation']),
            'inputs' => $pick('INPUT', ['id', 'project_input_id', 'code', 'description', 'unit_code', 'currency_code', 'quantity', 'base_value', 'current_value']),
            'items' => $pick('ITEM', ['id', 'budget_item_id', 'code', 'description', 'unit_code', 'quantity', 'base_value', 'current_value', 'amount', 'variation']),
            'checks' => $e->checks ?? [],
            'summary' => [
                'valued' => $e->valued, 'amortization' => $e->amortization, 'gross' => $e->gross, 'advanceShare' => $e->advance_share, 'variation' => $e->variation,
                'advancePct' => $valued->isZero() ? '0.00' : (string) BigDecimal::of($e->amortization)->multipliedBy(100)->dividedBy($valued, 2, RoundingMode::HALF_UP),
                'variationPct' => $valued->isZero() ? '0.00' : (string) BigDecimal::of($e->variation)->multipliedBy(100)->dividedBy($valued, 2, RoundingMode::HALF_UP),
                'currency' => $p->currency_code,
            ],
        ];
    }

    // --- Cambios ----------------------------------------------------------------------------------

    private function mutate(Project $project, Escalation $escalation, array $statuses, callable $fn, bool $recompute = true): mixed
    {
        return DB::transaction(function () use ($project, $escalation, $statuses, $fn, $recompute) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $e = Escalation::where('project_id', $p->id)->whereKey($escalation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($e->status, $statuses, true)) {
                throw ApiException::conflict('ESCALATION_STATUS', match ($e->status) {
                    'APPROVED' => 'La reconsideración está aprobada: sus montos están congelados.',
                    'SUBMITTED' => 'La reconsideración está enviada para aprobación. Devuélvala a borrador para modificarla.',
                    default => 'La reconsideración está en borrador.',
                });
            }
            $out = $fn($p, $e);
            if ($recompute && $e->exists) {
                $this->recompute($p, $e);
            }

            return $out;
        });
    }

    public function create(Project $project, array $d): Escalation
    {
        return DB::transaction(function () use ($project, $d) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            \App\Models\Closing::assertOpen($p->id);
            $v = Valuation::where('project_id', $p->id)->find($d['valuation_id']);
            if (! $v || $v->status !== 'APPROVED') {
                throw ApiException::unprocessable('VALUATION', 'Elija una valuación aprobada de la obra: solo se reconsidera lo ya valuado.');
            }
            if (! in_array($d['method'], $this->methods($p), true)) {
                throw ApiException::unprocessable('METHOD', 'El diferencial cambiario aplica a contratos en bolívares con insumos en divisas.');
            }
            if ($other = Escalation::where('valuation_id', $v->id)->where('method', $d['method'])->first()) {
                throw ApiException::conflict('ESCALATION_EXISTS', "La {$this->valuations->title($v)} ya tiene la {$this->title($other)} por ".mb_strtolower(self::METHODS[$d['method']]).'.');
            }
            $rate = $d['method'] === 'EXCHANGE' ? ($v->rate ?? $this->rates->rateFor($p->rate_type, $v->period_end->toDateString())?->rate) : null;
            $e = Escalation::create([
                'project_id' => $p->id, 'number' => (Escalation::where('project_id', $p->id)->max('number') ?? 0) + 1, 'valuation_id' => $v->id,
                'method' => $d['method'], 'escalation_date' => $d['escalation_date'] ?? now()->toDateString(), 'notes' => $d['notes'] ?? null, 'status' => 'DRAFT',
                'base_month' => $d['method'] === 'POLYNOMIAL' ? $p->budget_date->copy()->startOfMonth()->toDateString() : null,
                'current_month' => $d['method'] === 'POLYNOMIAL' ? $v->period_end->copy()->startOfMonth()->toDateString() : null,
                'base_rate' => $d['method'] === 'EXCHANGE' ? $p->budget_rate : null, 'current_rate' => $rate,
            ]);
            $this->recompute($p, $e);

            return $e;
        });
    }

    /** Fecha, notas y parámetros del método: meses de los índices o tasas. */
    public function update(Project $p, Escalation $e, array $d): void
    {
        $this->mutate($p, $e, ['DRAFT'], function (Project $p, Escalation $e) use ($d) {
            $keys = ['escalation_date', 'notes', ...match ($e->method) { 'POLYNOMIAL' => ['base_month', 'current_month'], 'EXCHANGE' => ['base_rate', 'current_rate'], default => [] }];
            $data = array_intersect_key($d, array_flip($keys));
            foreach (['base_month', 'current_month'] as $k) {
                if (isset($data[$k])) {
                    $data[$k] = Carbon::parse($data[$k])->startOfMonth()->toDateString();
                }
            }
            $e->update($data);
        });
    }

    /** Precios nuevos de los insumos (método por insumos), en la moneda de cada insumo. */
    public function setPrices(Project $p, Escalation $e, array $prices): void
    {
        $this->mutate($p, $e, ['DRAFT'], function (Project $p, Escalation $e) use ($prices) {
            if ($e->method !== 'INPUTS') {
                throw ApiException::unprocessable('METHOD', 'Los precios de insumos solo se cargan en una reconsideración por variación de precios de insumos.');
            }
            $lines = EscalationLine::where('escalation_id', $e->id)->where('kind', 'INPUT')->get()->keyBy('project_input_id');
            foreach ($prices as $x) {
                $l = $lines[$x['project_input_id']] ?? throw ApiException::unprocessable('INPUT', 'Algún insumo no interviene en lo valuado.');
                $l->update(['current_value' => (string) BigDecimal::of($x['price'])->toScale(4, RoundingMode::HALF_UP)]);
            }
        });
    }

    public function submit(Project $p, Escalation $e): void
    {
        $this->mutate($p, $e, ['DRAFT'], function (Project $p, Escalation $e) {
            $this->assertValid($e);
            $e->update(['status' => 'SUBMITTED', 'submitted_by' => app(RequestContext::class)->userId(), 'submitted_at' => now(), 'return_reason' => null]);
        });
    }

    public function returnToDraft(Project $p, Escalation $e, ?string $reason): void
    {
        $this->mutate($p, $e, ['SUBMITTED'], fn (Project $p, Escalation $e) => $e->update(['status' => 'DRAFT', 'return_reason' => $reason, 'submitted_by' => null, 'submitted_at' => null]), false);
    }

    public function approve(Project $p, Escalation $e): void
    {
        $this->mutate($p, $e, ['SUBMITTED'], function (Project $p, Escalation $e) {
            $me = app(RequestContext::class)->userId();
            if (in_array($me, [$e->created_by, $e->submitted_by], true)) {
                throw ApiException::forbidden('Quien elabora o envía una reconsideración no puede aprobarla. Debe aprobarla otra persona.', 'SELF_APPROVAL');
            }
            $this->recompute($p, $e);
            $this->assertValid($e);
            $e->update(['status' => 'APPROVED', 'approved_by' => $me, 'approved_at' => now()]);
        }, false);
    }

    public function delete(Project $p, Escalation $e): void
    {
        $this->mutate($p, $e, ['DRAFT'], function (Project $p, Escalation $e) {
            EscalationLine::where('escalation_id', $e->id)->delete();
            $e->delete();
        }, false);
    }

    private function assertValid(Escalation $e): void
    {
        $errors = collect($e->checks ?? [])->where('level', 'error');
        if ($errors->isNotEmpty()) {
            throw ApiException::unprocessable('ESCALATION_INCOMPLETE', $errors->pluck('message')->implode(' '), ['checks' => $errors->values()->all()]);
        }
    }

    // --- Cálculo ----------------------------------------------------------------------------------

    /** Recalcula las líneas y los totales con los parámetros actuales (solo en borrador o al aprobar). */
    public function recompute(Project $p, Escalation $e): void
    {
        $v = Valuation::where('project_id', $p->id)->findOrFail($e->valuation_id);
        $vItems = ValuationItem::where('valuation_id', $v->id)->where('amount', '<>', 0)->get();
        $items = BudgetItem::where('project_id', $p->id)->whereIn('id', $vItems->pluck('budget_item_id'))->get()->keyBy('id');
        $numbers = collect($this->contracts->rows($p))->where('row_type', 'ITEM')->pluck('number', 'id');
        $lines = $this->budget->linesByItem($p, $vItems->pluck('budget_item_id')->all());
        $ctx = (object) ['p' => $p, 'e' => $e, 'v' => $v, 'vItems' => $vItems, 'items' => $items, 'numbers' => $numbers, 'lines' => $lines, 'checks' => []];

        $gross = match ($e->method) {
            'POLYNOMIAL' => $this->polynomial($ctx),
            'INPUTS' => $this->byInputs($ctx),
            'EXCHANGE' => $this->byExchange($ctx),
        };
        $valued = BigDecimal::of($v->gross);
        $share = $valued->isZero() ? BigDecimal::zero() : $gross->multipliedBy($v->amortization)->dividedBy($valued, 2, RoundingMode::HALF_UP);
        $e->update([
            'valued' => $v->gross, 'amortization' => $v->amortization, 'gross' => self::money($gross), 'advance_share' => self::money($share),
            'variation' => self::money($gross->minus($share)), 'checks' => $ctx->checks,
        ]);
    }

    /** Partidas valuadas sin análisis de precio: no se ajustan. */
    private function noApu(object $c, array $ids): void
    {
        if ($ids) {
            $c->checks[] = ['code' => 'NO_APU', 'level' => 'warning', 'message' => 'Hay partidas sin análisis de precio: su parte no se ajusta.',
                'items' => array_map(fn ($id) => trim(($c->numbers[$id] ?? '').' '.mb_strimwidth($c->items[$id]->description, 0, 70, '…')), $ids)];
        }
    }

    /**
     * Costo directo por unidad de una partida repartido entre sus insumos: materiales por su total; equipos y mano de obra
     * reparten su costo por unidad (con prestaciones y bonos) en proporción al total diario de cada línea.
     *
     * @return array{0: BigDecimal, 1: array<string, BigDecimal>}  costo directo, parte por insumo de la obra
     */
    private function costByInput(array $apu): array
    {
        $parts = [];
        $add = function (string $id, BigDecimal $v) use (&$parts) {
            $parts[$id] = ($parts[$id] ?? BigDecimal::zero())->plus($v);
        };
        foreach ($apu['materials'] as $m) {
            $add($m['inputId'], BigDecimal::of($m['total']));
        }
        foreach (['equipment' => 'equipmentUnit', 'labor' => 'laborUnit'] as $group => $unitKey) {
            $sum = array_reduce($apu[$group], fn ($s, $l) => $s->plus($l['total']), BigDecimal::zero());
            if ($sum->isZero()) {
                continue;
            }
            foreach ($apu[$group] as $l) {
                $add($l['inputId'], BigDecimal::of($apu[$unitKey])->multipliedBy($l['total'])->dividedBy($sum, 12, RoundingMode::HALF_UP));
            }
        }

        return [array_reduce($parts, fn ($s, $x) => $s->plus($x), BigDecimal::zero()), $parts];
    }

    private function polynomial(object $c): BigDecimal
    {
        $inputs = ProjectInput::where('project_id', $c->p->id)->get()->keyBy('id');
        $byFamily = [];   // family_id|'' => monto valuado atribuido
        $noApu = [];
        $noFamily = [];
        foreach ($c->vItems as $vi) {
            $item = $c->items[$vi->budget_item_id];
            $l = $c->lines->get($item->id, collect());
            $apu = $l->isEmpty() ? null : $this->budget->apu($c->p, $item, $l);
            [$direct, $parts] = $apu ? $this->costByInput($apu) : [BigDecimal::zero(), []];
            if ($direct->isZero()) {
                $noApu[] = $item->id;
                $byFamily['-'] = ($byFamily['-'] ?? BigDecimal::zero())->plus($vi->amount);

                continue;
            }
            foreach ($parts as $inputId => $part) {
                $fam = $inputs[$inputId]?->family_id ?? '';
                if ($fam === '') {
                    $noFamily[$inputId] = $inputs[$inputId]->code;
                }
                $byFamily[$fam] = ($byFamily[$fam] ?? BigDecimal::zero())->plus(BigDecimal::of($vi->amount)->multipliedBy($part)->dividedBy($direct, 10, RoundingMode::HALF_UP));
            }
        }

        $families = InputFamily::whereIn('id', array_filter(array_keys($byFamily), fn ($k) => ! in_array($k, ['', '-'], true)))->get()->keyBy('id');
        $base = Carbon::parse($c->e->base_month);
        $cur = Carbon::parse($c->e->current_month);
        $index = fn (Carbon $m) => FamilyIndex::whereIn('family_id', $families->keys())->where('year', $m->year)->where('month', $m->month)->pluck('value', 'family_id');
        [$i0, $i1] = [$index($base), $index($cur)];

        EscalationLine::where('escalation_id', $c->e->id)->delete();
        $valued = BigDecimal::of($c->v->gross);
        $gross = BigDecimal::zero();
        $missing = [];
        $pos = 0;
        $ordered = $families->sortBy(fn ($f) => [array_search($f->input_type, ['MATERIAL', 'EQUIPMENT', 'LABOR']), $f->code]);
        foreach ([...$ordered->keys()->all(), '', '-'] as $key) {
            if (! isset($byFamily[$key])) {
                continue;
            }
            $amount = $byFamily[$key]->toScale(4, RoundingMode::HALF_UP);
            $f = $families->get($key);
            $a = $f ? ($i0[$key] ?? null) : null;
            $b = $f ? ($i1[$key] ?? null) : null;
            $var = BigDecimal::zero();
            if ($f && ($a === null || $b === null || BigDecimal::of($a)->isZero())) {
                $missing[] = "{$f->code} {$f->name}".($a === null ? ' ('.self::monthName($c->e->base_month).')' : '').($b === null ? ' ('.self::monthName($c->e->current_month).')' : '');
            } elseif ($f) {
                $var = $byFamily[$key]->multipliedBy(BigDecimal::of($b)->dividedBy($a, 10, RoundingMode::HALF_UP)->minus(1))->toScale(2, RoundingMode::HALF_UP);
            }
            $gross = $gross->plus($var);
            EscalationLine::create([
                'project_id' => $c->p->id, 'escalation_id' => $c->e->id, 'kind' => 'FAMILY', 'position' => ++$pos, 'family_id' => $f?->id,
                'code' => $f?->code, 'description' => $f?->name ?? ($key === '' ? 'Insumos sin familia (no se ajustan)' : 'Partidas sin análisis de precio (no se ajustan)'),
                'coefficient' => $valued->isZero() ? '0' : (string) $byFamily[$key]->dividedBy($valued, 10, RoundingMode::HALF_UP),
                'base_value' => $a, 'current_value' => $b, 'amount' => (string) $amount, 'variation' => (string) $var,
            ]);
        }
        if ($missing) {
            $c->checks[] = ['code' => 'MISSING_INDEX', 'level' => 'error', 'message' => 'Faltan índices: cárguelos en Base de precios → Familias e índices.', 'items' => $missing];
        }
        if ($noFamily) {
            $c->checks[] = ['code' => 'NO_FAMILY', 'level' => 'warning', 'message' => 'Hay insumos sin familia: su parte no se ajusta. Asígneles familia en los insumos de la obra.', 'items' => array_values($noFamily)];
        }
        $this->noApu($c, $noApu);

        return $gross;
    }

    /**
     * Variación de cada partida valuada al recalcular su análisis con otros precios o con otra tasa:
     * valuado × (precio recalculado ÷ precio base − 1). El precio de contrato se mantiene como base del cociente.
     *
     * @param  callable(BudgetItem, Collection): array{0: string, 1: string}  $prices  [precio unitario base, precio unitario nuevo]
     */
    private function itemLines(object $c, callable $prices, int $pos = 0): BigDecimal
    {
        $gross = BigDecimal::zero();
        $noApu = [];
        foreach ($c->vItems as $vi) {
            $item = $c->items[$vi->budget_item_id];
            $l = $c->lines->get($item->id, collect());
            [$old, $new] = $l->isEmpty() ? ['0', '0'] : $prices($item, $l);
            $contract = BigDecimal::of($vi->unit_price);
            if (BigDecimal::of($old)->isZero()) {
                $noApu[] = $item->id;
                $now = $contract;
            } else {
                $now = $contract->multipliedBy($new)->dividedBy($old, 4, RoundingMode::HALF_UP);
            }
            $var = BigDecimal::of($vi->quantity)->multipliedBy($now->minus($contract))->toScale(2, RoundingMode::HALF_UP);
            $gross = $gross->plus($var);
            EscalationLine::create([
                'project_id' => $c->p->id, 'escalation_id' => $c->e->id, 'kind' => 'ITEM', 'position' => ++$pos, 'budget_item_id' => $item->id,
                'code' => (string) ($c->numbers[$item->id] ?? ''), 'description' => $item->description, 'unit_code' => $item->unit_code,
                'quantity' => $vi->quantity, 'base_value' => (string) $contract, 'current_value' => (string) $now, 'amount' => $vi->amount, 'variation' => (string) $var,
            ]);
        }
        $this->noApu($c, $noApu);

        return $gross;
    }

    private function byInputs(object $c): BigDecimal
    {
        // Insumos que intervienen en lo valuado; se conservan los precios nuevos ya cargados.
        $kept = EscalationLine::where('escalation_id', $c->e->id)->where('kind', 'INPUT')->pluck('current_value', 'project_input_id');
        EscalationLine::where('escalation_id', $c->e->id)->delete();
        $consumed = [];
        foreach ($c->vItems as $vi) {
            $item = $c->items[$vi->budget_item_id];
            $yield = BigDecimal::of($item->yield ?: 1);
            foreach ($c->lines->get($item->id, collect()) as $l) {
                $in = $l->input;
                $q = BigDecimal::of($vi->quantity)->multipliedBy($l->quantity);
                $q = $in->input_type === 'MATERIAL'
                    ? $q->multipliedBy(BigDecimal::of($l->waste_pct ?? $in->waste_pct)->dividedBy(100, 8, RoundingMode::HALF_UP)->plus(1))
                    : ($yield->isZero() ? $q : $q->dividedBy($yield, 8, RoundingMode::HALF_UP));
                $consumed[$in->id] = ($consumed[$in->id] ?? BigDecimal::zero())->plus($q);
            }
        }
        $inputs = ProjectInput::whereIn('id', array_keys($consumed))->get()
            ->sortBy(fn ($i) => [array_search($i->input_type, ['MATERIAL', 'EQUIPMENT', 'LABOR']), $i->code]);
        $book = Input::whereIn('id', $inputs->pluck('source_input_id')->filter())->get()->keyBy('id');
        $newPrice = [];
        $pos = 0;
        foreach ($inputs as $in) {
            $src = $book[$in->source_input_id] ?? null;
            // Precio nuevo por omisión: el actual de la base de precios, si está en la misma moneda.
            $price = $kept[$in->id] ?? ($src && $src->currency_code === $in->currency_code ? $src->price : $in->price);
            $newPrice[$in->id] = (string) $price;
            EscalationLine::create([
                'project_id' => $c->p->id, 'escalation_id' => $c->e->id, 'kind' => 'INPUT', 'position' => ++$pos, 'project_input_id' => $in->id,
                'code' => $in->code, 'description' => $in->description, 'unit_code' => $in->unit_code, 'currency_code' => $in->currency_code,
                'quantity' => (string) $consumed[$in->id]->toScale(4, RoundingMode::HALF_UP), 'base_value' => $in->price, 'current_value' => $price,
            ]);
        }

        return $this->itemLines($c, function (BudgetItem $item, Collection $lines) use ($c, $newPrice) {
            $repriced = $lines->map(function ($l) use ($newPrice) {
                $copy = clone $l;
                $in = clone $l->input;
                $in->price = $newPrice[$in->id] ?? $in->price;

                return $copy->setRelation('input', $in);
            });

            return [$this->budget->apu($c->p, $item, $lines)['unitPrice'], $this->budget->apu($c->p, $item, $repriced)['unitPrice']];
        });
    }

    private function byExchange(object $c): BigDecimal
    {
        EscalationLine::where('escalation_id', $c->e->id)->delete();
        if (! $c->e->base_rate || ! $c->e->current_rate) {
            $c->checks[] = ['code' => 'RATE_MISSING', 'level' => 'error', 'message' => 'Indique la tasa del presupuesto y la de la ejecución.', 'items' => []];

            return BigDecimal::zero();
        }
        $at = function (string $rate) use ($c) {
            $p = clone $c->p;
            $p->budget_rate = $rate;

            return $p;
        };
        [$p0, $p1] = [$at($c->e->base_rate), $at($c->e->current_rate)];
        $foreign = ProjectInput::where('project_id', $c->p->id)->where('currency_code', '<>', $c->p->currency_code)->exists();
        if (! $foreign) {
            $c->checks[] = ['code' => 'NO_FOREIGN', 'level' => 'warning', 'message' => 'Ningún insumo de la obra tiene precio en divisas: la tasa no altera los precios.', 'items' => []];
        }

        return $this->itemLines($c, fn (BudgetItem $item, Collection $lines) => [
            $this->budget->apu($p0, $item, $lines)['unitPrice'], $this->budget->apu($p1, $item, $lines)['unitPrice'],
        ]);
    }
}
