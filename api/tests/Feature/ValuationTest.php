<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Models\Project;
use App\Support\Context\DbContext;

/**
 * Mediciones y valuaciones. Obra en US$ con IVA 16 %: A = 50 und a 100,00 y B = 20 und a 40,00 (precios asumidos),
 * contrato 5.800,00 sin IVA. Tasa BCV 100.
 */
class ValuationTest extends ObraliaTestCase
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
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['name' => 'Obra', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16])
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

    private function lines(string $pid, string $vid, array $q, array $session = []): \Illuminate\Testing\TestResponse
    {
        return $this->as($session ?: $this->s)->putJson("/api/v1/valuations/{$pid}/{$vid}/items", ['lines' => array_map(
            fn ($id, $qty) => ['budget_item_id' => $id, 'quantity' => $qty], array_keys($q), $q)]);
    }

    public function test_cover_amounts_and_approval_flow(): void
    {
        [$pid, $a, $b] = $this->project(false);
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", [])->assertStatus(409)->assertJsonPath('error.code', 'BUDGET_NOT_PROTECTED');
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();

        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/advances/terms", ['advance_pct' => 30])->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/advances", ['received_on' => '2026-01-10', 'amount' => 1740, 'reference' => 'TRF-1'])
            ->assertOk()->assertJsonPath('data.status.received', '1740.00')->assertJsonPath('data.status.agreed', '1740.00');
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/deductions", ['rows' => [
            ['name' => 'Fiel cumplimiento', 'base' => 'GROSS', 'pct' => 5],
            ['name' => 'ISLR', 'base' => 'NET', 'pct' => 2],
            ['name' => 'Retención de IVA', 'base' => 'VAT', 'pct' => 75],
        ]])->assertOk();

        $v1 = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => '2026-01-05', 'period_end' => '2026-01-31'])
            ->assertCreated()->assertJsonPath('data.number', 1)->json('data.id');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", [])->assertStatus(409)->assertJsonPath('error.code', 'VALUATION_OPEN');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/submit")->assertStatus(422)->assertJsonPath('error.code', 'EMPTY');

        // Bruto 2.000 + 200; amortiza 30 % = 660; neto 1.540; IVA 246,40; retenciones 110 + 30,80 + 184,80; a pagar 1.460,80.
        $d = $this->lines($pid, $v1, [$a => 20, $b => 5])->assertOk()->json('data');
        $this->assertSame(['2200.0000', '660.0000', '1540.0000', '246.4000', '325.6000', '1460.8000'],
            [$d['valuation']['gross'], $d['valuation']['amortization'], $d['valuation']['net'], $d['valuation']['vat'], $d['valuation']['deductions'], $d['valuation']['payable']]);
        $this->assertSame(['110.0000', '30.8000', '184.8000'], array_column($d['deductions'], 'amount'));
        $this->assertTrue($d['equivalent']['estimated']);
        $this->assertSame('146080.00', $d['equivalent']['payable']);

        // Pasarse de lo presupuestado no se envía.
        $this->lines($pid, $v1, [$a => 60])->assertOk()->assertJsonPath('data.summary.over', 1);
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/submit")->assertStatus(422)->assertJsonPath('error.code', 'OVER_BUDGET');
        $this->lines($pid, $v1, [$a => 20])->assertOk();

        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/submit")->assertOk()->assertJsonPath('data.valuation.status', 'SUBMITTED');
        $this->lines($pid, $v1, [$a => 10])->assertStatus(409)->assertJsonPath('error.code', 'VALUATION_STATUS');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/approve")->assertForbidden()->assertJsonPath('error.code', 'SELF_APPROVAL');
        // Quien aprueba devuelve con motivo; quien elaboró la reenvía.
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v1}/return", [])->assertStatus(422);
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v1}/return", ['reason' => 'Revisar B'])->assertOk()
            ->assertJsonPath('data.valuation.status', 'DRAFT')->assertJsonPath('data.valuation.return_reason', 'Revisar B');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/submit")->assertOk();
        $d = $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v1}/approve")->assertOk()->json('data');
        $this->assertSame(['APPROVED', '100.00000000', '2026-01-02', false], [$d['valuation']['status'], $d['valuation']['rate'], $d['valuation']['rate_date'], $d['equivalent']['estimated']]);
        $this->assertSame('IN_PROGRESS', DbContext::forCompany($this->cid, fn () => Project::find($pid)->status));
        // La curva S muestra lo valuado como avance real.
        $cf = $this->as($this->s)->getJson("/api/v1/schedule/{$pid}/cashflow?unit=MONTH")->assertOk()->json('data');
        $this->assertSame(['2200.00', '37.93', '2026-01-01'], [$cf['actual']['total'], $cf['actual']['pct'], $cf['actual']['until']]);
        $this->assertSame('2200.00', collect($cf['periods'])->firstWhere('key', '2026-01-01')['actualCumulative']);

        // Aprobada: congelada, y el presupuesto ya no se desprotege.
        $this->lines($pid, $v1, [$a => 10])->assertStatus(409);
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/unprotect")->assertStatus(409)->assertJsonPath('error.code', 'HAS_VALUATIONS');

        // Valuación final: amortiza el saldo del anticipo (1.740 − 660 = 1.080).
        $v2 = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['is_final' => true, 'period_end' => '2026-02-28'])->assertCreated()->json('data.id');
        $d = $this->lines($pid, $v2, [$a => 30, $b => 15])->assertOk()->json('data');
        $this->assertSame(['2026-02-01', '3600.0000', '1080.0000', '2520.0000'], [$d['valuation']['period_start'], $d['valuation']['gross'], $d['valuation']['amortization'], $d['valuation']['net']]);
        $rowA = collect($d['rows'])->firstWhere('id', $a);
        $this->assertSame(['20.0000', '30.0000', '50.0000', '0.0000', '100.00'], [$rowA['previous'], $rowA['quantity'], $rowA['accumulated'], $rowA['remaining'], $rowA['pct']]);
        $this->assertSame(['2200.00', '5800.00', '100.00', '0.00'], [$d['summary']['previous'], $d['summary']['accumulated'], $d['summary']['accumulatedPct'], $d['summary']['advance']['balance']]);

        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/reopen")->assertStatus(409)->assertJsonPath('error.code', 'NOT_LAST');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v2}/reopen")->assertStatus(409)->assertJsonPath('error.code', 'VALUATION_STATUS');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v2}/submit")->assertOk();
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v2}/approve")->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", [])->assertStatus(409)->assertJsonPath('error.code', 'VALUATION_FINAL');
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v1}/reopen")->assertStatus(409)->assertJsonPath('error.code', 'NOT_LAST');
        // Un anticipo ya amortizado no se borra.
        $adv = $this->as($this->s)->getJson("/api/v1/valuations/{$pid}/advances")->assertOk()->json('data.rows.0.id');
        $this->as($this->s)->deleteJson("/api/v1/valuations/{$pid}/advances/{$adv}")->assertStatus(409)->assertJsonPath('error.code', 'ADVANCE_AMORTIZED');
        $o = $this->as($this->s)->getJson("/api/v1/valuations/{$pid}")->assertOk()->json('data');
        $this->assertSame(['5800.00', '100.00', false], [$o['contract']['valued'], $o['contract']['valuedPct'], $o['canCreate']]);
        // Reabrir la última la devuelve a borrador sin tasa.
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v2}/reopen")->assertOk()
            ->assertJsonPath('data.valuation.status', 'DRAFT')->assertJsonPath('data.valuation.rate', null);
    }

    public function test_measurements_feed_the_valuation(): void
    {
        [$pid, $a, $b] = $this->project();
        $m = fn (array $body) => $this->as($this->s)->postJson("/api/v1/measurements/{$pid}", $body + ['measured_on' => '2026-01-12']);
        $m(['budget_item_id' => $a, 'description' => 'Eje 1', 'length' => 4, 'width' => 2.5, 'times' => 2])->assertCreated()->assertJsonPath('data.quantity', '20.0000');
        $m(['budget_item_id' => $b, 'quantity' => 3])->assertCreated();
        $vano = $m(['budget_item_id' => $b, 'description' => 'Vano', 'quantity' => 1, 'times' => -1])->assertCreated()->assertJsonPath('data.quantity', '-1.0000')->json('data.id');
        $m(['budget_item_id' => $b, 'length' => 2, 'times' => 0])->assertStatus(422);
        $ids = collect($this->as($this->s)->getJson("/api/v1/measurements/{$pid}")->assertOk()->json('data.rows'))->pluck('id')->all();

        $this->as($this->s)->postJson("/api/v1/measurements/{$pid}/approve", ['ids' => $ids])->assertForbidden()->assertJsonPath('error.code', 'SELF_APPROVAL');
        $this->as($this->s2)->postJson("/api/v1/measurements/{$pid}/approve", ['ids' => $ids])->assertOk()->assertJsonPath('data.approved', 3);
        $sum = collect($this->as($this->s)->getJson("/api/v1/measurements/{$pid}")->json('data.summary'))->where('row_type', 'ITEM')->keyBy('id');
        $this->assertSame(['20.0000', '2.0000', '40.00'], [$sum[$a]['approved'], $sum[$b]['approved'], $sum[$a]['pct']]);
        $this->as($this->s)->putJson("/api/v1/measurements/{$pid}/{$vano}", ['measured_on' => '2026-01-12', 'quantity' => 2])->assertStatus(409);

        $vid = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => '2026-01-05', 'period_end' => '2026-01-31'])->assertCreated()->json('data.id');
        $this->as($this->s)->getJson("/api/v1/valuations/{$pid}/{$vid}")->assertJsonPath('data.summary.pendingMeasurements', 3);
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$vid}/measurements")->assertOk()->assertJson(['data' => ['measurements' => 3, 'items' => 2]]);
        $d = $this->as($this->s)->getJson("/api/v1/valuations/{$pid}/{$vid}")->json('data');
        $rows = collect($d['rows'])->keyBy('id');
        $this->assertSame(['20.0000', '2.0000', '2080.0000', 0], [$rows[$a]['quantity'], $rows[$b]['quantity'], $d['valuation']['gross'], $d['summary']['pendingMeasurements']]);

        // Quitar la aprobación del vano lo saca de la valuación en borrador.
        $this->as($this->s2)->postJson("/api/v1/measurements/{$pid}/unapprove", ['ids' => [$vano]])->assertOk()->assertJsonPath('data.unapproved', 1);
        $this->as($this->s)->getJson("/api/v1/valuations/{$pid}/{$vid}")->assertJsonPath('data.valuation.gross', '2120.0000');

        // Al eliminar la valuación, las mediciones quedan libres para la siguiente.
        $this->as($this->s)->deleteJson("/api/v1/valuations/{$pid}/{$vid}")->assertNoContent();
        $this->assertSame(0, DbContext::forCompany($this->cid, fn () => \App\Models\Measurement::whereNotNull('valuation_id')->count()));
    }

    public function test_scope_and_exports(): void
    {
        [$pid, $a] = $this->project();
        $vid = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", [])->assertCreated()->json('data.id');
        $this->lines($pid, $vid, [$a => 5])->assertOk();
        $this->as($this->s)->postJson("/api/v1/measurements/{$pid}", ['budget_item_id' => $a, 'measured_on' => '2026-01-12', 'quantity' => 5])->assertCreated();

        foreach ([['cover', 'pdf', 'application/pdf'], ['detail', 'pdf', 'application/pdf'], ['detail', 'xlsx', 'spreadsheetml']] as [$doc, $fmt, $type]) {
            $r = $this->as($this->s)->get("/api/v1/valuations/{$pid}/{$vid}/export?doc={$doc}&format={$fmt}")->assertOk();
            $this->assertStringContainsString($type, $r->headers->get('Content-Type'));
        }
        $this->as($this->s)->get("/api/v1/measurements/{$pid}/export?format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->as($this->s)->get("/api/v1/measurements/{$pid}/export?format=xlsx")->assertOk();

        // Con "Ver lo propio" en valuaciones solo se ven las obras asignadas.
        $viewer = $this->login($this->user('residente@test.local', [$this->cid => [false, ['VALUATIONS' => 'RESIDENT', 'VAL_VALUATIONS' => 'RESIDENT', 'PRJ_MEASUREMENTS' => 'RESIDENT']]])->email);
        $this->as($viewer)->getJson('/api/v1/project-picker?module=VAL_VALUATIONS')->assertOk()->assertJsonCount(0, 'data');
        $this->as($viewer)->getJson("/api/v1/valuations/{$pid}")->assertNotFound();
        $this->as($viewer)->getJson('/api/v1/project-picker?module=VAL_ADVANCES')->assertForbidden();
        DbContext::forCompany($this->cid, fn () => \App\Models\ProjectUser::firstOrCreate(['project_id' => $pid, 'user_id' => \App\Models\User::where('email', 'residente@test.local')->value('id')]));
        $this->as($viewer)->getJson('/api/v1/project-picker?module=VAL_VALUATIONS')->assertOk()->assertJsonCount(1, 'data');
        $this->as($viewer)->getJson("/api/v1/valuations/{$pid}/{$vid}")->assertOk();
        // El residente mide, pero no aprueba ni valúa.
        $this->as($viewer)->postJson("/api/v1/measurements/{$pid}", ['budget_item_id' => $a, 'measured_on' => '2026-01-13', 'quantity' => 1])->assertCreated();
        $this->as($viewer)->postJson("/api/v1/valuations/{$pid}/{$vid}/approve")->assertForbidden();
    }
}
