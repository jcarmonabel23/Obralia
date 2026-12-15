<?php

namespace App\Services\Schedule;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Models\ScheduleDependency;
use App\Models\ScheduleTask;
use App\Services\Projects\BudgetService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cronograma de una obra. Las fechas se calculan siempre a partir del presupuesto vigente:
 * duración = cantidad ÷ (rendimiento × cuadrillas), precedencias y calendario laboral. Nada se guarda calculado,
 * así que un cambio de cantidades o rendimientos nunca deja el programa desactualizado.
 */
final class ScheduleService
{
    /** Tope de duración calculada de una partida (días laborables). */
    private const MAX_TASK = 3650;

    public function __construct(private BudgetService $budget) {}

    // --- Cálculo ----------------------------------------------------------------------------------

    /**
     * @return array{cal: WorkCalendar, start: string, startAssumed: bool, end: int, capped: int,
     *   rows: \Illuminate\Support\Collection<int, BudgetItem>, deps: \Illuminate\Support\Collection, tasks: array<string, array>}
     */
    public function compute(Project $p): array
    {
        $rows = BudgetItem::where('project_id', $p->id)->original()->orderBy('position')->get();
        $own = ScheduleTask::where('project_id', $p->id)->get()->keyBy('budget_item_id');
        $deps = ScheduleDependency::where('project_id', $p->id)->get();
        $start = ($p->start_date ?? $p->budget_date)->toDateString();
        $cal = new WorkCalendar($start, $p->work_week ?? [], $p->holidays ?? []);

        $tasks = [];
        $n = $capped = 0;
        foreach ($rows as $r) {
            if (! $r->isItem()) {
                continue;
            }
            $n++;
            $t = $own->get($r->id);
            $crews = (string) ($t->crews ?? '1.00');
            $auto = BigDecimal::of($r->quantity)->dividedBy(BigDecimal::of($r->yield)->multipliedBy($crews), 0, RoundingMode::UP);
            if ($auto->isGreaterThan(self::MAX_TASK)) {
                $auto = BigDecimal::of(self::MAX_TASK);
                $capped += $t?->duration_days === null ? 1 : 0;
            }
            $min = $t?->min_start?->toDateString();
            $tasks[$r->id] = [
                'number' => $r->alt_number ?: (string) $n, 'crews' => $crews, 'auto' => $auto->toInt(), 'manual' => $t?->duration_days,
                'd' => $t?->duration_days ?? $auto->toInt(), 'min_start' => $min,
                'min' => $min !== null && $min > $start ? $cal->indexFrom($min, CriticalPath::MAX_DAYS) : 0,
            ];
        }
        $cpm = CriticalPath::solve($tasks, $deps->map(fn ($d) => [
            'from' => $d->predecessor_id, 'to' => $d->successor_id, 'type' => $d->dep_type, 'pct' => (float) $d->pct, 'lag' => $d->lag_days,
        ])->all());
        if ($cpm === null) {
            throw ApiException::unprocessable('SCHEDULE_CYCLE', 'Las precedencias forman un círculo: una partida terminaría dependiendo de sí misma.');
        }
        foreach ($tasks as $id => &$t) {
            $t += $cpm['tasks'][$id];
            $t['start'] = $cal->dateAt($t['s']);
            $t['finish'] = $cal->dateAt($t['s'] + max(0, $t['d'] - 1));
        }
        unset($t);

        return ['cal' => $cal, 'start' => $start, 'startAssumed' => $p->start_date === null, 'end' => $cpm['end'], 'capped' => $capped,
            'rows' => $rows, 'deps' => $deps, 'tasks' => $tasks];
    }

    // --- Gantt ------------------------------------------------------------------------------------

