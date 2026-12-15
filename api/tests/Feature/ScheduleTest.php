<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Models\UserModule;
use App\Support\Context\DbContext;

/**
 * Cronograma. Partida modelo: rendimiento 10 por día, 3 obreros. Obra desde el lunes 5 de enero de 2026,
 * de lunes a viernes. A = 25 unidades (3 días), B = 50 (5 días), C = 10 (1 día).
 */
class ScheduleTest extends ObraliaTestCase
{
    private string $cid;

    private array $s;

    private string $tpl;

    protected function setUp(): void
    {
        parent::setUp();
        $c = $this->company('A');
        $this->cid = $c->id;
        ExchangeRate::create(['rate_date' => '2026-01-02', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        DbContext::forCompany($c->id, function () {
            \App\Models\Bonus::query()->delete();
            $book = PriceBook::where('is_default', true)->value('id');
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD']);
            $man = Input::create(['price_book_id' => $book, 'input_type' => 'LABOR', 'code' => 'OBRERO', 'description' => 'OBRERO', 'unit_code' => 'DIA', 'price' => 20, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'PARTIDA', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 1]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $man->id, 'quantity' => 3, 'order_list' => 2]);
            $this->tpl = $t->id;
        });
        $this->s = $this->login($this->user('gerente@test.local', [$c->id => [true, []]])->email);
    }

    /** @return array{0: string, 1: list<string>} obra e ids de A, B, C */
    private function project(): array
    {
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['name' => 'Obra', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'duration_days' => 10])
            ->assertCreated()->json('data.id');
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items", ['row_type' => 'CHAPTER', 'description' => 'CAPÍTULO'])->assertCreated();
        $ids = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [
            ['template_id' => $this->tpl, 'quantity' => 25], ['template_id' => $this->tpl, 'quantity' => 50], ['template_id' => $this->tpl, 'quantity' => 10],
        ]])->assertCreated()->json('data.ids');

        return [$pid, $ids];
    }

    private function gantt(string $pid): array
    {
        $d = $this->as($this->s)->getJson("/api/v1/schedule/{$pid}/gantt")->assertOk()->json('data');
        $d['tasks'] = collect($d['rows'])->where('row_type', 'ITEM')->keyBy('id')->all();

        return $d;
    }

    private function task(string $pid, string $id, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->as($this->s)->putJson("/api/v1/schedule/{$pid}/tasks/{$id}", $body);
    }

    public function test_durations_and_finish_to_start_chain(): void
    {
        [$pid, [$a, $b, $c]] = $this->project();
        $this->as($this->s)->postJson("/api/v1/schedule/{$pid}/sequence", ['scope' => 'ALL'])->assertOk()->assertJson(['dependencies' => 2]);
        $g = $this->gantt($pid);
        $this->assertSame([3, 5, 1], array_column(array_values($g['tasks']), 'days'));
        $this->assertSame(['2026-01-05', '2026-01-07'], [$g['tasks'][$a]['start'], $g['tasks'][$a]['finish']]);
        // B salta el fin de semana: jueves 8 a miércoles 14.
        $this->assertSame(['2026-01-08', '2026-01-14'], [$g['tasks'][$b]['start'], $g['tasks'][$b]['finish']]);
        $this->assertSame('2026-01-15', $g['tasks'][$c]['finish']);
        $this->assertSame(['2026-01-05', '2026-01-15'], [$g['rows'][0]['start'], $g['rows'][0]['finish']]); // capítulo
        $this->assertTrue($g['tasks'][$a]['critical'] && $g['tasks'][$b]['critical'] && $g['tasks'][$c]['critical']);
        $this->assertSame('3FC', \App\Services\Schedule\ScheduleExporter::predecessors([['number' => '3', 'type' => 'FS', 'pct' => '100.00', 'lag' => 0]]));
        $s = $g['summary'];
        $this->assertSame([9, 11, '2026-01-14', 1], [$s['workDays'], $s['calendarDays'], $s['deadline'], $s['overrun']]);
        $this->assertArrayNotHasKey('total', $g['tasks'][$a], 'el programa no muestra montos');
    }

    public function test_start_to_start_percent_lag_and_float(): void
    {
        [$pid, [$a, $b, $c]] = $this->project();
        $this->task($pid, $b, ['predecessors' => [['id' => $a, 'type' => 'SS', 'lag' => 1]]])->assertOk();
        $g = $this->gantt($pid);
        $this->assertSame('2026-01-06', $g['tasks'][$b]['start']);
        $this->assertSame([0, 0, 5], [$g['tasks'][$a]['float'], $g['tasks'][$b]['float'], $g['tasks'][$c]['float']]);

        // FC al 50 %: B empieza cuando A lleva ⌈3 × 0,5⌉ = 2 días; con 2 de desfase, el día 4.
        $this->task($pid, $b, ['predecessors' => [['id' => $a, 'type' => 'FS', 'pct' => 50, 'lag' => 2]]])->assertOk();
        $this->assertSame('2026-01-09', $this->gantt($pid)['tasks'][$b]['start']);

        // Duración fija, cuadrillas y "no antes de".
        $this->task($pid, $c, ['crews' => 2, 'min_start' => '2026-01-10'])->assertOk();
        $t = $this->gantt($pid)['tasks'][$c];
        $this->assertSame(['2026-01-12', 1, null], [$t['start'], $t['days'], $t['duration_days']]);
        $this->task($pid, $a, ['duration_days' => 0])->assertOk(); // hito
        $this->assertSame(0, $this->gantt($pid)['tasks'][$a]['days']);
    }

    public function test_calendar_and_cycles(): void
    {
        [$pid, [$a, $b]] = $this->project();
        $this->as($this->s)->putJson("/api/v1/schedule/{$pid}/settings", ['holidays' => ['2026-01-06'], 'work_week' => [1, 2, 3, 4, 5, 6]])->assertOk();
        $this->assertSame('2026-01-08', $this->gantt($pid)['tasks'][$a]['finish']);

        $this->task($pid, $b, ['predecessors' => [['id' => $a, 'type' => 'FS']]])->assertOk();
        $this->task($pid, $a, ['predecessors' => [['id' => $b, 'type' => 'SS']]])->assertStatus(422)->assertJsonPath('error.code', 'SCHEDULE_CYCLE');
        $this->task($pid, $a, ['predecessors' => [['id' => $a, 'type' => 'FS']]])->assertStatus(422);
        $this->assertCount(0, $this->gantt($pid)['tasks'][$a]['predecessors'], 'el cambio rechazado no queda a medias');
    }

    public function test_cashflow_adds_up_and_compares_with_baseline(): void
    {
        [$pid, [$a, $b]] = $this->project();
        $this->as($this->s)->postJson("/api/v1/schedule/{$pid}/sequence", ['scope' => 'ALL'])->assertOk();
        $this->as($this->s)->postJson("/api/v1/schedule/{$pid}/baselines", ['name' => 'Contrato'])->assertCreated();
        $this->as($this->s)->postJson("/api/v1/schedule/{$pid}/baselines", ['name' => 'Contrato'])->assertStatus(409);
        $this->task($pid, $b, ['crews' => 5])->assertOk(); // B: 1 día; el atraso se mide en días continuos

        $g = $this->gantt($pid);
        $this->assertSame(-6, $g['tasks'][$b]['baseline']['delay']);
        $this->assertSame('Contrato', $g['summary']['baseline']['name']);

        $f = $this->as($this->s)->getJson("/api/v1/schedule/{$pid}/cashflow?unit=WEEK")->assertOk()->json('data');
        $subtotal = $this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget")->json('data.totals.subtotal');
        $this->assertSame(round((float) $subtotal, 2), round(array_sum(array_map('floatval', array_column($f['periods'], 'amount'))), 2));
        $last = end($f['periods']);
        $this->assertSame(['100.00', '100.00'], [$last['cumulativePct'], $last['baseCumulativePct']]);
        $this->assertSame(['2026-01-05', '2026-01-12'], array_column($f['periods'], 'key'));
        $this->assertSame('100.00', $f['periods'][0]['cumulativePct'], 'con B en un día, todo cae en la primera semana');
        $this->assertSame('CHAPTER', $f['rows'][0]['row_type']);

        $this->as($this->s)->putJson("/api/v1/schedule/{$pid}/baselines/active", ['id' => null])->assertOk();
        $this->assertNull($this->gantt($pid)['tasks'][$a]['baseline']);
    }

    public function test_resources_match_the_input_explosion(): void
    {
        [$pid] = $this->project();
        $r = $this->as($this->s)->getJson("/api/v1/schedule/{$pid}/resources?unit=WEEK")->assertOk()->json('data');
        $explosion = collect($this->as($this->s)->getJson("/api/v1/projects/{$pid}/budget/inputs")->json('data'))->firstWhere('code', 'OBRERO');
        $this->assertEqualsWithDelta((float) $explosion['quantity'], $r['totals']['LABOR']['days'], 0.01);
        // Sin precedencias todo empieza el lunes: 7,5÷3 + 15÷5 + 3÷1 = 8,5 obreros el primer día.
        $this->assertEquals(8.5, $r['totals']['LABOR']['peak']);
        $this->assertSame('OBRERO', $r['rows'][0]['code']);
    }

    public function test_schedule_has_its_own_scope_and_copies_with_the_project(): void
    {
        [$pid, [$a, $b]] = $this->project();
        $this->task($pid, $b, ['predecessors' => [['id' => $a, 'type' => 'FS']], 'crews' => 2])->assertOk();

        // Planificador: ve todos los presupuestos pero solo sus programas asignados.
        $u = $this->user('plan@test.local', [$this->cid => [false, ['PRJ_BUDGETS' => 'VIEWER']]]);
        UserModule::create(['user_id' => $u->id, 'company_id' => $this->cid, 'module_code' => 'SCH_GANTT', 'role_ids' => [], 'permissions' => ['access', 'view', 'edit']]);
        $plan = $this->login($u->email);
        $this->as($plan)->getJson("/api/v1/projects/{$pid}/budget")->assertOk();
        $this->as($plan)->getJson("/api/v1/schedule/{$pid}/gantt")->assertNotFound();
        $this->as($plan)->getJson('/api/v1/schedule/projects?module=SCH_GANTT')->assertOk()->assertJsonCount(0, 'data');
        $this->as($plan)->getJson("/api/v1/schedule/{$pid}/cashflow")->assertForbidden();

        $copy = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/duplicate", ['code' => 'COPIA', 'name' => 'Copia'])->assertCreated()->json('data.id');
        $g = $this->gantt($copy);
        $tasks = array_values($g['tasks']);
        $this->assertSame([$tasks[0]['id']], array_column($tasks[1]['predecessors'], 'id'));
        $this->assertSame('2.00', $tasks[1]['crews']);

        // Borrar una partida se lleva sus precedencias.
        $this->as($this->s)->deleteJson("/api/v1/projects/{$pid}/budget/items/{$a}")->assertOk();
        $this->assertSame(0, $this->gantt($pid)['summary']['dependencies']);
        foreach (['gantt', 'cashflow', 'resources'] as $doc) {
            $this->as($this->s)->get("/api/v1/schedule/{$pid}/{$doc}/export?format=pdf")->assertOk();
            $this->as($this->s)->get("/api/v1/schedule/{$pid}/{$doc}/export?format=xlsx&unit=WEEK")->assertOk();
        }
    }
}
