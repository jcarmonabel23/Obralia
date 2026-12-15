<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;

/**
 * Aumentos, disminuciones y obras extras. Obra en US$ con IVA 16 %: A = 50 und a 100,00 y B = 20 und a 40,00
 * (precios asumidos), contrato original 5.800,00 sin IVA.
 */
class ChangeOrderTest extends ObraliaTestCase
{
    private string $cid;

    private array $s;   // elabora

    private array $s2;  // aprueba

    private string $tpl;

    protected function setUp(): void
    {
        parent::setUp();
        $c = $this->company('A');
        $this->cid = $c->id;
        ExchangeRate::create(['rate_date' => '2026-01-02', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        DbContext::forCompany($c->id, function () {
            $book = PriceBook::where('is_default', true)->value('id');
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'PARTIDA', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 1]);
            $this->tpl = $t->id;
        });
        $this->s = $this->login($this->user('elabora@test.local', [$c->id => [true, []]])->email);
        $this->s2 = $this->login($this->user('aprueba@test.local', [$c->id => [true, []]])->email);
    }

    /** @return array{0: string, 1: string, 2: string} obra, A, B */
    private function project(bool $protect = true): array
    {
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['name' => 'Obra', 'code' => 'OBRA-1', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16])
            ->assertCreated()->json('data.id');
        [$a, $b] = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [
            ['template_id' => $this->tpl, 'quantity' => 50], ['template_id' => $this->tpl, 'quantity' => 20],
        ]])->assertCreated()->json('data.ids');
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$a}", ['assumed_price' => 100])->assertOk();
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$b}", ['assumed_price' => 40])->assertOk();
        if ($protect) {
            $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        }

        return [$pid, $a, $b];
    }

    private function vary(string $pid, string $cid, array $q): \Illuminate\Testing\TestResponse
    {
        return $this->as($this->s)->putJson("/api/v1/change-orders/{$pid}/{$cid}/items", ['lines' => array_map(
            fn ($id, $qty) => ['budget_item_id' => $id, 'quantity' => $qty], array_keys($q), $q)]);
    }

    private function row(array $detail, string $id): array
    {
        return collect($detail['rows'])->firstWhere('id', $id);
    }

    public function test_change_order_flow_and_modified_contract(): void
    {
        [$pid, $a, $b] = $this->project(false);
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'Acta', 'order_date' => '2026-02-01'])
            ->assertStatus(409)->assertJsonPath('error.code', 'BUDGET_NOT_PROTECTED');
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();

        $c1 = $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'Ajustes', 'order_date' => '2026-02-01', 'reason' => 'Instrucción de la inspección'])
            ->assertCreated()->assertJsonPath('data.number', 1)->json('data.id');
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'Otra', 'order_date' => '2026-02-01'])
            ->assertStatus(409)->assertJsonPath('error.code', 'CHANGE_ORDER_OPEN');
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c1}/submit")->assertStatus(422)->assertJsonPath('error.code', 'EMPTY');

        // Aumento de A (+10 × 100) y disminución de B (−5 × 40); B no baja de 0.
        $d = $this->vary($pid, $c1, [$a => 10, $b => -5])->assertOk()->json('data');
        $this->assertSame(['1000.0000', '-200.0000', '800.0000'], [$d['order']['increases'], $d['order']['decreases'], $d['order']['net']]);
        $this->assertSame(['INCREASE', '60.0000'], [$this->row($d, $a)['kind'], $this->row($d, $a)['after']]);
        $this->vary($pid, $c1, [$b => -25])->assertStatus(422)->assertJsonPath('error.code', 'NEGATIVE');

        // Obra extra a precio convenido (4 × 25) y otra con el análisis de la base, que luego se quita.
        $x = $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c1}/extras", ['description' => 'REPARACIÓN', 'unit_code' => 'M2', 'unit_price' => 25, 'quantity' => 4])
            ->assertCreated()->json('data.id');
        $y = $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c1}/extras", ['template_id' => $this->tpl, 'quantity' => 2])->assertCreated()->json('data.id');
        $d = $this->as($this->s)->getJson("/api/v1/change-orders/{$pid}/{$c1}")->assertOk()->json('data');
        $this->assertGreaterThan(0, (float) $this->row($d, $y)['unit_price']);
        $this->assertSame(['E1', 'E2', true], [$this->row($d, $x)['number'], $this->row($d, $y)['number'], $this->row($d, $y)['own_extra']]);
        $this->as($this->s)->getJson("/api/v1/change-orders/{$pid}/{$c1}/apu/{$y}")->assertOk()->assertJsonPath('data.item.origin', 'EXTRA');
        $d = $this->as($this->s)->deleteJson("/api/v1/change-orders/{$pid}/{$c1}/extras/{$y}")->assertOk()->json('data');
        $this->assertSame(['100.0000', '900.0000'], [$d['order']['extras'], $d['order']['net']]);
        $this->assertSame(['5800.00', '6700.00', '15.52'], [$d['summary']['before'], $d['summary']['after'], $d['summary']['variationPct']]);
        // La variación de una obra extra se cambia en su propia ruta, no como aumento.
        $this->vary($pid, $c1, [$x => 1])->assertStatus(422)->assertJsonPath('error.code', 'ITEM');

        // El presupuesto (contrato original) no cambia.
        $budget = $this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget")->assertOk()->json('data');
        $this->assertSame(['5800.0000', 2], [$budget['totals']['subtotal'], $budget['itemsCount']]);

        // Una obra extra sin aprobar no se mide ni se valúa.
        $this->as($this->s)->postJson("/api/v1/measurements/{$pid}", ['budget_item_id' => $x, 'measured_on' => '2026-02-02', 'quantity' => 1])
            ->assertStatus(422)->assertJsonPath('error.code', 'ITEM');

        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c1}/submit")->assertOk()->assertJsonPath('data.order.status', 'SUBMITTED');
        $this->vary($pid, $c1, [$a => 5])->assertStatus(409)->assertJsonPath('error.code', 'CHANGE_ORDER_STATUS');
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c1}/approve")->assertForbidden()->assertJsonPath('error.code', 'SELF_APPROVAL');
        $this->as($this->s2)->postJson("/api/v1/change-orders/{$pid}/{$c1}/return", [])->assertStatus(422)->assertJsonPath('error.code', 'REASON');
        $this->as($this->s2)->postJson("/api/v1/change-orders/{$pid}/{$c1}/approve")->assertOk()->assertJsonPath('data.order.status', 'APPROVED');

        $o = $this->as($this->s)->getJson("/api/v1/change-orders/{$pid}")->assertOk()->json('data');
        $this->assertSame(['5800.00', '1000.00', '-200.00', '100.00', '900.00', '6700.00', '7772.00', true],
            [$o['contract']['original'], $o['contract']['increases'], $o['contract']['decreases'], $o['contract']['extras'], $o['contract']['changes'],
                $o['contract']['subtotal'], $o['contract']['total'], $o['canCreate']]);

        // Las valuaciones usan el contrato modificado: A hasta 60, B hasta 15 y la obra extra hasta 4.
        $v = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => '2026-01-05', 'period_end' => '2026-02-28'])->assertCreated()->json('data.id');
        $lines = fn (array $q) => $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/{$v}/items", ['lines' => array_map(
            fn ($id, $qty) => ['budget_item_id' => $id, 'quantity' => $qty], array_keys($q), $q)]);
        $d = $lines([$a => 60, $b => 15, $x => 4])->assertOk()->json('data');
        $this->assertSame([0, '6700.00', '6700.0000'], [$d['summary']['over'], $d['summary']['contract'], $d['valuation']['gross']]);
        $this->assertSame(['E1', 'EXTRA', '4.0000'], [$this->row($d, $x)['number'], $this->row($d, $x)['origin'], $this->row($d, $x)['budget']]);
        $lines([$b => 16])->assertOk()->assertJsonPath('data.summary.over', 1);
        $lines([$b => 15])->assertOk();
        $this->as($this->s)->postJson("/api/v1/measurements/{$pid}", ['budget_item_id' => $x, 'measured_on' => '2026-02-02', 'quantity' => 1])->assertCreated();

        // Acta 2: no se puede disminuir por debajo de lo valuado (incluida la valuación abierta).
        $c2 = $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'Reducción', 'order_date' => '2026-03-01'])->assertCreated()->json('data.id');
        $d = $this->vary($pid, $c2, [$a => -5, $x => 2])->assertOk()->json('data');
        $this->assertSame(['60.0000', '4.0000'], [$this->row($d, $a)['contracted'], $this->row($d, $x)['contracted']]);
        $this->assertTrue($this->row($d, $a)['below_valued']);
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}/{$c2}/submit")->assertStatus(422)->assertJsonPath('error.code', 'BELOW_VALUED');
        $this->as($this->s)->deleteJson("/api/v1/change-orders/{$pid}/{$c2}")->assertNoContent();

        // Descargas y protección.
        foreach (['pdf', 'xlsx'] as $f) {
            $this->as($this->s)->get("/api/v1/change-orders/{$pid}/{$c1}/export?format={$f}")->assertOk();
        }
        $this->as($this->s)->get("/api/v1/valuations/{$pid}/{$v}/export?doc=cover&format=pdf")->assertOk();
        $this->as($this->s)->deleteJson("/api/v1/change-orders/{$pid}/{$c1}")->assertStatus(409)->assertJsonPath('error.code', 'CHANGE_ORDER_STATUS');

        // La copia de la obra no se lleva las obras extras.
        $copy = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/duplicate", ['code' => 'COPIA', 'name' => 'Copia'])->assertCreated()->json('data.id');
        $this->assertSame(2, $this->as($this->s)->getJson("/api/v1/projects/{$copy}/budget")->assertOk()->json('data.itemsCount'));
    }

    public function test_unprotect_blocked_and_scope(): void
    {
        [$pid] = $this->project();
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'Acta', 'order_date' => '2026-02-01'])->assertCreated();
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/unprotect")->assertStatus(409)->assertJsonPath('error.code', 'HAS_CHANGE_ORDERS');

        // Sin el módulo no se ven las actas.
        $other = $this->login($this->user('otro@test.local', [$this->cid => [false, ['PRJ_PROJECTS' => 'VIEWER']]])->email);
        $this->as($other)->getJson("/api/v1/change-orders/{$pid}")->assertForbidden();
        $this->as($other)->getJson('/api/v1/project-picker?module=VAL_CHANGES')->assertForbidden();
    }
}
