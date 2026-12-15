<?php

namespace App\Services\Dashboard;

use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alertas del usuario en la empresa activa, calculadas al momento (no se guardan):
 *  - documentos por aprobar (solo los de módulos donde puede aprobar y que no elaboró ni envió él),
 *  - documentos suyos devueltos a borrador,
 *  - obras atrasadas, con plazo vencido o sin valuar hace tiempo (de su cartera),
 *  - tasas manuales por aprobar y tasa BCV desactualizada.
 * Niveles: critical, warning, info. Cada alerta trae un enlace a la pantalla donde se atiende.
 */
final class AlertService
{
    /** Días sin valuación aprobada a partir de los cuales una obra en ejecución se marca. */
    public const IDLE_DAYS = 45;

    /** Días de antigüedad de la última tasa BCV a partir de los cuales se avisa. */
    public const RATE_DAYS = 4;

    private const DOCS = [
        // tabla, módulo, nombre, ruta web (con {p} y {id}), etiqueta del número
        ['valuations', 'VAL_VALUATIONS', 'Valuación', '/valuaciones/listado/{p}/{id}'],
        ['change_orders', 'VAL_CHANGES', 'Acta de modificación', '/valuaciones/modificaciones/{p}/{id}'],
        ['escalations', 'ESC_ESCALATIONS', 'Reconsideración', '/reconsideraciones/listado/{p}/{id}'],
        ['closings', 'CLS_CLOSING', 'Cierre de obra', '/cierre/obras/{p}'],
    ];

    public function __construct(private PortfolioService $portfolio, private RateService $rates) {}

