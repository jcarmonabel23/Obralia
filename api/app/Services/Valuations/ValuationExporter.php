<?php

namespace App\Services\Valuations;

use App\Models\ChangeOrder;
use App\Models\Escalation;
use App\Models\Project;
use App\Models\Signature;
use App\Models\Valuation;
use App\Support\Export\WritesDocuments;
use Symfony\Component\HttpFoundation\Response;

/** Carátula y detalle de una valuación, mediciones y actas de modificación de la obra, en PDF y Excel. */
final class ValuationExporter
{
    use WritesDocuments;

    public function __construct(private ValuationService $valuations, private MeasurementService $measurements, private ChangeOrderService $orders, private EscalationService $escalations, private ClosingService $closings) {}

    private function file(Project $p, string $what, string $format): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $p->code).'-'.$what.'.'.$format;
    }

    private function common(Project $p): array
    {
        return [
            'p' => $p, 'company' => $p->company, 'symbol' => $p->currency_code === 'USD' ? 'US$' : 'Bs.',
            'signatures' => Signature::where('is_active', true)->orderBy('position')->limit(6)->get(),
            'bases' => ValuationService::DEDUCTION_BASES,
        ];
    }

    public function valuation(Project $p, Valuation $v, string $doc, string $format): Response
    {
        $d = $this->valuations->detail($p, $v);
        $title = $doc === 'cover' ? 'Carátula de valuación' : 'Detalle de valuación';
        $name = $this->file($p, 'valuacion-'.$v->number.($doc === 'cover' ? '-caratula' : '-detalle'), $format);
        if ($format === 'pdf') {
            return $this->pdfResponse("exports.valuation-{$doc}", $this->common($p) + ['title' => $title, 'd' => $d, 'v' => $v, 'docDate' => $v->valuation_date],
                $name, $doc === 'cover' ? 'portrait' : 'landscape');
        }

        $path = $this->openXlsx();
        $vv = $d['valuation'];
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row([$vv['title'].' · período del '.$v->period_start->format('d/m/Y').' al '.$v->period_end->format('d/m/Y').' · '.($v->currency_code === 'USD' ? 'US$' : 'Bs.')
            .($v->status === 'APPROVED' ? '' : ' · NO APROBADA')]);
        $this->row([]);
        $this->widths([8, 14, 60, 8, 14, 14, 14, 14, 14, 14, 9, 16, 16]);
        $this->row(['Nº', 'Código', 'Descripción', 'Unidad', 'Precio unitario', 'Contratado', 'Anterior', 'Esta valuación', 'Acumulado', 'Por ejecutar', '% ejecutado', 'Monto esta valuación', 'Monto acumulado'], 'head');
        $f = fn ($x) => $x === null ? null : (float) $x;
        foreach ($d['rows'] as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $this->row([$r['number'], '', $r['description']], 'bold');

                continue;
            }
            $this->row([$r['number'], $r['code'] ?? '', $r['description'], $r['unit_code'] ?? '', $f($r['unit_price']), $f($r['budget']), $f($r['previous']),
                $f($r['quantity']), $f($r['accumulated']), $f($r['remaining']), $f($r['pct']), $f($r['amount']), $f($r['accumulatedAmount'])]);
        }
        $this->row([]);
        foreach ($this->coverLines($d) as [$label, $value]) {
            $this->row(['', '', $label, '', '', '', '', '', '', '', '', $f($value)], $label === 'Total a pagar' ? 'bold' : 'normal');
        }

        return $this->xlsxResponse($path, $name);
    }

    public function changeOrder(Project $p, ChangeOrder $c, string $format): Response
    {
        $d = $this->orders->detail($p, $c);
        $name = $this->file($p, 'acta-modificacion-'.$c->number, $format);
        if ($format === 'pdf') {
            return $this->pdfResponse('exports.change-order', $this->common($p) + ['title' => 'Acta de modificación de obra', 'd' => $d, 'docDate' => $c->order_date], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $o = $d['order'];
        $s = $d['summary'];
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row([$o['name'].' · '.$o['title'].' · '.$c->order_date->format('d/m/Y').' · '.($p->currency_code === 'USD' ? 'US$' : 'Bs.')
            .($c->status === 'APPROVED' ? '' : ' · NO APROBADA')]);
        if ($o['reason']) {
            $this->row(['Justificación: '.$o['reason']]);
        }
        $this->row([]);
        $this->widths([8, 14, 60, 8, 14, 14, 14, 14, 14, 16]);
        $this->row(['Nº', 'Código', 'Descripción', 'Unidad', 'Precio unitario', 'Contratado', 'Variación', 'Nueva cantidad', 'Valuado', 'Monto'], 'head');
        $f = fn ($x) => $x === null ? null : (float) $x;
        $lines = collect($d['rows'])->where('row_type', 'ITEM')->filter(fn ($r) => (float) $r['change'] != 0);
        foreach (['INCREASE' => 'Aumentos', 'DECREASE' => 'Disminuciones', 'EXTRA' => 'Obras extras'] as $kind => $label) {
            $rows = $lines->where('kind', $kind);
            if ($rows->isEmpty()) {
                continue;
            }
            $this->row(['', '', mb_strtoupper($label)], 'bold');
            foreach ($rows as $r) {
                $this->row([$r['number'], $r['code'] ?? '', $r['description'], $r['unit_code'] ?? '', $f($r['unit_price']), $kind === 'EXTRA' ? null : $f($r['contracted']),
                    $f($r['change']), $f($r['after']), $f($r['valued']), $f($r['amount'])]);
            }
        }
        $this->row([]);
        foreach ([['Contrato original', $s['original']], ['Modificaciones aprobadas anteriores', $s['previousChanges']], ['Contrato antes de esta acta', $s['before']],
            ['Aumentos', $s['increases']], ['Disminuciones', $s['decreases']], ['Obras extras', $s['extras']], ['Variación de esta acta', $s['net']],
            ['Contrato modificado', $s['after']]] as [$label, $value]) {
            $this->row(['', '', $label, '', '', '', '', '', '', $f($value)], $label === 'Contrato modificado' ? 'bold' : 'normal');
        }

        return $this->xlsxResponse($path, $name);
    }

    public function escalation(Project $p, Escalation $e, string $format): Response
    {
        $d = $this->escalations->detail($p, $e);
        $name = $this->file($p, 'reconsideracion-'.$e->number, $format);
        if ($format === 'pdf') {
            return $this->pdfResponse('exports.escalation', $this->common($p) + ['title' => 'Reconsideración de precios', 'd' => $d, 'docDate' => $e->escalation_date], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $h = $d['escalation'];
        $s = $d['summary'];
        $f = fn ($x) => $x === null ? null : (float) $x;
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row([$h['name'].' · '.$h['methodLabel'].' · '.$h['valuation']['name'].' · '.$e->escalation_date->format('d/m/Y').' · '.($p->currency_code === 'USD' ? 'US$' : 'Bs.')
            .($e->status === 'APPROVED' ? '' : ' · NO APROBADA')]);
        $this->row([]);
        if ($e->method === 'POLYNOMIAL') {
            $this->row(['Índices: base '.EscalationService::monthName($h['base_month']).', ejecución '.EscalationService::monthName($h['current_month'])]);
            $this->widths([10, 40, 14, 16, 14, 14, 16]);
            $this->row(['Código', 'Familia', 'Coeficiente', 'Monto valuado', 'Índice base', 'Índice actual', 'Variación'], 'head');
            foreach ($d['families'] as $x) {
                $this->row([$x['code'] ?? '', $x['description'], $f($x['coefficient']), $f($x['amount']), $f($x['base_value']), $f($x['current_value']), $f($x['variation'])]);
            }
        } else {
            if ($e->method === 'INPUTS') {
                $this->widths([12, 60, 8, 8, 14, 14, 14]);
                $this->row(['Código', 'Insumo', 'Unidad', 'Moneda', 'Cantidad usada', 'Precio base', 'Precio nuevo'], 'head');
                foreach ($d['inputs'] as $x) {
                    $this->row([$x['code'], $x['description'], $x['unit_code'] ?? '', $x['currency_code'], $f($x['quantity']), $f($x['base_value']), $f($x['current_value'])]);
                }
                $this->row([]);
            } else {
                $this->row(['Tasa del presupuesto: '.$h['base_rate'].' · tasa de ejecución: '.$h['current_rate']]);
                $this->widths([12, 60, 8, 14, 14, 14, 14, 14]);
            }
            $this->row(['Nº', 'Partida', 'Unidad', 'Cantidad valuada', 'Precio contrato', 'Precio reconsiderado', 'Monto valuado', 'Variación'], 'head');
            foreach ($d['items'] as $x) {
                $this->row([$x['code'], $x['description'], $x['unit_code'] ?? '', $f($x['quantity']), $f($x['base_value']), $f($x['current_value']), $f($x['amount']), $f($x['variation'])]);
            }
        }
        $this->row([]);
        foreach ([['Monto valuado', $s['valued']], ['Variación de precios sobre lo valuado', $s['gross']],
            ['Menos: parte cubierta por el anticipo', '-'.$s['advanceShare']], ['Reconsideración a reconocer', $s['variation']]] as [$label, $value]) {
            $this->row(['', $label, '', '', '', '', $f($value)], $label === 'Reconsideración a reconocer' ? 'bold' : 'normal');
        }

        return $this->xlsxResponse($path, $name);
    }

    /** Cuadro de cierre (PDF o Excel) o acta de terminación (PDF). */
    public function closing(Project $p, string $doc, string $format): Response
    {
        $d = $this->closings->detail($p);
        if ($doc === 'act' && ! $d['closing']) {
            throw \App\Exceptions\ApiException::conflict('NO_CLOSING', 'Inicie el cierre de la obra para emitir su acta.');
        }
        $date = $d['closing'] ? \Illuminate\Support\Carbon::parse($d['closing']['closing_date']) : now();
        $name = $this->file($p, $doc === 'act' ? 'acta-terminacion' : 'cuadro-cierre', $format);
        if ($format === 'pdf') {
            return $doc === 'act'
                ? $this->pdfResponse('exports.closing-act', $this->common($p) + ['title' => 'Acta de terminación y cierre de obra', 'd' => $d, 'docDate' => $date], $name)
                : $this->pdfResponse('exports.closing-table', $this->common($p) + ['title' => 'Cuadro de cierre de obra', 'd' => $d, 'docDate' => $date], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $f = fn ($x) => $x === null ? null : (float) $x;
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row(['Cuadro de cierre · '.$date->format('d/m/Y').' · '.($p->currency_code === 'USD' ? 'US$' : 'Bs.').' sin IVA'
            .(($d['closing']['status'] ?? null) === 'APPROVED' ? '' : ' · NO APROBADO')]);
        $this->row([]);
        $this->widths([8, 60, 8, 12, 12, 12, 12, 12, 12, 14, 14, 14]);
        $this->row(['Nº', 'Descripción', 'Unidad', 'Precio', 'Original', 'Modificación', 'Contratado', 'Valuado', 'Pendiente', 'Monto contratado', 'Monto valuado', 'No ejecutado'], 'head');
        foreach ($d['rows'] as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $this->row([$r['number'], $r['description']], 'bold');

                continue;
            }
            $this->row([$r['number'], $r['description'], $r['unit_code'] ?? '', $f($r['unit_price']), $f($r['original']), $f($r['changes']), $f($r['contracted']),
                $f($r['valued']), $f($r['pending']), $f($r['contracted_amount']), $f($r['valued_amount']), $f($r['pending_amount'])]);
        }
        $s = $d['summary'];
        $this->row([]);
        $lines = [['Contrato original', $s['original']], ['Aumentos', $s['increases']], ['Disminuciones', $s['decreases']], ['Obras extras', $s['extras']],
            ['Contrato modificado', $s['contract']], ['Valuado', $s['valued']], ['Obra no ejecutada', $s['unexecuted']], ['Reconsideraciones aprobadas', $s['escalations']],
            ['Total reconocido', $s['recognized']], ['Anticipo recibido', $s['advanceReceived']], ['Anticipo amortizado', $s['advanceAmortized']], ['Anticipo por amortizar', $s['advancePending']]];
        foreach ($s['retentions'] as $x) {
            $lines[] = [$x['name'].' (acumulada)', $x['amount']];
        }
        $lines[] = ['Saldo de la liquidación', $s['balance']];
        foreach ($lines as [$label, $value]) {
            $this->row(['', $label, '', '', '', '', '', '', '', '', '', $f($value)], in_array($label, ['Contrato modificado', 'Total reconocido', 'Saldo de la liquidación'], true) ? 'bold' : 'normal');
        }

        return $this->xlsxResponse($path, $name);
    }

    /** Renglones de la carátula, en orden: [texto, monto]. */
    public function coverLines(array $d): array
    {
        $v = $d['valuation'];
        $out = [['Monto valuado', $v['gross']], ['Amortización del anticipo ('.$this->pct($v['advance_pct']).' %)', '-'.$v['amortization']], ['Neto', $v['net']],
            ['IVA ('.$this->pct($v['vat_pct']).' %)', $v['vat']]];
        foreach ($d['deductions'] as $x) {
            $out[] = [$x['name'].' ('.$this->pct($x['pct']).' % sobre '.ValuationService::DEDUCTION_BASES[$x['base']].')', '-'.$x['amount']];
        }
        $out[] = ['Total a pagar', $v['payable']];

        return $out;
    }

    private function pct(string $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    }

    public function measurements(Project $p, string $format, array $filters): Response
    {
        $rows = $this->measurements->list($p, $filters);
        $summary = collect($this->measurements->summary($p))->where('row_type', 'ITEM')->keyBy('id');
        $groups = collect($rows)->sortBy(fn ($m) => [$summary[$m['budget_item_id']]['number'] ?? '', $m['measured_on']])->groupBy('budget_item_id');
        $name = $this->file($p, 'mediciones', $format);
        if ($format === 'pdf') {
            return $this->pdfResponse('exports.measurements', $this->common($p) + ['title' => 'Mediciones', 'groups' => $groups, 'summary' => $summary], $name, 'landscape');
        }
        $path = $this->openXlsx();
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row(['Mediciones']);
        $this->row([]);
        $this->widths([8, 12, 48, 11, 11, 11, 9, 14, 12]);
        $this->row(['Nº', 'Fecha', 'Descripción', 'Largo', 'Ancho', 'Alto', 'Veces', 'Cantidad', 'Estado'], 'head');
        $f = fn ($x) => $x === null ? null : (float) $x;
        foreach ($groups as $itemId => $ms) {
            $it = $summary[$itemId];
            $this->row([$it['number'], '', $it['description'].' ('.($it['unit_code'] ?? '').')'], 'bold');
            foreach ($ms as $m) {
                $this->row(['', implode('/', array_reverse(explode('-', $m['measured_on']))), $m['description'] ?? '', $f($m['length']), $f($m['width']), $f($m['height']),
                    $f($m['times']), $f($m['quantity']), $m['status'] === 'APPROVED' ? 'Aprobada' : 'Por aprobar']);
            }
            $this->row(['', '', 'Total aprobado', '', '', '', '', $f($it['approved'])], 'bold');
        }

        return $this->xlsxResponse($path, $name);
    }
}
