<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\FamilyIndex;
use App\Models\Input;
use App\Models\InputFamily;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Reconsideraciones. Obra en US$ con una partida de 50 M3 cuyo análisis es solo de materiales: 2 cementos a 10,00
 * (familia CEM) y 1 arena a 5,00 (sin familia), costo directo 25,00 → coeficiente del cemento 0,8. Valuación 1
 * aprobada con 10 M3 y anticipo del 30 %.
 */
class EscalationTest extends ObraliaTestCase
{
    private string $cid;

    private array $s;   // elabora

    private array $s2;  // aprueba

    private string $tpl;

    private string $fam;

    protected function setUp(): void
    {
        parent::setUp();
        $c = $this->company('A');
        $this->cid = $c->id;
        ExchangeRate::create(['rate_date' => '2026-01-02', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        DbContext::forCompany($c->id, function () {
            $book = PriceBook::where('is_default', true)->value('id');
            $f = InputFamily::create(['input_type' => 'MATERIAL', 'code' => 'CEM', 'name' => 'Cemento']);
            FamilyIndex::create(['family_id' => $f->id, 'year' => 2026, 'month' => 1, 'value' => 100]);
            $this->fam = $f->id;
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD', 'family_id' => $f->id]);
            $are = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'ARE', 'description' => 'ARENA', 'unit_code' => 'M3', 'price' => 5, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'CONCRETO', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 1]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $are->id, 'quantity' => 1, 'order_list' => 2]);
            $this->tpl = $t->id;
        });
        $this->s = $this->login($this->user('elabora@test.local', [$c->id => [true, []]])->email);
        $this->s2 = $this->login($this->user('aprueba@test.local', [$c->id => [true, []]])->email);
    }

    /** @return array{0: string, 1: string, 2: string} obra, partida, valuación 1 aprobada */
    private function valued(string $currency = 'USD'): array
    {
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['currency_code' => $currency, 'name' => 'Obra', 'code' => 'OBRA-1', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16])
            ->assertCreated()->json('data.id');
        [$a] = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [['template_id' => $this->tpl, 'quantity' => 50]]])
            ->assertCreated()->json('data.ids');
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/advances/terms", ['advance_pct' => 30])->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/advances", ['received_on' => '2026-01-04', 'amount' => 1000, 'reference' => 'TRF-1'])->assertOk();
        $v1 = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => '2026-01-05', 'period_end' => '2026-01-31'])->assertCreated()->json('data.id');
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/{$v1}/items", ['lines' => [['budget_item_id' => $a, 'quantity' => 10]]])->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/submit")->assertOk();
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v1}/approve")->assertOk();

        return [$pid, $a, $v1];
    }

    private static function round2(BigDecimal $x): string
    {
        return (string) $x->toScale(2, RoundingMode::HALF_UP);
    }

    public function test_polynomial_formula_flow(): void
    {
        [$pid, $a, $v1] = $this->valued();
        $v2 = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_end' => '2026-02-28'])->assertCreated()->json('data.id');

        // Solo valuaciones aprobadas; el diferencial cambiario no aplica a un contrato en US$.
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v2, 'method' => 'POLYNOMIAL'])->assertStatus(422)->assertJsonPath('error.code', 'VALUATION');
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v1, 'method' => 'EXCHANGE'])->assertStatus(422)->assertJsonPath('error.code', 'METHOD');
        $this->as($this->s)->getJson("/api/v1/escalations/{$pid}")->assertOk()->assertJsonPath('data.methods', ['POLYNOMIAL', 'INPUTS'])
            ->assertJsonCount(1, 'data.valuations');

        $e = $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v1, 'method' => 'POLYNOMIAL'])->assertCreated()
            ->assertJsonPath('data.number', 1)->json('data.id');
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v1, 'method' => 'POLYNOMIAL'])->assertStatus(409)->assertJsonPath('error.code', 'ESCALATION_EXISTS');

        // Mismo mes base y de ejecución (enero): sin variación. Cemento 0,8 del costo; la arena sin familia no se ajusta.
        $d = $this->as($this->s)->getJson("/api/v1/escalations/{$pid}/{$e}")->assertOk()->json('data');
        $this->assertSame(['2026-01-01', '2026-01-01', '0.0000'], [$d['escalation']['base_month'], $d['escalation']['current_month'], $d['summary']['gross']]);
        $this->assertSame(['0.8000000000', '0.2000000000'], array_column($d['families'], 'coefficient'));
        $this->assertSame(['NO_FAMILY'], array_column($d['checks'], 'code'));

        // Marzo sin índice: no se puede enviar.
        $d = $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}", ['current_month' => '2026-03-15'])->assertOk()->json('data');
        $this->assertSame('2026-03-01', $d['escalation']['current_month']);
        $this->assertContains('MISSING_INDEX', array_column($d['checks'], 'code'));
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}/{$e}/submit")->assertStatus(422)->assertJsonPath('error.code', 'ESCALATION_INCOMPLETE');

        // Índice 110 en marzo: variación = valuado × 0,8 × 10 %; se descuenta la parte del anticipo amortizado.
        DbContext::forCompany($this->cid, fn () => FamilyIndex::create(['family_id' => $this->fam, 'year' => 2026, 'month' => 3, 'value' => 110]));
        $d = $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}", ['notes' => 'Índices de marzo'])->assertOk()->json('data');
        $s = $d['summary'];
        $gross = BigDecimal::of($s['valued'])->multipliedBy('0.08');
        $this->assertSame(self::round2($gross), self::round2(BigDecimal::of($s['gross'])));
        $share = BigDecimal::of($s['gross'])->multipliedBy($s['amortization'])->dividedBy($s['valued'], 2, RoundingMode::HALF_UP);
        $this->assertSame([self::round2($share), self::round2(BigDecimal::of($s['gross'])->minus($share))],
            [self::round2(BigDecimal::of($s['advanceShare'])), self::round2(BigDecimal::of($s['variation']))]);
        $this->assertSame('30.00', $s['advancePct']);
        $this->assertTrue(BigDecimal::of($s['variation'])->isPositive());

        // Elabora no aprueba; otra persona sí, y queda congelada.
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}/{$e}/submit")->assertOk()->assertJsonPath('data.escalation.status', 'SUBMITTED');
        $this->as($this->s)->postJson("/api/v1/escalations/{$pid}/{$e}/approve")->assertForbidden()->assertJsonPath('error.code', 'SELF_APPROVAL');
        $this->as($this->s2)->postJson("/api/v1/escalations/{$pid}/{$e}/approve")->assertOk()->assertJsonPath('data.escalation.status', 'APPROVED')
            ->assertJsonPath('data.summary.variation', $s['variation']);
        $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}", ['notes' => 'x'])->assertStatus(409)->assertJsonPath('error.code', 'ESCALATION_STATUS');
        $this->as($this->s)->deleteJson("/api/v1/escalations/{$pid}/{$e}")->assertStatus(409);
        $this->as($this->s)->getJson("/api/v1/escalations/{$pid}")->assertOk()->assertJsonPath('data.totals.approved', self::round2(BigDecimal::of($s['variation'])));

        $res = $this->as($this->s)->get("/api/v1/escalations/{$pid}/{$e}/export?format=pdf")->assertOk();
        $this->assertStringStartsWith('application/pdf', $res->headers->get('content-type'));
        $this->as($this->s)->get("/api/v1/escalations/{$pid}/{$e}/export?format=xlsx")->assertOk();
    }

    public function test_input_prices_recalculate_valued_items(): void
    {
        [$pid, $a, $v1] = $this->valued();
        $e = $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v1, 'method' => 'INPUTS'])->assertCreated()->json('data.id');
        $d = $this->as($this->s)->getJson("/api/v1/escalations/{$pid}/{$e}")->assertOk()->json('data');
        // Consumo de 10 M3: 20 cementos y 10 M3 de arena; con los precios de siempre no hay variación.
        $this->assertSame([['ARE', '10.0000'], ['CEM', '20.0000']], array_map(fn ($i) => [$i['code'], $i['quantity']], $d['inputs']));
        $this->assertSame('0.0000', $d['summary']['gross']);
        $cem = collect($d['inputs'])->firstWhere('code', 'CEM')['project_input_id'];

        // Cemento de 10 a 12: el costo directo pasa de 25 a 29 y el precio (a 2 decimales) sube en la misma proporción.
        $d = $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}/prices", ['prices' => [['project_input_id' => $cem, 'price' => 12]]])->assertOk()->json('data');
        $item = $d['items'][0];
        $expected = BigDecimal::of($item['base_value'])->multipliedBy(29)->dividedBy(25, 2, RoundingMode::HALF_UP);
        $this->assertSame((string) $expected, (string) BigDecimal::of($item['current_value'])->toScale(2));
        $this->assertSame(self::round2($expected->minus($item['base_value'])->multipliedBy(10)), self::round2(BigDecimal::of($d['summary']['gross'])));
        $this->assertSame('12.00000000', collect($d['inputs'])->firstWhere('code', 'CEM')['current_value']);

        $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}/prices", ['prices' => [['project_input_id' => $a, 'price' => 1]]])->assertStatus(422);
        $this->as($this->s)->deleteJson("/api/v1/escalations/{$pid}/{$e}")->assertNoContent();
        $this->as($this->s)->getJson("/api/v1/escalations/{$pid}")->assertOk()->assertJsonCount(0, 'data.escalations');
    }

    public function test_exchange_differential_for_bolivar_contracts(): void
    {
        [$pid, , $v1] = $this->valued('VES');
        $this->as($this->s)->getJson("/api/v1/escalations/{$pid}")->assertOk()->assertJsonPath('data.methods', ['POLYNOMIAL', 'INPUTS', 'EXCHANGE']);
        $e = $this->as($this->s)->postJson("/api/v1/escalations/{$pid}", ['valuation_id' => $v1, 'method' => 'EXCHANGE'])->assertCreated()->json('data.id');
        // Tasa del presupuesto y de la valuación: 100 → sin variación.
        $d = $this->as($this->s)->getJson("/api/v1/escalations/{$pid}/{$e}")->assertOk()->json('data');
        $this->assertSame(['100.00000000', '100.00000000', '0.0000'], [$d['escalation']['base_rate'], $d['escalation']['current_rate'], $d['summary']['gross']]);

        // Tasa 120: todos los insumos están en US$, el precio en Bs. sube 20 %.
        $d = $this->as($this->s)->putJson("/api/v1/escalations/{$pid}/{$e}", ['current_rate' => 120])->assertOk()->json('data');
        $item = $d['items'][0];
        $this->assertSame((string) BigDecimal::of($item['base_value'])->multipliedBy('1.2')->toScale(2, RoundingMode::HALF_UP), (string) BigDecimal::of($item['current_value'])->toScale(2));
        $this->assertTrue(BigDecimal::of($d['summary']['variation'])->isPositive());
        $this->assertSame([], $d['checks']);
    }
}