    private function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    public function list(?string $today = null): array
    {
        $today ??= now()->toDateString();
        $ctx = $this->ctx();
        $me = $ctx->userId();
        $out = [];
        $rows = $this->portfolio->projects(['DSH_ALERTS', 'PRJ_PROJECTS', 'PRJ_BUDGETS'], $today);
        $projects = collect($rows)->keyBy('id');
        $ids = $projects->keys();
        $project = fn (string $id) => ($x = $projects->get($id)) ? ['id' => $x['id'], 'code' => $x['code'], 'name' => $x['name']] : null;

        foreach (self::DOCS as [$table, $module, $label, $route]) {
            if (! $ctx->can($module, 'view')) {
                continue;
            }
            $hasNumber = $table !== 'closings';
            $cols = ['id', 'project_id', 'status', 'created_by', 'submitted_by', 'submitted_at', 'return_reason', 'updated_at', ...($hasNumber ? ['number'] : [])];
            $docs = DB::table($table)->whereIn('project_id', $ids)
                ->where(fn ($q) => $q->where('status', 'SUBMITTED')->orWhere(fn ($q) => $q->where('status', 'DRAFT')->whereNotNull('return_reason')->where('created_by', $me)))
                ->get($cols);
            foreach ($docs as $d) {
                $name = $label.($hasNumber ? " Nº {$d->number}" : '');
                $link = str_replace(['{p}', '{id}'], [$d->project_id, $d->id], $route);
                if ($d->status === 'SUBMITTED') {
                    if (! $ctx->can($module, 'approve') || in_array($me, [$d->created_by, $d->submitted_by], true)) {
                        continue;
                    }
                    $out[] = ['code' => 'TO_APPROVE', 'level' => 'info', 'title' => "{$name} por aprobar", 'message' => 'Enviada a aprobación el '.Carbon::parse($d->submitted_at)->format('d/m/Y').'.',
                        'project' => $project($d->project_id), 'link' => $link, 'date' => Carbon::parse($d->submitted_at)->toDateString()];
                } else {
                    $out[] = ['code' => 'RETURNED', 'level' => 'warning', 'title' => "{$name} devuelta a borrador", 'message' => $d->return_reason,
                        'project' => $project($d->project_id), 'link' => $link, 'date' => Carbon::parse($d->updated_at)->toDateString()];
                }
            }
        }

        if ($ctx->can('DSH_ALERTS', 'view')) {
            foreach ($rows as $r) {
                $p = $project($r['id']);
                $link = "/obras/presupuestos/{$r['id']}";
                if ($r['overdue']) {
                    $days = Carbon::parse($r['end_date'])->diffInDays(Carbon::parse($today));
                    $out[] = ['code' => 'OVERDUE', 'level' => 'critical', 'title' => 'Plazo vencido', 'project' => $p, 'link' => "/cierre/obras/{$r['id']}", 'date' => $r['end_date'],
                        'message' => 'El plazo terminó el '.Carbon::parse($r['end_date'])->format('d/m/Y')." ({$days} días) y la obra no está cerrada."];
                }
                if ($r['behind']) {
                    $out[] = ['code' => 'BEHIND', 'level' => $r['overdue'] ? 'critical' : 'warning', 'title' => 'Obra atrasada', 'project' => $p, 'link' => "/cronograma/desembolsos/{$r['id']}", 'date' => $today,
                        'message' => 'Valuado '.self::pct($r['actualPct']).' frente a '.self::pct($r['programmedPct']).' programado a hoy ('.self::pct($r['deviation'], true).' puntos).'];
                }
                if ($r['status'] === 'IN_PROGRESS' && $r['start_date'] && $r['start_date'] <= $today) {
                    $since = $r['lastValuation'] ?? $r['start_date'];
                    $idle = Carbon::parse($since)->diffInDays(Carbon::parse($today));
                    if ($idle >= self::IDLE_DAYS) {
                        $out[] = ['code' => 'NO_VALUATION', 'level' => 'warning', 'title' => 'Sin valuar', 'project' => $p, 'link' => "/valuaciones/listado/{$r['id']}", 'date' => $since,
                            'message' => $r['lastValuation'] ? 'La última valuación aprobada cerró el '.Carbon::parse($since)->format('d/m/Y')." ({$idle} días)." : "Inició hace {$idle} días y no tiene valuaciones aprobadas."];
                    }
                }
            }
        }

        if ($ctx->can('SET_CURRENCIES', 'approve')) {
            foreach (DB::table('exchange_rates')->where('status', 'PENDING')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '<>', $me))->orderBy('rate_date')->get() as $x) {
                $out[] = ['code' => 'RATE_PENDING', 'level' => 'info', 'title' => 'Tasa '.($x->rate_type === 'BCV' ? 'BCV' : 'paralela').' por aprobar', 'project' => null, 'link' => '/parametros/tasas',
                    'date' => Carbon::parse($x->rate_date)->toDateString(), 'message' => 'Bs. '.number_format((float) $x->rate, 4, ',', '.').' del '.Carbon::parse($x->rate_date)->format('d/m/Y').', cargada manualmente.'];
            }
        }
        if ($ctx->can('SET_CURRENCIES', 'view')) {
            $bcv = $this->rates->latest()['BCV'] ?? null;
            $age = $bcv ? Carbon::parse($bcv['date'])->diffInDays(Carbon::parse($today), false) : null;
            if ($age === null || $age >= self::RATE_DAYS) {
                $out[] = ['code' => 'RATE_STALE', 'level' => 'warning', 'title' => 'Tasa BCV desactualizada', 'project' => null, 'link' => '/parametros/tasas', 'date' => $bcv['date'] ?? $today,
                    'message' => $bcv ? 'La última tasa BCV aprobada es del '.Carbon::parse($bcv['date'])->format('d/m/Y')." ({$age} días)." : 'No hay tasa BCV aprobada.'];
            }
        }

        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($out, fn ($a, $b) => [$rank[$a['level']], $b['date']] <=> [$rank[$b['level']], $a['date']]);

        return [
            'alerts' => $out,
            'counts' => ['critical' => 0, 'warning' => 0, 'info' => 0, ...array_count_values(array_column($out, 'level'))],
        ];
    }

    private static function pct(?string $v, bool $signed = false): string
    {
        $n = (float) $v;

        return ($signed && $n > 0 ? '+' : '').number_format($n, 2, ',', '.').($signed ? '' : ' %');
    }
}
