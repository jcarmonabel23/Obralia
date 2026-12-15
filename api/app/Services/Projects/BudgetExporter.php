<?php

namespace App\Services\Projects;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\Project;
use App\Models\Signature;
use App\Support\Export\WritesDocuments;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** Presupuesto, análisis de precios e insumos en PDF y Excel. */
final class BudgetExporter
{
    use WritesDocuments;

    private const TITLES = ['budget' => 'Presupuesto', 'apu' => 'Análisis de precios unitarios', 'inputs' => 'Insumos de la obra'];

    /** Tope de análisis por PDF: más allá, el documento tarda demasiado; en Excel no hay tope. */
    private const MAX_PDF_APUS = 300;

    private const TYPE_NAMES = ['MATERIAL' => 'Materiales', 'EQUIPMENT' => 'Equipos', 'LABOR' => 'Mano de obra'];

    public function __construct(private BudgetService $budget) {}

    public function download(Project $p, string $doc, string $format, bool $vat, ?string $itemId = null): Response
    {
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $p->code).'-'.['budget' => 'presupuesto', 'apu' => 'apu', 'inputs' => 'insumos'][$doc].'.'.$format;

        return $format === 'pdf' ? $this->pdf($p, $doc, $vat, $itemId, $name) : $this->xlsx($p, $doc, $vat, $itemId, $name);
    }

    /** @return list<array{item: BudgetItem, number: int, apu: array}> */
    private function apus(Project $p, ?string $itemId): array
    {
        $items = BudgetItem::where('project_id', $p->id)->original()->where('row_type', 'ITEM')->orderBy('position')->get();
        $lines = $this->budget->linesByItem($p, $itemId ? [$itemId] : null);
        $out = [];
        foreach ($items as $i => $it) {
            if ($itemId && $it->id !== $itemId) {
                continue;
            }
            $out[] = ['item' => $it, 'number' => $i + 1, 'apu' => $this->budget->apu($p, $it, $lines->get($it->id, collect()))];
        }
        if (! $out) {
            throw ApiException::unprocessable('EMPTY', 'El presupuesto no tiene partidas para imprimir.');
        }

        return $out;
    }

    // --- PDF --------------------------------------------------------------------------------------

    private function pdf(Project $p, string $doc, bool $vat, ?string $itemId, string $name): Response
    {
        $data = ['p' => $p, 'company' => $p->company, 'vat' => $vat, 'title' => $doc === 'budget' && $p->budget_title ? $p->budget_title : self::TITLES[$doc],
            'symbol' => $p->currency_code === 'USD' ? 'US$' : 'Bs.', 'signatures' => Signature::where('is_active', true)->orderBy('position')->limit(6)->get()];
        $data += match ($doc) {
            'budget' => ['b' => $this->budget->budget($p)],
            'apu' => ['apus' => $this->apus($p, $itemId)],
            'inputs' => ['x' => $this->budget->explosion($p), 'types' => self::TYPE_NAMES],
        };
        if ($doc === 'apu' && count($data['apus']) > self::MAX_PDF_APUS) {
            throw ApiException::unprocessable('TOO_MANY_APUS', 'El presupuesto tiene más de '.self::MAX_PDF_APUS.' partidas. Descargue los análisis en Excel o uno por uno.');
        }

        return $this->pdfResponse("exports.{$doc}", $data, $name);
    }

    // --- Excel ------------------------------------------------------------------------------------

    private function xlsx(Project $p, string $doc, bool $vat, ?string $itemId, string $name): BinaryFileResponse
    {
        $path = $this->openXlsx();
        $cur = $p->currency_code === 'USD' ? 'US$' : 'Bs.';
        $this->row([$p->company->legal_name ?? $p->company->name], 'title');
        $this->row(["Obra {$p->code}: {$p->name}"], 'bold');
        $this->row([self::TITLES[$doc]." en {$cur}".($p->budget_rate ? " · Tasa {$p->rate_type} Bs. {$p->budget_rate} por US$" : '')]);
        $this->row([]);
        match ($doc) {
            'budget' => $this->sheetBudget($p, $vat),
            'apu' => $this->sheetApu($p, $itemId),
            'inputs' => $this->sheetInputs($p),
        };

        return $this->xlsxResponse($path, $name);
    }

    private function sheetBudget(Project $p, bool $vat): void
    {
        $b = $this->budget->budget($p);
        $this->widths([8, 14, 16, 70, 9, 14, 16, 18]);
        $this->row(['Nº', 'Código', 'COVENIN', 'Descripción', 'Unidad', 'Cantidad', 'Precio unitario', 'Total'], 'head');
        $totals = array_column($b['chapters'], 'total', 'id');
        foreach ($b['items'] as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $this->row([$r['number'], '', '', $r['description'], '', '', '', (float) ($totals[$r['id']] ?? 0)], 'bold');
            } else {
                $this->row([$r['alt_number'] ?: (int) $r['number'], $r['code'], $r['covenin_code'], $r['description'], $r['unit_code'], (float) $r['quantity'], (float) $r['unit_price'], (float) $r['total']]);
            }
        }
        $t = $b['totals'];
        $this->row([]);
        $this->row(['', '', '', '', '', '', $vat ? 'Subtotal' : 'Total sin IVA', (float) $t['subtotal']], 'bold');
        if ($vat) {
            $this->row(['', '', '', '', '', '', 'IVA '.(float) $t['vatPct'].' %', (float) $t['vat']], 'bold');
            $this->row(['', '', '', '', '', '', 'Total', (float) $t['total']], 'bold');
        }
    }

    private function sheetApu(Project $p, ?string $itemId): void
    {
        $this->widths([16, 70, 9, 14, 16, 14, 18]);
        foreach ($this->apus($p, $itemId) as ['item' => $it, 'number' => $n, 'apu' => $a]) {
            $this->row([$it->alt_number ?: $n, trim("{$it->code} {$it->covenin_code}").' · '.$it->description, $it->unit_code, 'Cantidad', (float) $it->quantity, 'Rendimiento', (float) $it->yield], 'head');
            $f = fn ($v) => (float) $v;
            $this->row(['Materiales', '', 'Unidad', 'Cantidad', 'Costo', 'Desperdicio %', 'Total'], 'bold');
            foreach ($a['materials'] as $l) {
                $this->row([$l['code'], $l['description'], $l['unit'], $f($l['quantity']), $f($l['price']), $f($l['waste_pct']), $f($l['total'])]);
            }
            $this->row(['', 'Total materiales por unidad', '', '', '', '', $f($a['materialsUnit'])], 'bold');
            $this->row(['Equipos', '', 'Unidad', 'Cantidad', 'Costo', 'Depreciación', 'Total'], 'bold');
            foreach ($a['equipment'] as $l) {
                $this->row([$l['code'], $l['description'], $l['unit'], $f($l['quantity']), $f($l['price']), $f($l['depreciation']), $f($l['total'])]);
            }
            $this->row(['', 'Total equipos por unidad', '', '', '', '', $f($a['equipmentUnit'])], 'bold');
            $this->row(['Mano de obra', '', '', 'Cantidad', 'Salario', '', 'Total'], 'bold');
            foreach ($a['labor'] as $l) {
                $this->row([$l['code'], $l['description'], $l['unit'], $f($l['quantity']), $f($l['price']), '', $f($l['total'])]);
            }
            $this->row(['', 'Prestaciones sociales '.$f($a['socialBenefitsPct']).' %', '', '', '', '', $f($a['socialBenefits'])]);
            foreach ($a['bonuses'] as $b) {
                $this->row(['', $b['name'], '', $f($b['workers']), $f($b['amount']), '', $f($b['total'])]);
            }
            $this->row(['', 'Total mano de obra por unidad', '', '', '', '', $f($a['laborUnit'])], 'bold');
            $this->row(['', 'Costo directo', '', '', '', '', $f($a['directCost'])], 'bold');
            $this->row(['', 'Administración y gastos generales '.$f($a['adminPct']).' %', '', '', '', '', $f($a['admin'])]);
            $this->row(['', 'Utilidad e imprevistos '.$f($a['utilityPct']).' %', '', '', '', '', $f($a['utility'])]);
            if ($f($a['financing']) > 0) {
                $this->row(['', 'Financiamiento '.$f($a['financingPct']).' %', '', '', '', '', $f($a['financing'])]);
            }
            $this->row(['', 'Precio unitario calculado', '', '', '', '', $f($a['unitPrice'])], 'bold');
            if ($a['assumedPrice'] !== null) {
                $this->row(['', 'Precio unitario asumido', '', '', '', '', $f($a['assumedPrice'])], 'bold');
            }
            $this->row([]);
        }
    }

    private function sheetInputs(Project $p): void
    {
        $x = $this->budget->explosion($p);
        $this->widths([14, 16, 60, 10, 16, 14, 10, 18, 12]);
        $this->row(['Tipo', 'Código', 'Descripción', 'Unidad', 'Cantidad', 'Precio', 'Moneda', 'Total', 'Incidencia %'], 'head');
        foreach ($x['data'] as $r) {
            $this->row([self::TYPE_NAMES[$r['input_type']], $r['code'], $r['description'], $r['input_type'] === 'MATERIAL' ? $r['unit_code'] : 'DÍA',
                (float) $r['quantity'], (float) $r['price'], $r['currency_code'], (float) $r['total'], (float) $r['incidence']]);
        }
        $this->row(['', '', '', '', '', '', 'Total', (float) $x['totals']['ALL'], ''], 'bold');
    }
}
