<?php

namespace App\Services\Dashboard;

use App\Models\Project;
use App\Services\Projects\ProjectAccess;
use App\Support\Context\RequestContext;
use App\Support\Export\WritesDocuments;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catálogo de reportes: los de la empresa (cartera de obras y registro de valuaciones) se generan aquí; los de una obra
 * remiten a la descarga de su módulo, que aplica su propio permiso y alcance. Solo se listan los que el usuario puede
 * descargar.
 */
final class ReportService
{
    use WritesDocuments;

    /** código, grupo, nombre, descripción, módulo que da el permiso "download", alcance, formatos, ruta de la API, parámetros */
    private const CATALOG = [
        ['PORTFOLIO', 'Empresa', 'Cartera de obras', 'Contrato modificado, valuado, avance real y programado, desvío y documentos en trámite de cada obra.', 'DSH_REPORTS', 'company', ['pdf', 'xlsx'], '/dashboard/reports/PORTFOLIO', []],
        ['VALUATIONS', 'Empresa', 'Registro de valuaciones', 'Todas las valuaciones de las obras: período, estado, monto, amortización, retenciones, IVA y neto a pagar.', 'DSH_REPORTS', 'company', ['pdf', 'xlsx'], '/dashboard/reports/VALUATIONS', []],
        ['BUDGET', 'Presupuesto', 'Presupuesto', 'Partidas con cantidades, precios y totales, con el resumen e IVA.', 'PRJ_BUDGETS', 'project', ['pdf', 'xlsx'], '/projects/{id}/budget/export', ['doc' => 'budget']],
        ['APU', 'Presupuesto', 'Análisis de precios unitarios', 'Un análisis por partida: materiales, equipos y mano de obra.', 'PRJ_BUDGETS', 'project', ['pdf', 'xlsx'], '/projects/{id}/budget/export', ['doc' => 'apu']],
        ['INPUTS', 'Presupuesto', 'Explosión de insumos', 'Cantidades y montos totales de cada insumo de la obra.', 'PRJ_BUDGETS', 'project', ['pdf', 'xlsx'], '/projects/{id}/budget/export', ['doc' => 'inputs']],
        ['GANTT', 'Cronograma', 'Programa de obra', 'Diagrama de Gantt con fechas, duraciones y ruta crítica.', 'SCH_GANTT', 'project', ['pdf', 'xlsx'], '/schedule/{id}/gantt/export', []],
        ['CASHFLOW', 'Cronograma', 'Desembolsos y curva S', 'Montos programados por período, acumulado, línea base y avance real.', 'SCH_CASHFLOW', 'project', ['pdf', 'xlsx'], '/schedule/{id}/cashflow/export', []],
        ['RESOURCES', 'Cronograma', 'Personal y equipos', 'Histograma de personas y equipos por período.', 'SCH_RESOURCES', 'project', ['pdf', 'xlsx'], '/schedule/{id}/resources/export', []],
        ['MEASUREMENTS', 'Valuaciones', 'Mediciones', 'Mediciones de la obra por partida, con su estado.', 'PRJ_MEASUREMENTS', 'project', ['pdf', 'xlsx'], '/measurements/{id}/export', []],
        ['CLOSING_TABLE', 'Cierre', 'Cuadro de cierre', 'Contratado contra valuado por partida, con la liquidación.', 'CLS_CLOSING', 'project', ['pdf', 'xlsx'], '/closings/{id}/export', ['doc' => 'table']],
        ['CLOSING_ACT', 'Cierre', 'Acta de terminación', 'Acta de terminación y cierre (la obra debe tener el cierre iniciado).', 'CLS_CLOSING', 'project', ['pdf'], '/closings/{id}/export', ['doc' => 'act']],
    ];

    public const COMPANY_REPORTS = ['PORTFOLIO', 'VALUATIONS'];

    private const STATUS = ['DRAFT' => 'Borrador', 'SUBMITTED' => 'Por aprobar', 'APPROVED' => 'Aprobada'];

    public const PROJECT_STATUS = ['BUDGET' => 'Presupuesto', 'IN_PROGRESS' => 'En ejecución', 'SUSPENDED' => 'Suspendida', 'FINISHED' => 'Terminada', 'CANCELLED' => 'Cancelada'];

    public function __construct(private PortfolioService $portfolio, private ProjectAccess $access) {}

    public function catalog(): array
    {
        $ctx = app(RequestContext::class);

        return array_values(array_map(fn ($r) => [
            'code' => $r[0], 'group' => $r[1], 'name' => $r[2], 'description' => $r[3], 'module' => $r[4], 'scope' => $r[5], 'formats' => $r[6], 'path' => $r[7], 'params' => (object) $r[8],
        ], array_filter(self::CATALOG, fn ($r) => $ctx->can($r[4], 'download'))));
    }

    private function company(): array
    {
        $ctx = app(RequestContext::class);
        $company = $ctx->company;

        return ['company' => $company, 'docDate' => now(), 'symbol' => null];
    }

    public function export(string $code, string $format): Response
    {
        $name = strtolower($code === 'PORTFOLIO' ? 'cartera-de-obras' : 'registro-de-valuaciones').'-'.now()->format('Ymd').'.'.$format;

        return $code === 'PORTFOLIO' ? $this->portfolioReport($format, $name) : $this->valuationsReport($format, $name);
    }

