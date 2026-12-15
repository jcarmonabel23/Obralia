<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;

/**
 * Cierre de obra. Obra en US$ con una partida de 50 M3 a precio asumido de 100,00 (contrato 5.000,00), anticipo del
 * 20 % (1.000,00), valuación 1 de 30 M3 y valuación final de 15 M3: quedan 5 M3 (500,00) sin ejecutar.
 */
class ClosingTest extends ObraliaTestCase
{
    private array $s;   // elabora

    private array $s2;  // aprueba

    private string $tpl;

    protected function setUp(): void
    {
        parent::setUp();
        $c = $this->company('A');
        ExchangeRate::create(['rate_date' => '2026-01-02', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        DbContext::forCompany($c->id, function () {
            $book = PriceBook::where('is_default', true)->value('id');
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'CONCRETO', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 1]);
            $this->tpl = $t->id;
        });
        $this->s = $this->login($this->user('elabora@test.local', [$c->id => [true, []]])->email);
        $this->s2 = $this->login($this->user('aprueba@test.local', [$c->id => [true, []]])->email);
    }

    private function valuation(string $pid, string $item, string $qty, string $from, string $to, bool $final, bool $approve = true): string
    {
        $v = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => $from, 'period_end' => $to, 'is_final' => $final])->assertCreated()->json('data.id');
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/{$v}/items", ['lines' => [['budget_item_id' => $item, 'quantity' => $qty]]])->assertOk();
        if ($approve) {
            $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v}/submit")->assertOk();
            $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v}/approve")->assertOk();
        }

        return $v;
    }

    public function test_closing_flow_settlement_and_lock(): void
    {
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['name' => 'Obra', 'code' => 'OBRA-1', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16, 'duration_days' => 60])
            ->assertCreated()->json('data.id');
        [$a] = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [['template_id' => $this->tpl, 'quantity' => 50]]])->assertCreated()->json('data.ids');
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$a}", ['assumed_price' => 100])->assertOk();
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/advances/terms", ['advance_pct' => 20])->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/advances", ['received_on' => '2026-01-04', 'amount' => 1000, 'reference' => 'TRF-1'])->assertOk();

        $dates = ['closing_date' => '2026-03-15', 'completion_date' => '2026-03-05', 'acceptance_date' => '2026-03-10', 'observations' => 'Sin pendientes'];
        $this->as($this->s)->getJson("/api/v1/closings/{$pid}")->assertOk()->assertJsonPath('data.closing', null)->assertJsonPath('data.canCreate', false);
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}", $dates)->assertStatus(409)->assertJsonPath('error.code', 'NOTHING_TO_CLOSE');

        $this->valuation($pid, $a, '30', '2026-01-05', '2026-01-31', false);
        $v2 = $this->valuation($pid, $a, '15', '2026-02-01', '2026-03-05', true, false);
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}", ['acceptance_date' => '2026-03-01'] + $dates)->assertStatus(422)->assertJsonPath('error.code', 'DATES');
        $d = $this->as($this->s)->postJson("/api/v1/closings/{$pid}", $dates)->assertCreated()->json('data');
        $this->assertSame('DRAFT', $d['closing']['status']);
        $this->assertContains('OPEN_VALUATIONS', array_column($d['checks'], 'code'));
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}", $dates)->assertStatus(409)->assertJsonPath('error.code', 'CLOSING_EXISTS');
        // Con la valuación final abierta no se envía.
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}/submit")->assertStatus(422)->assertJsonPath('error.code', 'CLOSING_BLOCKED');

        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v2}/submit")->assertOk();
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v2}/approve")->assertOk();

        // Liquidación: valuado 4.500; quedan 5 M3 sin ejecutar; la valuación final amortizó todo el anticipo.
        $d = $this->as($this->s)->getJson("/api/v1/closings/{$pid}")->assertOk()->json('data');
        $s = $d['summary'];
        $this->assertSame(['5000.00', '4500.00', '90.00', '500.00', '1000.00', '1000.00', '0.00', '0.00', true],
            [$s['contract'], $s['valued'], $s['executionPct'], $s['unexecuted'], $s['advanceReceived'], $s['advanceAmortized'], $s['advancePending'], $s['balance'], $s['finalValuation']]);
        $row = collect($d['rows'])->firstWhere('id', $a);
        $this->assertSame(['50.0000', '45.0000', '5.0000', '500.00'], [$row['contracted'], $row['valued'], $row['pending'], $row['pending_amount']]);
        $this->assertSame(['UNEXECUTED'], array_column($d['checks'], 'code'));

        $this->as($this->s)->postJson("/api/v1/closings/{$pid}/submit")->assertOk()->assertJsonPath('data.closing.status', 'SUBMITTED');
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}/approve")->assertForbidden()->assertJsonPath('error.code', 'SELF_APPROVAL');
        $this->as($this->s2)->postJson("/api/v1/closings/{$pid}/return", [])->assertStatus(422);
        $this->as($this->s2)->postJson("/api/v1/closings/{$pid}/return", ['reason' => 'Revisar fechas'])->assertOk()->assertJsonPath('data.closing.status', 'DRAFT');
        $this->as($this->s)->putJson("/api/v1/closings/{$pid}", ['observations' => 'Revisado'])->assertOk()->assertJsonPath('data.closing.observations', 'Revisado');
        $this->as($this->s)->postJson("/api/v1/closings/{$pid}/submit")->assertOk();
        $d = $this->as($this->s2)->postJson("/api/v1/closings/{$pid}/approve")->assertOk()->json('data');
        $this->assertSame('APPROVED', $d['closing']['status']);
        $this->assertSame('4500.00', $d['summary']['valued']);
        $this->as($this->s)->getJson("/api/v1/projects/{$pid}")->assertOk()->assertJsonPath('data.status', 'FINISHED');

        // Obra cerrada: no admite documentos nuevos ni cambios al cierre.
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", [])->assertStatus(409);
        $this->as($this->s)->postJson("/api/v1/change-orders/{$pid}", ['title' => 'X', 'order_date' => '2026-03-20'])->assertStatus(409)->assertJsonPath('error.code', 'PROJECT_CLOSED');
        $this->as($this->s)->postJson("/api/v1/measurements/{$pid}", ['budget_item_id' => $a, 'measured_on' => '2026-03-20', 'quantity' => 1])->assertStatus(409)->assertJsonPath('error.code', 'PROJECT_CLOSED');
        $this->as($this->s)->putJson("/api/v1/closings/{$pid}", ['notes' => 'x'])->assertStatus(409)->assertJsonPath('error.code', 'CLOSING_STATUS');
        $this->as($this->s)->deleteJson("/api/v1/closings/{$pid}")->assertStatus(409);

        foreach ([['table', 'pdf'], ['table', 'xlsx'], ['act', 'pdf']] as [$doc, $format]) {
            $this->as($this->s)->get("/api/v1/closings/{$pid}/export?doc={$doc}&format={$format}")->assertOk();
        }
        $this->as($this->s)->get("/api/v1/closings/{$pid}/export?doc=act&format=xlsx")->assertStatus(422);
    }
}
