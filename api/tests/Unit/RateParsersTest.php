<?php

namespace Tests\Unit;

use App\Services\Rates\BcvProvider;
use App\Services\Rates\DolarApiProvider;
use Tests\TestCase;

class RateParsersTest extends TestCase
{
    public function test_bcv_html(): void
    {
        $html = '<div id="euro"><strong> 1.090,12 </strong></div><div id="dolar"><div class="col"><span>USD</span></div>'
            .'<div class="col-sm-6 centrado"><strong> 939,55810000 </strong></div></div>'
            .'<div class="pull-right dinpro center">Fecha Valor: <span class="date-display-single" property="dc:date" content="2026-12-15T00:00:00-04:00">Martes, 15 Diciembre  2026</span></div>';
        $q = BcvProvider::parse($html);
        $this->assertSame('BCV', $q->type);
        $this->assertSame('939.55810000', $q->rate);
        $this->assertSame('2026-12-15', $q->date);
    }

    public function test_bcv_numbers(): void
    {
        $this->assertSame('1234.56', BcvProvider::number('1.234,56'));
        $this->assertSame('36.5', BcvProvider::number('36.5'));
        $this->expectException(\RuntimeException::class);
        BcvProvider::number('0,00');
    }

    public function test_bcv_without_rate_fails(): void
    {
        $this->expectException(\RuntimeException::class);
        BcvProvider::parse('<html>mantenimiento</html>');
    }

    public function test_dolarapi(): void
    {
        $quotes = DolarApiProvider::parse([
            ['fuente' => 'oficial', 'nombre' => 'Oficial', 'promedio' => 939.5581, 'fechaActualizacion' => '2026-12-14T21:00:00.000Z'],
            ['fuente' => 'paralelo', 'nombre' => 'Paralelo', 'promedio' => 1084.47011, 'fechaActualizacion' => '2026-12-14T15:00:00.000Z'],
            ['fuente' => 'bitcoin', 'promedio' => 1],
        ]);
        $this->assertCount(1, $quotes); // la paralela se ignora: solo se usa la tasa oficial
        $this->assertSame('BCV', $quotes[0]->type);
        $this->assertSame('939.55810000', $quotes[0]->rate);
        $this->assertSame('2026-12-14', $quotes[0]->date); // 21:00 UTC = 17:00 Caracas
    }
}