    private function portfolioReport(string $format, string $name): Response
    {
        $rows = $this->portfolio->projects(['DSH_REPORTS', 'DSH_INDICATORS', 'PRJ_PROJECTS', 'PRJ_BUDGETS']);
        $summary = $this->portfolio->summary($rows);
        if ($format === 'pdf') {
            return $this->pdfResponse('exports.portfolio', $this->company() + ['title' => 'Cartera de obras', 'rows' => $rows, 'summary' => $summary, 'statuses' => self::PROJECT_STATUS], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $f = fn ($x) => $x === null ? null : (float) $x;
        $this->title('Cartera de obras');
        $this->widths([12, 44, 14, 8, 12, 12, 16, 16, 14, 11, 11, 11, 10, 14, 10]);
        $this->row(['Código', 'Obra', 'Estado', 'Moneda', 'Inicio', 'Fin del plazo', 'Contrato modificado', 'Valuado', 'Reconsideraciones', '% financiero', '% real', '% programado', 'Desvío', 'Última valuación', 'En trámite'], 'head');
        foreach ($rows as $r) {
            $this->row([$r['code'], $r['name'], self::PROJECT_STATUS[$r['status']] ?? $r['status'], $r['currency_code'], $r['start_date'] ?? '', $r['end_date'] ?? '', $f($r['contract']), $f($r['valued']),
                $f($r['escalations']), $f($r['financialPct']), $f($r['actualPct']), $f($r['programmedPct']), $f($r['deviation']), $r['lastValuation'] ?? '', $r['pending']]);
        }
        $this->row([]);
        foreach ($summary['currencies'] as $cur => $m) {
            $this->row(['', "Total {$cur} ({$m['projects']} obras)", '', '', '', '', $f($m['contract']), $f($m['valued']), $f($m['escalations']), $f($m['financialPct'])], 'bold');
        }

        return $this->xlsxResponse($path, $name);
    }

    private function valuationsReport(string $format, string $name): Response
    {
        $ids = $this->access->query(['DSH_REPORTS', 'VAL_VALUATIONS'])->pluck('id');
        $rows = DB::table('valuations as v')->join('projects as p', 'p.id', '=', 'v.project_id')->whereIn('v.project_id', $ids)
            ->orderBy('p.code')->orderBy('v.number')
            ->get(['p.code', 'p.name', 'v.number', 'v.label', 'v.period_start', 'v.period_end', 'v.valuation_date', 'v.is_final', 'v.status', 'v.currency_code',
                'v.gross', 'v.amortization', 'v.net', 'v.vat', 'v.deductions', 'v.payable', 'v.rate', 'v.rate_date'])
            ->map(fn ($v) => (array) $v + ['statusName' => self::STATUS[$v->status] ?? $v->status])->all();
        $totals = [];
        foreach ($rows as $r) {
            if ($r['status'] !== 'APPROVED') {
                continue;
            }
            $t = $totals[$r['currency_code']] ??= ['gross' => 0.0, 'amortization' => 0.0, 'deductions' => 0.0, 'vat' => 0.0, 'payable' => 0.0, 'n' => 0];
            $totals[$r['currency_code']] = ['gross' => $t['gross'] + $r['gross'], 'amortization' => $t['amortization'] + $r['amortization'], 'deductions' => $t['deductions'] + $r['deductions'],
                'vat' => $t['vat'] + $r['vat'], 'payable' => $t['payable'] + $r['payable'], 'n' => $t['n'] + 1];
        }
        if ($format === 'pdf') {
            return $this->pdfResponse('exports.valuations-register', $this->company() + ['title' => 'Registro de valuaciones', 'rows' => $rows, 'totals' => $totals], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $f = fn ($x) => $x === null ? null : (float) $x;
        $this->title('Registro de valuaciones');
        $this->widths([12, 40, 6, 12, 12, 12, 12, 8, 14, 14, 14, 14, 14, 14, 14]);
        $this->row(['Obra', 'Nombre', 'Nº', 'Desde', 'Hasta', 'Fecha', 'Estado', 'Moneda', 'Monto valuado', 'Amortización', 'Retenciones', 'IVA', 'A pagar', 'Tasa', 'Fecha de la tasa'], 'head');
        foreach ($rows as $r) {
            $this->row([$r['code'], $r['name'], $r['number'].($r['is_final'] ? ' (final)' : ''), $r['period_start'], $r['period_end'], $r['valuation_date'], $r['statusName'], $r['currency_code'],
                $f($r['gross']), $f($r['amortization']), $f($r['deductions']), $f($r['vat']), $f($r['payable']), $f($r['rate']), $r['rate_date'] ?? '']);
        }
        $this->row([]);
        foreach ($totals as $cur => $t) {
            $this->row(['', "Total aprobado {$cur} ({$t['n']})", '', '', '', '', '', '', $t['gross'], $t['amortization'], $t['deductions'], $t['vat'], $t['payable']], 'bold');
        }

        return $this->xlsxResponse($path, $name);
    }

    private function title(string $title): void
    {
        $c = app(RequestContext::class)->company;
        $this->row([$c->legal_name ?? $c->name], 'title');
        $this->row([$title.' · '.now()->format('d/m/Y').' · montos sin IVA salvo indicación']);
        $this->row([]);
    }
}
