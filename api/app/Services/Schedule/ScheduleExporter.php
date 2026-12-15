<?php

namespace App\Services\Schedule;

use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\Signature;
use App\Support\Export\WritesDocuments;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Response;

/** Programa de obra, desembolsos y recursos en PDF y Excel. */
final class ScheduleExporter
{
    use WritesDocuments;

    private const TITLES = ['gantt' => 'Programa de obra', 'cashflow' => 'Cronograma de desembolsos', 'resources' => 'Personal y equipos'];

    private const FILES = ['gantt' => 'programa', 'cashflow' => 'desembolsos', 'resources' => 'recursos'];

    /** Columnas de tiempo del Gantt impreso: si hay más semanas, cada columna agrupa varias. */
    private const GANTT_COLUMNS = 44;

    public function __construct(private ScheduleService $schedule) {}

    public function download(Project $p, string $doc, string $format, string $unit): Response
    {
        $data = match ($doc) {
            'gantt' => $this->schedule->gantt($p),
            'cashflow' => $this->schedule->cashflow($p, $unit),
            'resources' => $this->schedule->resources($p, $unit),
        };
        if (! $data['summary']['tasks']) {
            throw ApiException::unprocessable('EMPTY', 'El presupuesto no tiene partidas que programar.');
        }
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $p->code).'-'.self::FILES[$doc].'.'.$format;
        $labels = array_combine(array_column($data['periods'] ?? [], 'key'), array_map(fn ($k) => $this->label($k, $unit), array_column($data['periods'] ?? [], 'key')));

        if ($format === 'pdf') {
            return $this->pdfResponse("exports.schedule-{$doc}", [
                'p' => $p, 'company' => $p->company, 'title' => self::TITLES[$doc], 'symbol' => $p->currency_code === 'USD' ? 'US$' : 'Bs.',
                'd' => $data, 'labels' => $labels, 'unitName' => $unit === 'WEEK' ? 'Semana' : 'Mes',
                'timeline' => $doc === 'gantt' ? $this->timeline($data['summary']['start'], $data['summary']['finish']) : null,
                'signatures' => Signature::where('is_active', true)->orderBy('position')->limit(6)->get(),
            ], $name, 'landscape');
        }

        $path = $this->openXlsx();
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $s = $data['summary'];
        $this->row([self::TITLES[$doc].' · inicio '.$this->date($s['start']).' · fin '.$this->date($s['finish'])." · {$s['workDays']} días laborables"]);
        $this->row([]);
        match ($doc) {
            'gantt' => $this->sheetGantt($data),
            'cashflow' => $this->sheetCashflow($p, $data, $labels),
            'resources' => $this->sheetResources($data, $labels),
        };