    /** Programa completo, sin montos: quien solo tiene el cronograma no ve costos. */
    public function gantt(Project $p): array
    {
        $c = $this->compute($p);
        $active = $this->activeBaseline($p);
        $base = collect($active?->data['tasks'] ?? [])->keyBy('id');
        $deps = $c['deps']->groupBy('successor_id');

        $out = [];
        $chapter = null;
        $num = 0;
        foreach ($c['rows'] as $r) {
            if (! $r->isItem()) {
                $chapter = count($out);
                $out[] = ['id' => $r->id, 'row_type' => 'CHAPTER', 'number' => (string) ++$num, 'description' => $r->description, 'start' => null, 'finish' => null];

                continue;
            }
            $t = $c['tasks'][$r->id];
            $b = $base->get($r->id);
            $out[] = [
                'id' => $r->id, 'row_type' => 'ITEM', 'number' => $t['number'], 'code' => $r->code, 'description' => $r->description, 'unit_code' => $r->unit_code,
                'quantity' => $r->quantity, 'yield' => $r->yield, 'crews' => $t['crews'], 'auto_days' => $t['auto'], 'duration_days' => $t['manual'],
                'days' => $t['d'], 'min_start' => $t['min_start'], 'start' => $t['start'], 'finish' => $t['finish'], 'float' => $t['float'], 'critical' => $t['float'] === 0,
                'predecessors' => $deps->get($r->id, collect())->map(fn ($d) => [
                    'id' => $d->predecessor_id, 'number' => $c['tasks'][$d->predecessor_id]['number'], 'type' => $d->dep_type, 'pct' => $d->pct, 'lag' => $d->lag_days,
                ])->values(),
                'baseline' => $b ? ['start' => $b['start'], 'finish' => $b['finish'], 'delay' => self::daysBetween($b['finish'], $t['finish'])] : null,
            ];
            if ($chapter !== null) {
                $out[$chapter]['start'] = min($out[$chapter]['start'] ?? $t['start'], $t['start']);
                $out[$chapter]['finish'] = max($out[$chapter]['finish'] ?? $t['finish'], $t['finish']);
            }
        }

        return [
            'summary' => $this->summary($p, $c, $active), 'rows' => $out,
            'baselines' => ScheduleBaseline::where('project_id', $p->id)->orderByDesc('created_at')
                ->get(['id', 'name', 'start_date', 'finish_date', 'is_active', 'created_at']),
        ];
    }

    private function activeBaseline(Project $p): ?ScheduleBaseline
    {
        return ScheduleBaseline::where('project_id', $p->id)->where('is_active', true)->first();
    }

    private function summary(Project $p, array $c, ?ScheduleBaseline $active): array
    {
        $finish = $c['tasks'] ? max(array_column($c['tasks'], 'finish')) : null;
        $deadline = $p->duration_days ? (new DateTimeImmutable($c['start']))->modify('+'.($p->duration_days - 1).' days')->format('Y-m-d') : null;

        return [
            'start' => $c['start'], 'startAssumed' => $c['startAssumed'], 'finish' => $finish, 'workDays' => $c['end'],
            'calendarDays' => $finish ? self::daysBetween($c['start'], $finish) + 1 : 0,
            'contractDays' => $p->duration_days, 'deadline' => $deadline, 'overrun' => $deadline && $finish ? max(0, self::daysBetween($deadline, $finish)) : 0,
            'workWeek' => $p->work_week, 'holidays' => $p->holidays, 'tasks' => count($c['tasks']), 'dependencies' => $c['deps']->count(), 'capped' => $c['capped'],
            'baseline' => $active ? ['id' => $active->id, 'name' => $active->name, 'finish' => $active->finish_date->toDateString(),
                'delay' => $finish ? self::daysBetween($active->finish_date->toDateString(), $finish) : 0] : null,
        ];
    }

    private static function daysBetween(string $a, string $b): int
    {
        return (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
    }

    // --- Cambios ----------------------------------------------------------------------------------

    /** Bloquea la obra, aplica el cambio y verifica que el programa resultante se pueda calcular (sin ciclos). */
    private function mutate(Project $project, callable $fn): mixed
    {
        return DB::transaction(function () use ($project, $fn) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $r = $fn($p);
            $this->compute($p);

            return $r;
        });
    }

