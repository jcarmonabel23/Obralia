<?php

namespace App\Services\Apu;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Análisis de precio unitario (APU):
 *
 *   Materiales (por unidad)  = Σ cantidad × costo × (1 + desperdicio %)
 *   Equipos    (por día)     = Σ cantidad × costo × depreciación          → por unidad: ÷ rendimiento
 *   Mano de obra (por día)   = Σ cantidad × salario                        (base)
 *                             + base × prestaciones sociales %            (FCAS)
 *                             + Σ bonos por trabajador (cantidad × bono)   → por unidad: ÷ rendimiento
 *   Costo directo            = materiales + equipos + mano de obra
 *   Administración           = costo directo × % administración
 *   Utilidad                 = (costo directo + administración) × % utilidad
 *   Financiamiento           = (costo directo + administración + utilidad) × % financiamiento
 *   Precio unitario          = suma de lo anterior
 *
 * Con round_intermediate cada línea y cada subtotal se redondean a 2 decimales antes de sumarse.
 * Todos los montos llegan ya convertidos a la moneda del cálculo. Aritmética decimal exacta.
 */
final class ApuCalculator
{
    /**
     * @param  array{yield: string|float, materials: list<array>, equipment: list<array>, labor: list<array>}  $item
     *   materials: [code, description, unit, quantity, price, waste_pct]
     *   equipment: [code, description, unit, quantity, price, depreciation]
     *   labor:     [code, description, quantity, price]   (price = salario diario)
     * @param  array{social_benefits_pct, admin_pct, utility_pct, financing_pct, hours_per_day, round_intermediate, unit_price_decimals, bonuses: list<array{name, amount, salary_limit}>}  $p
     */
    public function calculate(array $item, array $p): array
    {
        $round = (bool) ($p['round_intermediate'] ?? true);
        $r = fn (BigDecimal $v) => $round ? $v->toScale(2, RoundingMode::HALF_UP) : $v;
        $out = fn (BigDecimal $v, int $s = 4) => (string) $v->toScale($s, RoundingMode::HALF_UP);
        $d = fn ($v) => BigDecimal::of((string) ($v ?? 0));
        $pct = fn ($v) => $d($v)->dividedBy(100, 10, RoundingMode::HALF_UP);

        $yield = $d($item['yield']);
        if ($yield->isLessThanOrEqualTo(0)) {
            $yield = BigDecimal::one();
        }

        // Materiales
        $materials = [];
        $matTotal = BigDecimal::zero();
        foreach ($item['materials'] as $m) {
            $total = $r($d($m['quantity'])->multipliedBy($d($m['price']))->multipliedBy(BigDecimal::one()->plus($pct($m['waste_pct'] ?? 0))));
            $matTotal = $matTotal->plus($total);
            $materials[] = $m + ['total' => $out($total)];
        }

        // Equipos
        $equipment = [];
        $equDay = BigDecimal::zero();
        foreach ($item['equipment'] as $e) {
            $total = $r($d($e['quantity'])->multipliedBy($d($e['price']))->multipliedBy($d($e['depreciation'] ?? 1)));
            $equDay = $equDay->plus($total);
            $equipment[] = $e + ['total' => $out($total)];
        }

        // Mano de obra
        $labor = [];
        $labBase = BigDecimal::zero();
        $workers = BigDecimal::zero();
        foreach ($item['labor'] as $l) {
            $total = $r($d($l['quantity'])->multipliedBy($d($l['price'])));
            $labBase = $labBase->plus($total);
            $workers = $workers->plus($d($l['quantity']));
            $labor[] = $l + ['total' => $out($total)];
        }
        $benefits = $r($labBase)->multipliedBy($pct($p['social_benefits_pct']));
        $bonuses = [];
        $bonusTotal = BigDecimal::zero();
        foreach ($p['bonuses'] ?? [] as $b) {
            $eligible = BigDecimal::zero();
            foreach ($item['labor'] as $l) {
                if ($b['salary_limit'] === null || $d($l['price'])->isLessThanOrEqualTo($d($b['salary_limit']))) {
                    $eligible = $eligible->plus($d($l['quantity']));
                }
            }
            $amount = $eligible->multipliedBy($d($b['amount']));
            if ($amount->isPositive()) {
                $bonusTotal = $bonusTotal->plus($r($amount));
                $bonuses[] = ['name' => $b['name'], 'workers' => $out($eligible, 4), 'amount' => $out($d($b['amount'])), 'total' => $out($r($amount))];
            }
        }
        $labDay = $r($labBase)->plus($r($benefits))->plus($bonusTotal);

        $matUnit = $r($matTotal);
        $equUnit = $r($equDay->dividedBy($yield, 10, RoundingMode::HALF_UP));
        $labUnit = $r($labDay->dividedBy($yield, 10, RoundingMode::HALF_UP));
        $direct = $matUnit->plus($equUnit)->plus($labUnit);
        $admin = $r($direct->multipliedBy($pct($p['admin_pct'])));
        $utility = $r($direct->plus($admin)->multipliedBy($pct($p['utility_pct'])));
        $financing = $r($direct->plus($admin)->plus($utility)->multipliedBy($pct($p['financing_pct'] ?? 0)));
        $decimals = (int) ($p['unit_price_decimals'] ?? 2);
        $unitPrice = $direct->plus($admin)->plus($utility)->plus($financing)->toScale($decimals, RoundingMode::HALF_UP);

        $hours = $d($p['hours_per_day'] ?? 8);
        $manHours = $workers->multipliedBy($hours)->dividedBy($yield, 4, RoundingMode::HALF_UP);

        $warnings = [];
        if (! $item['materials'] && ! $item['equipment'] && ! $item['labor']) {
            $warnings[] = 'La partida no tiene insumos.';
        }

        return [
            'yield' => $out($yield, 6),
            'materials' => $materials,
            'materialsUnit' => $out($matUnit),
            'equipment' => $equipment,
            'equipmentDay' => $out($equDay),
            'equipmentUnit' => $out($equUnit),
            'labor' => $labor,
            'laborBase' => $out($labBase),
            'socialBenefitsPct' => (string) $p['social_benefits_pct'],
            'socialBenefits' => $out($r($benefits)),
            'bonuses' => $bonuses,
            'bonusesTotal' => $out($bonusTotal),
            'laborDay' => $out($labDay),
            'laborUnit' => $out($labUnit),
            'directCost' => $out($direct),
            'adminPct' => (string) $p['admin_pct'],
            'admin' => $out($admin),
            'utilityPct' => (string) $p['utility_pct'],
            'utility' => $out($utility),
            'financingPct' => (string) ($p['financing_pct'] ?? 0),
            'financing' => $out($financing),
            'unitPrice' => (string) $unitPrice,
            'manHoursPerUnit' => (string) $manHours,
            'warnings' => $warnings,
        ];
    }
}
