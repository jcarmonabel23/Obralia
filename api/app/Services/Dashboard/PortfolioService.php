<?php

namespace App\Services\Dashboard;

use App\Models\Closing;
use App\Models\Project;
use App\Services\Projects\ProjectAccess;
use App\Services\Schedule\ScheduleService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Cartera de obras de la empresa activa, con el alcance del usuario: por obra, contrato modificado (presupuesto +
 * actas aprobadas), valuado, avance financiero y avance programado a hoy según el cronograma (curva S), su desvío y
 * los documentos en trámite. Montos sin IVA, cada obra en su moneda; los totales se separan por moneda.
 */
final class PortfolioService
{
    /** Desvío (puntos de avance) a partir del cual una obra se considera atrasada. */
    public const BEHIND_POINTS = 10;

    public function __construct(private ProjectAccess $access, private ScheduleService $schedule) {}

    private static function pct(BigDecimal $part, BigDecimal $whole): ?string
    {
        return $whole->isZero() ? null : (string) $part->multipliedBy(100)->dividedBy($whole, 2, RoundingMode::HALF_UP);
    }

    /** @param list<string> $modules módulos cuyo "ver todo" da todas las obras */
    public function projects(array $modules = ['PRJ_PROJECTS', 'PRJ_BUDGETS'], ?string $today = null): array
    {
        $today ??= now()->toDateString();
        $projects = $this->access->query($modules)->orderBy('code')->get();
        $ids = $projects->pluck('id');
        $sum = fn (string $table, string $col, string $where = "status = 'APPROVED'") => DB::table($table)->whereIn('project_id', $ids)->whereRaw($where)
            ->groupBy('project_id')->selectRaw("project_id, sum({$col})::text as v")->pluck('v', 'project_id');
        $changes = $sum('change_orders', 'net');
        $valued = $sum('valuations', 'gross');
        $escalated = $sum('escalations', 'variation');
        $lastVal = DB::table('valuations')->whereIn('project_id', $ids)->where('status', 'APPROVED')->groupBy('project_id')
            ->selectRaw('project_id, max(period_end)::text as d')->pluck('d', 'project_id');
        $pending = [];
        foreach (['valuations', 'change_orders', 'escalations', 'closings'] as $t) {
            foreach (DB::table($t)->whereIn('project_id', $ids)->where('status', 'SUBMITTED')->groupBy('project_id')->selectRaw('project_id, count(*) as n')->pluck('n', 'project_id') as $pid => $n) {
                $pending[$pid] = ($pending[$pid] ?? 0) + $n;
            }
        }
        $closed = Closing::whereIn('project_id', $ids)->where('status', 'APPROVED')->pluck('project_id')->flip();

        return $projects->map(function (Project $p) use ($changes, $valued, $escalated, $lastVal, $pending, $closed, $today) {
            $original = BigDecimal::of($p->subtotal);
            $contract = $original->plus($changes[$p->id] ?? 0);
            $v = BigDecimal::of($valued[$p->id] ?? 0);
            $end = $p->start_date && $p->duration_days ? $p->start_date->copy()->addDays($p->duration_days - 1)->toDateString() : null;
            // Avance programado a hoy (curva S, sobre el presupuesto original) y real con la misma base.
            $programmed = null;
            if ($p->start_date && $p->status === 'IN_PROGRESS' && $original->isPositive()) {
                try {
                    $flow = $this->schedule->cashflow($p, 'WEEK');
                    $programmed = '0.00';
                    foreach ($flow['periods'] as $row) {
                        if ($row['key'] <= $today) {
                            $programmed = $row['cumulativePct'];
                        }
                    }
                } catch (\Throwable) {
                    $programmed = null;
                }
            }
            $actual = self::pct($v, $original);
            $deviation = $programmed !== null && $actual !== null ? (string) BigDecimal::of($actual)->minus($programmed) : null;

            return [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'status' => $p->status, 'currency_code' => $p->currency_code, 'client_name' => $p->client_name,
                'start_date' => $p->start_date?->toDateString(), 'end_date' => $end, 'is_protected' => (bool) $p->is_protected, 'closed' => isset($closed[$p->id]),
                'original' => (string) $original->toScale(2), 'contract' => (string) $contract->toScale(2, RoundingMode::HALF_UP), 'valued' => (string) $v->toScale(2),
                'escalations' => (string) BigDecimal::of($escalated[$p->id] ?? 0)->toScale(2), 'financialPct' => self::pct($v, $contract),
                'actualPct' => $actual, 'programmedPct' => $programmed, 'deviation' => $deviation,
                'behind' => $deviation !== null && BigDecimal::of($deviation)->isLessThan(-self::BEHIND_POINTS),
                'overdue' => $end !== null && $end < $today && ! in_array($p->status, ['FINISHED', 'CANCELLED'], true),
                'lastValuation' => $lastVal[$p->id] ?? null, 'pending' => $pending[$p->id] ?? 0,
            ];
        })->values()->all();
    }

    /** Indicadores de la cartera: obras por estado y montos por moneda. */
    public function summary(array $rows): array
    {
        $byStatus = array_count_values(array_column($rows, 'status'));
        $money = [];
        foreach ($rows as $r) {
            if ($r['status'] === 'CANCELLED') {
                continue;
            }
            $m = $money[$r['currency_code']] ??= ['contract' => BigDecimal::zero(), 'valued' => BigDecimal::zero(), 'escalations' => BigDecimal::zero(), 'projects' => 0];
            $money[$r['currency_code']] = [
                'contract' => $m['contract']->plus($r['contract']), 'valued' => $m['valued']->plus($r['valued']),
                'escalations' => $m['escalations']->plus($r['escalations']), 'projects' => $m['projects'] + 1,
            ];
        }

        return [
            'projects' => count($rows), 'byStatus' => $byStatus,
            'behind' => count(array_filter($rows, fn ($r) => $r['behind'])), 'overdue' => count(array_filter($rows, fn ($r) => $r['overdue'])),
            'pending' => array_sum(array_column($rows, 'pending')),
            'currencies' => array_map(fn ($m) => [
                'projects' => $m['projects'], 'contract' => (string) $m['contract']->toScale(2), 'valued' => (string) $m['valued']->toScale(2),
                'toValue' => (string) BigDecimal::max(BigDecimal::zero(), $m['contract']->minus($m['valued']))->toScale(2),
                'escalations' => (string) $m['escalations']->toScale(2), 'financialPct' => self::pct($m['valued'], $m['contract']),
            ], $money),
        ];
    }
}