    public function saveSettings(Project $project, array $d): void
    {
        $this->mutate($project, function (Project $p) use ($d) {
            if (isset($d['work_week'])) {
                $d['work_week'] = collect($d['work_week'])->map(fn ($v) => (int) $v)->sort()->values()->all();
            }
            if (isset($d['holidays'])) {
                $d['holidays'] = collect($d['holidays'])->unique()->sort()->values()->all();
            }
            $p->update($d);
        });
    }

    /** @param array{crews?: mixed, duration_days?: ?int, min_start?: ?string, predecessors?: list<array>} $d */
    public function saveTask(Project $project, string $itemId, array $d): void
    {
        $this->mutate($project, function (Project $p) use ($itemId, $d) {
            $items = BudgetItem::where('project_id', $p->id)->original()->where('row_type', 'ITEM')->pluck('id')->flip();
            if (! isset($items[$itemId])) {
                throw ApiException::notFound('La partida ya no existe en el presupuesto.');
            }
            if ($own = array_intersect_key($d, array_flip(['crews', 'duration_days', 'min_start']))) {
                ScheduleTask::updateOrCreate(['project_id' => $p->id, 'budget_item_id' => $itemId], $own);
            }
            if (! array_key_exists('predecessors', $d)) {
                return;
            }
            ScheduleDependency::where('project_id', $p->id)->where('successor_id', $itemId)->delete();
            foreach ($d['predecessors'] as $x) {
                if (! isset($items[$x['id']])) {
                    throw ApiException::unprocessable('INVALID_PREDECESSOR', 'Una de las predecesoras no pertenece a esta obra.');
                }
                if ($x['id'] === $itemId) {
                    throw ApiException::unprocessable('SCHEDULE_CYCLE', 'Una partida no puede depender de sí misma.');
                }
                ScheduleDependency::create([
                    'project_id' => $p->id, 'successor_id' => $itemId, 'predecessor_id' => $x['id'], 'dep_type' => $x['type'],
                    'pct' => $x['type'] === 'FS' ? ($x['pct'] ?? 100) : 100, 'lag_days' => $x['lag'] ?? 0,
                ]);
            }
        });
    }

    /**
     * Encadena las partidas en el orden del presupuesto, en lugar de las precedencias actuales.
     * ALL: toda la obra en una sola secuencia. CHAPTER: cada capítulo por su lado, todos desde el inicio.
     */
    public function sequence(Project $project, string $scope, string $pct): int
    {
        return $this->mutate($project, function (Project $p) use ($scope, $pct) {
            ScheduleDependency::where('project_id', $p->id)->delete();
            $prev = null;
            $n = 0;
            foreach (BudgetItem::where('project_id', $p->id)->original()->orderBy('position')->get(['id', 'row_type']) as $r) {
                if (! $r->isItem()) {
                    $prev = $scope === 'CHAPTER' ? null : $prev;

                    continue;
                }
                if ($prev) {
                    ScheduleDependency::create(['project_id' => $p->id, 'predecessor_id' => $prev, 'successor_id' => $r->id, 'dep_type' => 'FS', 'pct' => $pct, 'lag_days' => 0]);
                    $n++;
                }
                $prev = $r->id;
            }

            return $n;
        });
    }

    // --- Líneas base ------------------------------------------------------------------------------

    /** Guarda el programa actual como línea base y la deja activa. */
    public function createBaseline(Project $project, string $name): ScheduleBaseline
    {
        return $this->mutate($project, function (Project $p) use ($name) {
            $c = $this->compute($p);
            if (! $c['tasks']) {
                throw ApiException::unprocessable('EMPTY', 'El presupuesto no tiene partidas que programar.');
            }
            $tasks = [];
            foreach ($c['rows'] as $r) {
                if ($t = $c['tasks'][$r->id] ?? null) {
                    $tasks[] = ['id' => $r->id, 'number' => $t['number'], 'description' => $r->description, 'start' => $t['start'], 'finish' => $t['finish'],
                        's' => $t['s'], 'd' => $t['d'], 'total' => $r->total];
                }
            }
            ScheduleBaseline::where('project_id', $p->id)->update(['is_active' => false]);

            return ScheduleBaseline::create([
                'project_id' => $p->id, 'name' => $name, 'start_date' => $c['start'], 'finish_date' => max(array_column($tasks, 'finish')),
                'total' => $p->subtotal, 'currency_code' => $p->currency_code, 'is_active' => true,
                'data' => ['work_week' => $p->work_week, 'holidays' => $p->holidays, 'tasks' => $tasks],
            ]);
        });
    }

