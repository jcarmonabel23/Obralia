<?php

namespace App\Services\Projects;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\BudgetItemInput;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Services\Apu\ApuCalculator;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Presupuesto de una obra.
 *
 * Todo cambio pasa por mutate(): bloquea la obra, verifica que el presupuesto no esté protegido y deja
 * los totales recalculados en la misma transacción. Los montos se expresan en la moneda del contrato y se
 * convierten con la tasa congelada en la obra (budget_rate), nunca con la del día.
 */
final class BudgetService
{
    private const PCTS = ['social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct'];

    public function __construct(private ApuCalculator $calc) {}

    // --- Transacción y protección -----------------------------------------------------------------

    /**
     * @template T
     *
     * @param  callable(Project): T  $fn
     * @return T
     */
    public function mutate(Project $project, callable $fn): mixed
    {
        return DB::transaction(function () use ($project, $fn) {
            $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);
            $result = $fn($locked);
            $this->updateTotals($locked);

            return $result;
        });
    }

    public function assertEditable(Project $p): void
    {
        if ($p->is_protected) {
            throw ApiException::conflict('BUDGET_PROTECTED', 'El presupuesto está protegido. Desprotéjalo para modificarlo.');
        }
    }

    public function setProtected(Project $project, bool $on): void
    {
        DB::transaction(function () use ($project, $on) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (! $on && \App\Models\Valuation::where('project_id', $p->id)->exists()) {
                throw ApiException::conflict('HAS_VALUATIONS', 'La obra tiene valuaciones: su presupuesto ya no se desprotege. Los cambios de cantidades se hacen con aumentos y disminuciones.');
            }
            if (! $on && \App\Models\ChangeOrder::where('project_id', $p->id)->exists()) {
                throw ApiException::conflict('HAS_CHANGE_ORDERS', 'La obra tiene actas de modificación: su presupuesto ya no se desprotege.');
            }
            $p->update(['is_protected' => $on, 'protected_at' => $on ? now() : null, 'protected_by' => $on ? app(RequestContext::class)->userId() : null]);
        });
    }

    // --- Cálculo ----------------------------------------------------------------------------------

    /** Lleva un monto a la moneda del contrato con la tasa congelada. */
    public function toContract(Project $p, string $amount, string $from): BigDecimal
    {
        if ($from === $p->currency_code) {
            return BigDecimal::of($amount);
        }
        if ($p->budget_rate === null) {
            throw ApiException::unprocessable('RATE_MISSING', 'La obra usa precios en otra moneda y no tiene tasa de cambio. Actualice la tasa del presupuesto.');
        }
        $rate = BigDecimal::of($p->budget_rate);

        return $from === 'USD' ? BigDecimal::of($amount)->multipliedBy($rate)->toScale(6, RoundingMode::HALF_UP)
            : BigDecimal::of($amount)->dividedBy($rate, 6, RoundingMode::HALF_UP);
    }

    /**
     * APU de una partida con los parámetros de la obra (o los propios de la partida).
     *
     * @param  Collection<int, BudgetItemInput>|null  $lines  con su insumo cargado
     * @param  array<string, string>  $overrides  porcentajes o 'yield' para simular
     */
    public function apu(Project $p, BudgetItem $item, ?Collection $lines = null, array $overrides = []): array
    {
        $lines ??= $item->lines()->with('input')->get();
        $data = ['yield' => $overrides['yield'] ?? (string) $item->yield, 'materials' => [], 'equipment' => [], 'labor' => []];
        foreach ($lines as $l) {
            $in = $l->input;
            $base = [
                'inputId' => $in->id, 'code' => $in->code, 'description' => $in->description, 'unit' => $in->unit_code,
                'quantity' => (string) $l->quantity, 'price' => (string) $this->toContract($p, (string) $in->price, $in->currency_code),
                'originalPrice' => (string) $in->price, 'originalCurrency' => $in->currency_code,
            ];
            match ($in->input_type) {
                'MATERIAL' => $data['materials'][] = $base + ['waste_pct' => (string) ($l->waste_pct ?? $in->waste_pct)],
                'EQUIPMENT' => $data['equipment'][] = $base + ['depreciation' => (string) ($l->depreciation ?? $in->depreciation)],
                'LABOR' => $data['labor'][] = $base,
            };
        }
        $params = [
            'hours_per_day' => $p->hours_per_day, 'round_intermediate' => $p->round_intermediate, 'unit_price_decimals' => $p->unit_price_decimals,
            // Los bonos solo intervienen si hay mano de obra (evita exigir tasa cuando no hace falta).
            'bonuses' => $data['labor'] ? array_map(fn ($b) => [
                'name' => $b['name'],
                'amount' => (string) $this->toContract($p, (string) $b['amount'], $b['currency']),
                'salary_limit' => ($b['salary_limit'] ?? null) === null ? null : (string) $this->toContract($p, (string) $b['salary_limit'], $b['currency']),
            ], $p->bonuses ?? []) : [],
        ];
        foreach (self::PCTS as $k) {
            $params[$k] = (string) ($overrides[$k] ?? $item->{$k} ?? $p->{$k});
        }

        return $this->calc->calculate($data, $params) + [
            'currency' => $p->currency_code, 'rateType' => $p->rate_type, 'rate' => $p->budget_rate, 'rateDate' => $p->budget_rate_date?->toDateString(),
            'assumedPrice' => $item->assumed_price,
        ];
    }

    /** Recalcula los precios de las partidas indicadas (o de todas). Devuelve cuántas cambiaron. */
    public function recalculate(Project $p, ?array $itemIds = null): int
    {
        $items = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')
            ->when($itemIds !== null, fn ($q) => $q->whereIn('id', $itemIds))->get();
        $lines = $this->linesByItem($p, $itemIds);

        $changed = 0;
        foreach ($items as $it) {
            $a = $this->apu($p, $it, $lines->get($it->id, collect()));
            $price = $it->assumed_price ?? $a['unitPrice'];
            $it->fill([
                'materials_unit' => $a['materialsUnit'], 'equipment_unit' => $a['equipmentUnit'], 'labor_unit' => $a['laborUnit'],
                'direct_cost' => $a['directCost'], 'calculated_price' => $a['unitPrice'], 'unit_price' => $price,
                'utility_unit' => $it->assumed_price === null ? $a['utility'] : $this->utilityShare($price, $a['utilityPct'], $a['financingPct']),
                'total' => (string) BigDecimal::of($it->quantity)->multipliedBy($price)->toScale(2, RoundingMode::HALF_UP),
            ]);
            if ($it->isDirty()) {
                $it->save();
                $changed++;
            }
        }

        return $changed;
    }

    /** Líneas de APU con su insumo, agrupadas por partida (una sola consulta por tabla). */
    public function linesByItem(Project $p, ?array $itemIds = null): Collection
    {
        $inputs = ProjectInput::where('project_id', $p->id)->get()->keyBy('id');

        return BudgetItemInput::where('project_id', $p->id)
            ->when($itemIds !== null, fn ($q) => $q->whereIn('budget_item_id', $itemIds))->orderBy('order_list')->get()
            ->each(fn ($l) => $l->setRelation('input', $inputs->get($l->project_input_id)))->groupBy('budget_item_id');
    }

    /** Parte de utilidad contenida en un precio asumido. */
    private function utilityShare(string $price, string $utilityPct, string $financingPct): string
    {
        $u = BigDecimal::of($utilityPct)->dividedBy(100, 12, RoundingMode::HALF_UP);
        $f = BigDecimal::of($financingPct)->dividedBy(100, 12, RoundingMode::HALF_UP);

        return (string) BigDecimal::of($price)->multipliedBy($u)->dividedBy($u->plus(1)->multipliedBy($f->plus(1)), 4, RoundingMode::HALF_UP);
    }

    public function updateTotals(Project $p): void
    {
        $r = DB::table('budget_items')->where('project_id', $p->id)->where('row_type', 'ITEM')->where('origin', '<>', 'EXTRA')
            ->selectRaw('coalesce(sum(total),0)::text as subtotal, coalesce(sum(quantity * utility_unit),0)::text as utility')->first();
        $sub = BigDecimal::of($r->subtotal);
        $base = $p->vat_application === 'UTILITY' ? BigDecimal::of($r->utility) : $sub;
        $vat = $base->multipliedBy($p->vat_pct)->dividedBy(100, 2, RoundingMode::HALF_UP);
        $p->update(['subtotal' => (string) $sub, 'vat_amount' => (string) $vat, 'total' => (string) $sub->plus($vat)]);
    }

    // --- Renglones --------------------------------------------------------------------------------

    /** Abre un lugar antes del renglón indicado (o al final) y devuelve la posición libre. */
    public function openSlot(Project $p, ?string $beforeId, int $count = 1): int
    {
        if ($beforeId === null) {
            return (int) BudgetItem::where('project_id', $p->id)->max('position') + 1;
        }
        $pos = BudgetItem::where('project_id', $p->id)->whereKey($beforeId)->value('position');
        if ($pos === null) {
            throw $this->badPosition();
        }
        DB::update('UPDATE budget_items SET position = position + ? WHERE project_id = ? AND position >= ?', [$count, $p->id, $pos]);

        return $pos;
    }

    private function badPosition(): ApiException
    {
        return ApiException::unprocessable('INVALID_POSITION', 'El renglón de referencia ya no existe en este presupuesto.');
    }

    /** @param list<string> $ids todos los renglones en su nuevo orden */
    private function applyOrder(Project $p, array $ids): void
    {
        if (! $ids) {
            return;
        }
        DB::update(
            'UPDATE budget_items b SET position = v.ord FROM unnest(?::uuid[]) WITH ORDINALITY AS v(id, ord) WHERE b.id = v.id AND b.project_id = ? AND b.position <> v.ord',
            ['{'.implode(',', $ids).'}', $p->id]
        );
    }

    /** Deja las posiciones consecutivas (tras eliminar renglones). */
    public function compact(Project $p): void
    {
        $this->applyOrder($p, BudgetItem::where('project_id', $p->id)->orderBy('position')->pluck('id')->all());
    }

    /** Mueve un renglón antes de otro (o al final). Un capítulo se mueve con todas sus partidas. */
    public function move(Project $p, BudgetItem $item, ?string $beforeId): void
    {
        $rows = BudgetItem::where('project_id', $p->id)->orderBy('position')->get(['id', 'row_type'])->values();
        $start = $rows->search(fn ($r) => $r->id === $item->id);
        $len = 1;
        if (! $item->isItem()) {
            while (isset($rows[$start + $len]) && $rows[$start + $len]->row_type === 'ITEM') {
                $len++;
            }
        }
        $ids = $rows->pluck('id')->all();
        $block = array_splice($ids, $start, $len);
        if (in_array($beforeId, $block, true)) {
            return;
        }
        $at = $beforeId === null ? count($ids) : array_search($beforeId, $ids, true);
        if ($at === false) {
            throw $this->badPosition();
        }
        array_splice($ids, $at, 0, $block);
        $this->applyOrder($p, $ids);
    }

    /** Ordena las partidas por código COVENIN dentro de cada capítulo; las que no tienen código van al final. */
    public function sortByCovenin(Project $p): void
    {
        $ids = [];
        $bucket = [];
        $key = fn ($r) => [$r->covenin_code ? 0 : 1, (string) $r->covenin_code, (string) $r->code, $r->position];
        $flush = function () use (&$ids, &$bucket, $key) {
            usort($bucket, fn ($a, $b) => $key($a) <=> $key($b));
            foreach ($bucket as $r) {
                $ids[] = $r->id;
            }
            $bucket = [];
        };
        foreach (BudgetItem::where('project_id', $p->id)->orderBy('position')->get(['id', 'row_type', 'covenin_code', 'code', 'position']) as $r) {
            if ($r->isItem()) {
                $bucket[] = $r;
            } else {
                $flush();
                $ids[] = $r->id;
            }
        }
        $flush();
        $this->applyOrder($p, $ids);
    }

    // --- Insumos y partidas desde la base de precios ----------------------------------------------

    /** Trae un insumo de la base de precios a la obra; si ya está, conserva el precio de la obra. */
    public function adoptInput(Project $p, Input $in): ProjectInput
    {
        $bySource = ProjectInput::where('project_id', $p->id)->where('source_input_id', $in->id)->orderBy('code')->first();
        if ($bySource) {
            return $bySource;
        }
        $same = fn (string $code) => ProjectInput::where('project_id', $p->id)->where('input_type', $in->input_type)->where('code', $code)->first();
        $code = $in->code;
        for ($n = 2; $found = $same($code); $n++) {
            if (mb_strtoupper(trim($found->description)) === mb_strtoupper(trim($in->description)) && $found->unit_code === $in->unit_code) {
                return $found;
            }
            // Mismo código con otro significado (otra base de precios): se distingue con un sufijo.
            $code = mb_substr($in->code, 0, 30 - strlen("-{$n}"))."-{$n}";
        }

        return ProjectInput::create([
            'project_id' => $p->id, 'source_input_id' => $in->id, 'input_type' => $in->input_type, 'code' => $code,
            'description' => $in->description, 'unit_code' => $in->unit_code, 'family_id' => $in->family_id, 'price' => $in->price,
            'currency_code' => $in->currency_code, 'waste_pct' => $in->waste_pct, 'depreciation' => $in->depreciation,
        ]);
    }

    /** Copia una partida modelo (con su APU) al presupuesto. */
    public function addFromTemplate(Project $p, ItemTemplate $tpl, string $quantity, int $position): BudgetItem
    {
        $item = BudgetItem::create([
            'project_id' => $p->id, 'row_type' => 'ITEM', 'position' => $position, 'code' => $tpl->code, 'covenin_code' => $tpl->covenin_code,
            'description' => $tpl->description, 'unit_code' => $tpl->unit_code, 'quantity' => $quantity, 'yield' => $tpl->yield,
            'source_template_id' => $tpl->id, 'notes' => $tpl->notes,
        ]);
        $lines = [];
        foreach ($tpl->lines()->with('input')->get() as $l) {
            $pi = $this->adoptInput($p, $l->input);
            // Dos insumos de la base pueden coincidir en uno solo de la obra: se suman.
            if (isset($lines[$pi->id])) {
                $lines[$pi->id]['quantity'] = (string) BigDecimal::of($lines[$pi->id]['quantity'])->plus($l->quantity);

                continue;
            }
            $lines[$pi->id] = ['quantity' => (string) $l->quantity, 'waste_pct' => $l->waste_pct, 'depreciation' => $l->depreciation];
        }
        $this->writeLines($item, $lines);

        return $item;
    }

    /** @param array<string, array{quantity: mixed, waste_pct?: mixed, depreciation?: mixed}> $lines por insumo de la obra */
    public function writeLines(BudgetItem $item, array $lines): void
    {
        BudgetItemInput::where('budget_item_id', $item->id)->delete();
        $n = 0;
        foreach ($lines as $inputId => $l) {
            BudgetItemInput::create([
                'project_id' => $item->project_id, 'budget_item_id' => $item->id, 'project_input_id' => $inputId, 'quantity' => $l['quantity'],
                'waste_pct' => $l['waste_pct'] ?? null, 'depreciation' => $l['depreciation'] ?? null, 'order_list' => ++$n,
            ]);
        }
    }

    /** Actualiza los insumos de la obra con los precios vigentes de la base de donde se copiaron. */
    public function refreshPrices(Project $p): int
    {
        $rows = ProjectInput::where('project_id', $p->id)->whereNotNull('source_input_id')->get();
        $sources = Input::whereIn('id', $rows->pluck('source_input_id'))->get()->keyBy('id');
        $n = 0;
        foreach ($rows as $r) {
            if (! $src = $sources->get($r->source_input_id)) {
                continue;
            }
            $r->fill(['price' => $src->price, 'currency_code' => $src->currency_code]);
            if ($r->isDirty()) {
                $r->save();
                $n++;
            }
        }

        return $n;
    }

    // --- Recálculo inverso ------------------------------------------------------------------------

    /**
     * Ajusta la utilidad o el rendimiento para llegar a un precio unitario dado.
     *
     * @return array{field: string, value: string, before: string, achieved: string, apu: array}
     */
    public function solveForPrice(Project $p, BudgetItem $item, string $target, string $method): array
    {
        $a = $this->apu($p, $item);
        $one = fn (string $pct) => BigDecimal::of($pct)->dividedBy(100, 12, RoundingMode::HALF_UP)->plus(1);
        $goal = BigDecimal::of($target);
        $direct = BigDecimal::of($a['directCost']);
        if ($direct->isZero()) {
            throw ApiException::unprocessable('NO_APU', 'La partida no tiene costo directo que ajustar. Use un precio asumido.');
        }

        if ($method === 'UTILITY') {
            $field = 'utility_pct';
            $before = $a['utilityPct'];
            // Con la administración ya redondeada, como la suma el APU: así el precio sale exacto.
            $base = $direct->plus($a['admin'])->multipliedBy($one($a['financingPct']));
            $value = $goal->dividedBy($base, 12, RoundingMode::HALF_UP)->minus(1)->multipliedBy(100)->toScale(6, RoundingMode::HALF_UP);
            if ($value->isNegative()) {
                throw ApiException::unprocessable('TARGET_TOO_LOW', 'Con ese precio la utilidad sería negativa ('.$value->toScale(2, RoundingMode::HALF_UP).' %). Ajuste el rendimiento o los insumos.');
            }
            if ($value->isGreaterThan(1000)) {
                throw ApiException::unprocessable('TARGET_TOO_HIGH', 'Ese precio exigiría una utilidad mayor a 1.000 %.');
            }
        } else {
            $field = 'yield';
            $before = $a['yield'];
            $factor = $one($a['adminPct'])->multipliedBy($one($a['utilityPct']))->multipliedBy($one($a['financingPct']));
            $perDay = BigDecimal::of($a['equipmentDay'])->plus($a['laborDay']);
            $available = $goal->dividedBy($factor, 12, RoundingMode::HALF_UP)->minus($a['materialsUnit']);
            if ($perDay->isZero()) {
                throw ApiException::unprocessable('NO_DAILY_COST', 'La partida no tiene equipos ni mano de obra: el rendimiento no cambia su precio.');
            }
            if ($available->isLessThanOrEqualTo(0)) {
                throw ApiException::unprocessable('TARGET_TOO_LOW', 'Solo los materiales ya superan ese precio: ningún rendimiento lo alcanza.');
            }
            $value = $perDay->dividedBy($available, 6, RoundingMode::HALF_UP);
            if ($value->isLessThanOrEqualTo(0) || $value->isGreaterThan('99999999')) {
                throw ApiException::unprocessable('TARGET_UNREACHABLE', 'El rendimiento necesario está fuera de rango.');
            }
        }
        $sim = $this->apu($p, $item, null, [$field => (string) $value]);

        return ['field' => $field, 'value' => (string) $value, 'before' => $before, 'achieved' => $sim['unitPrice'], 'apu' => $sim];
    }

    // --- Consultas --------------------------------------------------------------------------------

    /** Presupuesto completo: renglones numerados, capítulos con subtotal y totales. */
    public function budget(Project $p): array
    {
        $rows = BudgetItem::where('project_id', $p->id)->original()->orderBy('position')->get();
        $counts = DB::table('budget_item_inputs')->where('project_id', $p->id)->groupBy('budget_item_id')
            ->selectRaw('budget_item_id, count(*) as n')->pluck('n', 'budget_item_id');
        $chapters = [];
        $cur = null;
        $num = 0;
        $chap = 0;
        $out = [];
        $warn = ['noApu' => 0, 'zeroPrice' => 0, 'zeroQuantity' => 0, 'assumed' => 0];
        foreach ($rows as $r) {
            $row = $r->toArray();
            if (! $r->isItem()) {
                $cur = count($chapters);
                $chapters[] = ['id' => $r->id, 'number' => (string) ++$chap, 'name' => $r->description, 'items' => 0, 'total' => BigDecimal::zero()];
                $out[] = $row + ['number' => (string) $chap, 'lines_count' => 0, 'chapter_id' => $r->id];

                continue;
            }
            if ($cur === null) {
                $cur = 0;
                $chapters[] = ['id' => null, 'number' => '', 'name' => 'Sin capítulo', 'items' => 0, 'total' => BigDecimal::zero()];
            }
            $chapters[$cur]['items']++;
            $chapters[$cur]['total'] = $chapters[$cur]['total']->plus($r->total);
            $n = (int) ($counts[$r->id] ?? 0);
            $out[] = $row + ['number' => (string) ++$num, 'lines_count' => $n, 'chapter_id' => $chapters[$cur]['id']];
            $warn['noApu'] += $n === 0 && $r->assumed_price === null ? 1 : 0;
            $warn['zeroPrice'] += $n > 0 && BigDecimal::of($r->unit_price)->isZero() ? 1 : 0;
            $warn['zeroQuantity'] += BigDecimal::of($r->quantity)->isZero() ? 1 : 0;
            $warn['assumed'] += $r->assumed_price !== null ? 1 : 0;
        }
        $sub = BigDecimal::of($p->subtotal);
        $chapters = array_map(fn ($c) => [
            'total' => (string) $c['total']->toScale(2, RoundingMode::HALF_UP), 'pct' => $this->pct($c['total'], $sub),
        ] + $c, $chapters);

        return [
            'items' => $out, 'chapters' => $chapters, 'warnings' => $warn, 'itemsCount' => $num, 'costs' => $this->costSummary($p),
            'totals' => [
                'subtotal' => $p->subtotal, 'vatPct' => $p->vat_pct, 'vatApplication' => $p->vat_application, 'vat' => $p->vat_amount,
                'total' => $p->total, 'equivalent' => $this->equivalent($p),
            ],
        ];
    }

    private function pct(BigDecimal $part, BigDecimal $whole): string
    {
        return $whole->isZero() ? '0.00' : (string) $part->multipliedBy(100)->dividedBy($whole, 2, RoundingMode::HALF_UP);
    }

    /** Totales en la otra moneda con la tasa congelada. */
    public function equivalent(Project $p): ?array
    {
        if ($p->budget_rate === null) {
            return null;
        }
        $to = $p->currency_code === 'USD' ? 'VES' : 'USD';
        $conv = fn (string $v) => (string) ($to === 'VES' ? BigDecimal::of($v)->multipliedBy($p->budget_rate)->toScale(2, RoundingMode::HALF_UP)
            : BigDecimal::of($v)->dividedBy($p->budget_rate, 2, RoundingMode::HALF_UP));

        return [
            'currency' => $to, 'subtotal' => $conv($p->subtotal), 'vat' => $conv($p->vat_amount), 'total' => $conv($p->total),
            'rate' => $p->budget_rate, 'rateType' => $p->rate_type, 'rateDate' => $p->budget_rate_date?->toDateString(),
        ];
    }

    /** Composición del presupuesto según los APU (las partidas con precio asumido no se descomponen). */
    private function costSummary(Project $p): array
    {
        $sum = fn (string $expr, string $cond) => "round(coalesce(sum({$expr}) filter (where assumed_price is {$cond}), 0), 2)::text";

        return (array) DB::table('budget_items')->where('project_id', $p->id)->where('row_type', 'ITEM')->where('origin', '<>', 'EXTRA')->selectRaw(implode(', ', [
            $sum('quantity * materials_unit', 'null').' as materials',
            $sum('quantity * equipment_unit', 'null').' as equipment',
            $sum('quantity * labor_unit', 'null').' as labor',
            $sum('quantity * (unit_price - direct_cost)', 'null').' as indirect',
            $sum('total', 'not null').' as assumed',
        ]))->first();
    }

    /**
     * Explosión de insumos: cuánto se necesita de cada insumo para ejecutar toda la obra.
     * Materiales en su unidad (con desperdicio); equipos y mano de obra en días (cantidad ÷ rendimiento).
     * La mano de obra va a salario base, sin prestaciones ni bonos.
     */
    public function explosion(Project $p): array
    {
        $waste = '(1 + coalesce(l.waste_pct, i.waste_pct) / 100)';
        $rows = DB::table('project_inputs as i')
            ->leftJoin('budget_item_inputs as l', 'l.project_input_id', '=', 'i.id')
            ->leftJoin('budget_items as b', 'b.id', '=', 'l.budget_item_id')
            ->leftJoin('input_families as f', 'f.id', '=', 'i.family_id')
            ->where('i.project_id', $p->id)->where(fn ($q) => $q->whereNull('b.origin')->orWhere('b.origin', '<>', 'EXTRA'))->groupBy('i.id', 'f.name')
            ->orderByRaw("array_position(array['MATERIAL','EQUIPMENT','LABOR'], i.input_type::text), i.code")
            ->selectRaw("i.id, i.input_type, i.code, i.description, i.unit_code, i.price::text as price, i.currency_code, i.waste_pct::text as waste_pct,
                i.depreciation::text as depreciation, i.source_input_id, f.name as family_name, count(l.id) as uses,
                coalesce(sum(b.quantity * l.quantity * case when i.input_type = 'MATERIAL' then {$waste} else 1 / b.yield end), 0)::text as qty,
                coalesce(sum(b.quantity * l.quantity * case i.input_type when 'MATERIAL' then {$waste}
                    when 'EQUIPMENT' then coalesce(l.depreciation, i.depreciation) / b.yield else 1 / b.yield end), 0)::text as cost_factor")
            ->get();

        $sum = ['MATERIAL' => BigDecimal::zero(), 'EQUIPMENT' => BigDecimal::zero(), 'LABOR' => BigDecimal::zero()];
        $amounts = [];
        foreach ($rows as $r) {
            $factor = BigDecimal::of($r->cost_factor);
            $amounts[$r->id] = $factor->isZero() ? BigDecimal::zero()->toScale(2)
                : $factor->multipliedBy($this->toContract($p, $r->price, $r->currency_code))->toScale(2, RoundingMode::HALF_UP);
            $sum[$r->input_type] = $sum[$r->input_type]->plus($amounts[$r->id]);
        }
        $all = $sum['MATERIAL']->plus($sum['EQUIPMENT'])->plus($sum['LABOR']);

        return [
            'data' => $rows->map(fn ($r) => [
                'id' => $r->id, 'input_type' => $r->input_type, 'code' => $r->code, 'description' => $r->description, 'unit_code' => $r->unit_code,
                'price' => $r->price, 'currency_code' => $r->currency_code, 'waste_pct' => $r->waste_pct, 'depreciation' => $r->depreciation,
                'family_name' => $r->family_name, 'from_book' => $r->source_input_id !== null, 'uses' => (int) $r->uses,
                'quantity' => (string) BigDecimal::of($r->qty)->toScale(4, RoundingMode::HALF_UP),
                'total' => (string) $amounts[$r->id], 'incidence' => $this->pct($amounts[$r->id], $all),
            ])->all(),
            'totals' => array_map(fn ($v) => (string) $v->toScale(2, RoundingMode::HALF_UP), $sum + ['ALL' => $all]),
        ];
    }
}