        return $this->xlsxResponse($path, $name);
    }

    private function date(?string $d): string
    {
        return $d ? implode('/', array_reverse(explode('-', $d))) : '—';
    }

    private function label(string $key, string $unit): string
    {
        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        [$y, $m, $d] = explode('-', $key);

        return $unit === 'WEEK' ? "{$d}/{$m}/".substr($y, 2) : $months[(int) $m - 1].' '.substr($y, 2);
    }

    /**
     * Columnas del Gantt impreso y la fila de meses: días si el programa cabe; si no, semanas (o grupos de semanas)
     * desde el lunes del inicio.
     *
     * @return array{cells: list<array{from: string, to: string}>, months: list<array{label: string, span: int}>, cellName: string}
     */
    private function timeline(string $start, ?string $finish): array
    {
        $days = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($finish ?? $start))->days + 1;
        if ($days <= self::GANTT_COLUMNS) {
            $from = new DateTimeImmutable($start);
            [$step, $count, $name] = [1, $days, 'un día'];
        } else {
            $from = (new DateTimeImmutable($start))->modify('monday this week');
            $weeks = (int) ceil(($from->diff(new DateTimeImmutable($finish))->days + 1) / 7);
            $group = (int) ceil($weeks / self::GANTT_COLUMNS);
            [$step, $count, $name] = [7 * $group, (int) ceil($weeks / $group), $group === 1 ? 'una semana' : "{$group} semanas"];
        }
        $cells = $months = [];
        for ($i = 0; $i < $count; $i++) {
            $a = $from->modify('+'.($i * $step).' days');
            $cells[] = ['from' => $a->format('Y-m-d'), 'to' => $a->modify('+'.($step - 1).' days')->format('Y-m-d')];
            $label = $step > 56 ? $a->format('Y') : $this->label($a->format('Y-m-01'), 'MONTH');
            if ($months && end($months)['label'] === $label) {
                $months[count($months) - 1]['span']++;
            } else {
                $months[] = ['label' => $label, 'span' => 1];
            }
        }

        return ['cells' => $cells, 'months' => $months, 'cellName' => $name];
    }

    // --- Excel ------------------------------------------------------------------------------------

    private function sheetGantt(array $d): void
    {
        $this->widths([8, 70, 9, 12, 10, 10, 13, 13, 10, 22, 13]);
        $this->row(['Nº', 'Partida', 'Unidad', 'Cantidad', 'Cuadrillas', 'Días', 'Inicio', 'Fin', 'Holgura', 'Predecesoras', 'Fin línea base'], 'head');
        foreach ($d['rows'] as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $this->row([$r['number'], $r['description'], '', '', '', '', $this->date($r['start']), $this->date($r['finish'])], 'bold');

                continue;
            }
            $this->row([$r['number'], $r['description'], (string) $r['unit_code'], (float) $r['quantity'], (float) $r['crews'], $r['days'],
                $this->date($r['start']), $this->date($r['finish']), $r['float'], self::predecessors($r['predecessors']), $this->date($r['baseline']['finish'] ?? null)]);
        }
    }

    /** Predecesoras en notación corta: 3FC, 5CC+2, 7FC50%. */
    public static function predecessors(iterable $list): string
    {
        $out = [];
        foreach ($list as $x) {
            $pct = $x['type'] === 'FS' && (float) $x['pct'] < 100 ? rtrim(rtrim((string) $x['pct'], '0'), '.').'%' : '';
            $out[] = $x['number'].($x['type'] === 'FS' ? 'FC' : 'CC').$pct.($x['lag'] ? sprintf('%+d', $x['lag']) : '');
        }

        return implode(', ', $out);
    }

    private function sheetCashflow(Project $p, array $d, array $labels): void
    {
        $keys = array_keys($labels);
        $this->widths([8, 60, 16, ...array_fill(0, count($keys), 14)]);
        $cur = $p->currency_code === 'USD' ? 'US$' : 'Bs.';
        $this->row(['Nº', 'Partida', "Total {$cur}", ...array_values($labels)], 'head');
        foreach ($d['rows'] as $r) {
            $amounts = (array) $r['amounts'];
            $this->row([$r['number'], $r['description'], (float) $r['total'], ...array_map(fn ($k) => isset($amounts[$k]) ? (float) $amounts[$k] : '', $keys)],
                $r['row_type'] === 'CHAPTER' ? 'bold' : 'normal');
        }
        $this->row([]);
        $col = fn (string $f) => array_map(fn ($x) => isset($x[$f]) ? (float) $x[$f] : '', $d['periods']);
        $this->row(['', 'Desembolso del período', (float) $d['total'], ...$col('amount')], 'bold');
        $this->row(['', '% del período', '', ...$col('pct')]);
        $this->row(['', 'Acumulado', '', ...$col('cumulative')], 'bold');
        $this->row(['', '% acumulado', '', ...$col('cumulativePct')]);
        if ($b = $d['baseline']) {
            $this->row(['', "Acumulado línea base «{$b['name']}»", (float) $b['total'], ...$col('baseCumulative')]);
            $this->row(['', '% acumulado línea base', '', ...$col('baseCumulativePct')]);
        }
        if ($a = $d['actual']) {
            $this->row(['', 'Valuado acumulado (real)', (float) $a['total'], ...$col('actualCumulative')], 'bold');
            $this->row(['', '% valuado acumulado', '', ...$col('actualCumulativePct')]);
        }
        $this->row([]);
        $this->row(['', 'Montos sin IVA, repartidos por igual entre los días laborables de cada partida.']);
    }

    private function sheetResources(array $d, array $labels): void
    {
        $this->widths([14, 16, 50, 12, 10, ...array_fill(0, count($labels), 11)]);
        $this->row(['Tipo', 'Código', 'Descripción', 'Días totales', 'Máximo', ...array_values($labels)], 'head');
        $types = ['LABOR' => 'Mano de obra', 'EQUIPMENT' => 'Equipos'];
        foreach ($types as $type => $name) {
            $t = $d['totals'][$type];
            if (! $t['days']) {
                continue;
            }
            $this->row([$name, '', 'Total simultáneo por período (máximo)', (float) $t['days'], (float) $t['peak'], ...array_map(fn ($v) => (float) $v['peak'], $t['values'])], 'bold');
            foreach ($d['rows'] as $r) {
                if ($r['input_type'] === $type) {
                    $this->row([$name, $r['code'], $r['description'], (float) $r['days'], (float) $r['peak'], ...array_map(fn ($v) => $v['peak'] ? (float) $v['peak'] : '', $r['values'])]);
                }
            }
        }
        $this->row([]);
        $this->row(['', '', 'Por período: el máximo de personas o equipos que coinciden en un mismo día.']);
    }
}