    /** Elige con cuál línea base se compara; null = con ninguna. */
    public function activateBaseline(Project $project, ?string $id): void
    {
        $this->mutate($project, function (Project $p) use ($id) {
            ScheduleBaseline::where('project_id', $p->id)->update(['is_active' => false]);
            if ($id) {
                ScheduleBaseline::where('project_id', $p->id)->findOrFail($id)->update(['is_active' => true]);
            }
        });
    }

    // --- Períodos ---------------------------------------------------------------------------------

    /**
     * Semanas (lunes) o meses que cubre el programa, con el tramo [from, to) de días laborables de cada uno.
     *
     * @return array<string, array{key: string, from: int, to: int}>
     */
    private function periods(WorkCalendar $cal, int $end, string $unit): array
    {
        $out = [];
        for ($i = 0; $i < max(1, $end); $i++) {
            $date = $cal->dateAt($i);
            $key = $unit === 'MONTH' ? substr($date, 0, 8).'01' : (new DateTimeImmutable($date))->modify('monday this week')->format('Y-m-d');
            $out[$key] ??= ['key' => $key, 'from' => $i, 'to' => $i];
            $out[$key]['to'] = $i + 1;
        }

        return $out;
    }

    /** Tramo que ocupa una tarea; un hito cuenta como un día (el último, si cae al final de la obra). */
    private static function span(int $s, int $d, int $end): array
    {
        if ($d > 0) {
            return [$s, $s + $d];
        }
        $day = min($s, max(1, $end) - 1);

        return [$day, $day + 1];
    }

    // --- Desembolsos y curva S --------------------------------------------------------------------

    /**
     * Reparte cada monto por igual entre los días laborables de su partida. Se redondea el acumulado, no cada
     * período, así la suma siempre da el total exacto.
     *
     * @return array<string, BigDecimal>
     */
    private function spread(string $total, int $s, int $d, int $end, array $periods): array
    {
        [$a, $b] = self::span($s, $d, $end);
        $cum = fn (int $day) => BigDecimal::of($total)->multipliedBy(max(0, min($b, $day) - $a))->dividedBy($b - $a, 2, RoundingMode::HALF_UP);
        $out = [];
        foreach ($periods as $k => $x) {
            if ($x['from'] < $b && $x['to'] > $a) {
                $out[$k] = $cum($x['to'])->minus($cum($x['from']));
            }
        }

        return $out;
    }

