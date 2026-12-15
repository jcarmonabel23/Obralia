<?php

namespace Tests\Unit;

use App\Services\Apu\ApuCalculator;
use PHPUnit\Framework\TestCase;

class ApuCalculatorTest extends TestCase
{
    private function params(array $over = []): array
    {
        return array_merge([
            'social_benefits_pct' => 325, 'admin_pct' => 18, 'utility_pct' => 12, 'financing_pct' => 0,
            'hours_per_day' => 8, 'round_intermediate' => true, 'unit_price_decimals' => 2, 'bonuses' => [],
        ], $over);
    }

    /** Ejemplo de referencia: CD 129,06; adm 18 % 23,23; utilidad 12 % 18,27 → 170,56. */
    public function test_reproduce_reference_example(): void
    {
        $r = (new ApuCalculator)->calculate([
            'yield' => 10,
            'materials' => [['quantity' => 1, 'price' => '57.60', 'waste_pct' => 0]],
            'equipment' => [['quantity' => 1, 'price' => '132.69', 'depreciation' => 1]],
            'labor' => [['quantity' => 1, 'price' => '136.92']],
        ], $this->params());

        $this->assertSame('57.6000', $r['materialsUnit']);
        $this->assertSame('13.2700', $r['equipmentUnit']);
        $this->assertSame('58.1900', $r['laborUnit']);
        $this->assertSame('129.0600', $r['directCost']);
        $this->assertSame('23.2300', $r['admin']);
        $this->assertSame('18.2700', $r['utility']);
        $this->assertSame('170.56', $r['unitPrice']);
    }

    public function test_waste_depreciation_and_bonuses(): void
    {
        $r = (new ApuCalculator)->calculate([
            'yield' => 4,
            'materials' => [['quantity' => 2, 'price' => 10, 'waste_pct' => 5]],          // 21,00
            'equipment' => [['quantity' => 1, 'price' => 1000, 'depreciation' => '0.002']], // 2,00/día
            'labor' => [['quantity' => 2, 'price' => 20], ['quantity' => 1, 'price' => 100]], // 140/día
        ], $this->params(['social_benefits_pct' => 100, 'admin_pct' => 0, 'utility_pct' => 0,
            'bonuses' => [['name' => 'Alimentación', 'amount' => '1.50', 'salary_limit' => 50]]]));

        $this->assertSame('21.0000', $r['materialsUnit']);
        $this->assertSame('0.5000', $r['equipmentUnit']);
        $this->assertSame('3.0000', $r['bonusesTotal']); // solo 2 trabajadores bajo el límite
        $this->assertSame('283.0000', $r['laborDay']);   // 140 + 140 + 3
        $this->assertSame('70.7500', $r['laborUnit']);
        $this->assertSame('92.25', $r['unitPrice']);
        $this->assertSame('6.0000', $r['manHoursPerUnit']);
    }

    public function test_zero_yield_falls_back_to_one_and_warns_when_empty(): void
    {
        $r = (new ApuCalculator)->calculate(['yield' => 0, 'materials' => [], 'equipment' => [], 'labor' => []], $this->params());
        $this->assertSame('0.00', $r['unitPrice']);
        $this->assertNotEmpty($r['warnings']);
    }
}