    /** Desembolsos programados por período (sin IVA), por partida, y acumulado frente a la línea base. */
    public function cashflow(Project $p, string $unit): array
    {
        $c = $this->compute($p);
        $periods = $this->periods($c['cal'], $c['end'], $unit);
        $sum = array_fill_keys(array_keys($periods), BigDecimal::zero());
        $rows = [];
        $chapter = null;
        $num = 0;
        foreach ($c['rows'] as $r) {
            if (! $r->isItem()) {
                $chapter = count($rows);
                $rows[] = ['id' => $r->id, 'row_type' => 'CHAPTER', 'number' => (string) ++$num, 'description' => $r->description, 'total' => BigDecimal::zero(), 'amounts' => []];

                continue;
            }
            $t = $c['tasks'][$r->id];
            $amounts = $this->spread($r->total, $t['s'], $t['d'], $c['end'], $periods);
            $rows[] = ['id' => $r->id, 'row_type' => 'ITEM', 'number' => $t['number'], 'description' => $r->description, 'total' => BigDecimal::of($r->total), 'amounts' => $amounts];
            foreach ($amounts as $k => $v) {
                $sum[$k] = $sum[$k]->plus($v);
                if ($chapter !== null) {
                    $rows[$chapter]['amounts'][$k] = ($rows[$chapter]['amounts'][$k] ?? BigDecimal::zero())->plus($v);
                }
            }
            if ($chapter !== null) {
                $rows[$chapter]['total'] = $rows[$chapter]['total']->plus($r->total);
            }
        }

        $active = $this->activeBaseline($p);
        $base = $active ? $this->baselineFlow($active, $unit) : [];
        // Avance real: lo valuado en valuaciones aprobadas, en el período donde termina cada una.
        $actual = [];
        foreach (\App\Models\Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->get(['period_end', 'gross']) as $v) {
            $d = $v->period_end->toDateString();
            $k = $unit === 'MONTH' ? substr($d, 0, 8).'01' : (new DateTimeImmutable($d))->modify('monday this week')->format('Y-m-d');
            $actual[$k] = ($actual[$k] ?? BigDecimal::zero())->plus($v->gross);
        }
        $lastActual = $actual ? max(array_keys($actual)) : null;
        $keys = array_unique([...array_keys($periods), ...array_keys($base), ...array_keys($actual)]);
        sort($keys);
        $total = BigDecimal::of($p->subtotal);
        $baseTotal = $active ? BigDecimal::of($active->total) : BigDecimal::zero();
        $pct = fn (BigDecimal $v, BigDecimal $of) => $of->isZero() ? '0.00' : (string) $v->multipliedBy(100)->dividedBy($of, 2, RoundingMode::HALF_UP);
        $str = fn (BigDecimal $v) => (string) $v->toScale(2, RoundingMode::HALF_UP);
        $cum = $baseCum = $actualCum = BigDecimal::zero();
        $out = [];
        foreach ($keys as $k) {
            $amount = $sum[$k] ?? BigDecimal::zero();
            $cum = $cum->plus($amount);
            $row = ['key' => $k, 'amount' => $str($amount), 'pct' => $pct($amount, $total), 'cumulative' => $str($cum), 'cumulativePct' => $pct($cum, $total)];
            if ($active) {
                $baseAmount = $base[$k] ?? BigDecimal::zero();
                $baseCum = $baseCum->plus($baseAmount);
                $row += ['baseAmount' => $str($baseAmount), 'baseCumulative' => $str($baseCum), 'baseCumulativePct' => $pct($baseCum, $baseTotal)];
            }
            if ($lastActual !== null && $k <= $lastActual) {
                $actualAmount = $actual[$k] ?? BigDecimal::zero();
                $actualCum = $actualCum->plus($actualAmount);
                $row += ['actualAmount' => $str($actualAmount), 'actualCumulative' => $str($actualCum), 'actualCumulativePct' => $pct($actualCum, $total)];
            }
            $out[] = $row;
        }

        return [
            'summary' => $this->summary($p, $c, $active), 'unit' => $unit, 'periods' => $out, 'total' => $str($total),
            // Los montos de la línea base están en la moneda que tenía el contrato al guardarla.
            'actual' => $lastActual !== null ? ['total' => $str($actualCum), 'pct' => $pct($actualCum, $total), 'until' => $lastActual] : null,
            'baseline' => $active ? ['name' => $active->name, 'total' => $str($baseTotal), 'currency' => $active->currency_code] : null,
            'rows' => array_map(fn ($r) => ['total' => $str($r['total']), 'amounts' => (object) array_map($str, $r['amounts'])] + $r, $rows),
        ];
    }

    /** @return array<string, BigDecimal> */
    private function baselineFlow(ScheduleBaseline $b, string $unit): array
    {
        $tasks = $b->data['tasks'];
        $cal = new WorkCalendar($b->start_date->toDateString(), $b->data['work_week'], $b->data['holidays']);
        $end = max(array_map(fn ($t) => $t['s'] + $t['d'], $tasks));
        $periods = $this->periods($cal, $end, $unit);
        $sum = array_fill_keys(array_keys($periods), BigDecimal::zero());
        foreach ($tasks as $t) {
            foreach ($this->spread($t['total'], $t['s'], $t['d'], $end, $periods) as $k => $v) {
                $sum[$k] = $sum[$k]->plus($v);
            }
        }

        return $sum;
    }

    // --- Histograma de recursos -------------------------------------------------------------------

    /**
     * Personas y equipos por día. La carga diaria es la de la explosión de insumos (cantidad × uso ÷ rendimiento)
     * repartida en la duración de la partida, de modo que ambos reportes suman los mismos días.
     * Son cantidades de referencia, no montos: se calculan en coma flotante y se redondean al final.
     */
    public function resources(Project $p, string $unit): array
    {
        $c = $this->compute($p);
        $periods = $this->periods($c['cal'], $c['end'], $unit);
        $items = $c['rows']->keyBy('id');
        $info = $loads = [];
        foreach ($this->budget->linesByItem($p) as $itemId => $lines) {
            $it = $items->get($itemId);
            $t = $c['tasks'][$itemId] ?? null;
            if (! $it || ! $t) {
                continue;
            }
            [$a, $b] = self::span($t['s'], $t['d'], $c['end']);
            $perDay = (float) $it->quantity / (float) $it->yield / ($b - $a);
            foreach ($lines as $l) {
                $in = $l->input;
                if ($in->input_type === 'MATERIAL' || ! $perDay) {
                    continue;
                }
                $info[$in->id] = ['id' => $in->id, 'input_type' => $in->input_type, 'code' => $in->code, 'description' => $in->description];
                $loads[$in->id][] = [$a, $b, $perDay * (float) $l->quantity];
            }
        }

        $rows = [];
        $byType = ['LABOR' => [], 'EQUIPMENT' => []];
        foreach ($info as $id => $r) {
            $rows[] = $r + $this->histogram($loads[$id], $periods);
            array_push($byType[$r['input_type']], ...$loads[$id]);
        }
        // Mano de obra primero; dentro de cada tipo, por código.
        usort($rows, fn ($a, $b) => [$b['input_type'], $a['code']] <=> [$a['input_type'], $b['code']]);

        return [
            'summary' => $this->summary($p, $c, $this->activeBaseline($p)), 'unit' => $unit,
            'periods' => array_map(fn ($x) => ['key' => $x['key'], 'workDays' => $x['to'] - $x['from']], array_values($periods)),
            'rows' => $rows, 'totals' => array_map(fn ($l) => $this->histogram($l, $periods), $byType),
        ];
    }

    /**
     * @param  list<array{0: int, 1: int, 2: float}>  $loads  [desde, hasta, carga por día]
     * @return array{days: float, peak: float, values: list<array{peak: float, days: float}>}
     */
    private function histogram(array $loads, array $periods): array
    {
        $delta = [];
        foreach ($loads as [$a, $b, $v]) {
            $delta[$a] = ($delta[$a] ?? 0) + $v;
            $delta[$b] = ($delta[$b] ?? 0) - $v;
        }
        ksort($delta);
        $segments = [];
        $level = 0.0;
        $from = null;
        foreach ($delta as $day => $v) {
            if ($from !== null && $level > 1e-9) {
                $segments[] = [$from, $day, $level];
            }
            $level += $v;
            $from = $day;
        }
        $values = [];
        $k = 0;
        foreach ($periods as $x) {
            $peak = $days = 0.0;
            while (isset($segments[$k]) && $segments[$k][1] <= $x['from']) {
                $k++;
            }
            for ($j = $k; isset($segments[$j]) && $segments[$j][0] < $x['to']; $j++) {
                [$a, $b, $v] = $segments[$j];
                $peak = max($peak, $v);
                $days += $v * (min($b, $x['to']) - max($a, $x['from']));
            }
            $values[] = ['peak' => round($peak, 2), 'days' => round($days, 2)];
        }

        return [
            'days' => round(array_sum(array_map(fn ($l) => ($l[1] - $l[0]) * $l[2], $loads)), 2),
            'peak' => $values ? max(array_column($values, 'peak')) : 0.0, 'values' => $values,
        ];
    }
}
