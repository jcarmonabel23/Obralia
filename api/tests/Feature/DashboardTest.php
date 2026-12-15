<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;

/**
 * Tablero: cartera de obras, alertas por usuario y catálogo de reportes. Obra en US$ de 50 M3 a 100,00 (5.000,00),
 * plazo de 60 días desde el 05/01/2026 (vence el 05/03/2026), con una valuación aprobada de 10 M3 (1.000,00).
 */
class DashboardTest extends ObraliaTestCase
{
    private array $s;   // elabora

    private array $s2;  // aprueba

    private array $viewer;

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
        $this->viewer = $this->login($this->user('consulta@test.local', [$c->id => [false, ['DASHBOARD' => 'VIEWER', 'DSH_INDICATORS' => 'VIEWER', 'DSH_ALERTS' => 'VIEWER', 'VAL_VALUATIONS' => 'VIEWER']]])->email);
    }

    private function valuation(string $pid, string $item, string $qty, string $from, string $to): string
    {
        $v = $this->as($this->s)->postJson("/api/v1/valuations/{$pid}", ['period_start' => $from, 'period_end' => $to])->assertCreated()->json('data.id');
        $this->as($this->s)->putJson("/api/v1/valuations/{$pid}/{$v}/items", ['lines' => [['budget_item_id' => $item, 'quantity' => $qty]]])->assertOk();
        $this->as($this->s)->postJson("/api/v1/valuations/{$pid}/{$v}/submit")->assertOk();

        return $v;
    }

    private static function codes(array $alerts, ?string $project = null): array
    {
        return array_column(array_filter($alerts, fn ($a) => $project === null || ($a['project']['code'] ?? null) === $project), 'code');
    }

    public function test_portfolio_alerts_and_reports(): void
    {
        $this->travelTo('2026-02-10 10:00:00');
        $pid = $this->as($this->s)->postJson('/api/v1/projects', ['name' => 'Obra', 'code' => 'OBRA-1', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16, 'duration_days' => 60])
            ->assertCreated()->json('data.id');
        [$a] = $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [['template_id' => $this->tpl, 'quantity' => 50]]])->assertCreated()->json('data.ids');
        $this->as($this->s)->putJson("/api/v1/projects/{$pid}/budget/items/{$a}", ['assumed_price' => 100])->assertOk();
        $this->as($this->s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $v1 = $this->valuation($pid, $a, '10', '2026-01-05', '2026-01-31');
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v1}/approve")->assertOk();
        $v2 = $this->valuation($pid, $a, '5', '2026-02-01', '2026-02-08');

        // Cartera: contrato 5.000, valuado 1.000 (20 %), avance programado del cronograma y su desvío.
        $d = $this->as($this->s)->getJson('/api/v1/dashboard/portfolio')->assertOk()->json('data');
        $row = $d['projects'][0];
        $this->assertSame(['OBRA-1', 'IN_PROGRESS', '5000.00', '1000.00', '20.00', '2026-03-05', 1],
            [$row['code'], $row['status'], $row['contract'], $row['valued'], $row['financialPct'], $row['end_date'], $row['pending']]);
        $this->assertNotNull($row['programmedPct']);
        $this->assertSame((string) round((float) $row['actualPct'] - (float) $row['programmedPct'], 2), (string) round((float) $row['deviation'], 2));
        $this->assertSame('4000.00', $d['summary']['currencies']['USD']['toValue']);
        $this->assertSame(1, $d['summary']['pending']);

        // Por aprobar: solo para quien puede aprobar y no la elaboró.
        $this->assertContains('TO_APPROVE', self::codes($this->as($this->s2)->getJson('/api/v1/dashboard/alerts')->assertOk()->json('data.alerts')));
        $this->assertNotContains('TO_APPROVE', self::codes($this->as($this->s)->getJson('/api/v1/dashboard/alerts')->json('data.alerts')));
        $this->assertNotContains('TO_APPROVE', self::codes($this->as($this->viewer)->getJson('/api/v1/dashboard/alerts')->assertOk()->json('data.alerts')));

        // Devuelta: le llega a quien la elaboró, con el motivo.
        $this->as($this->s2)->postJson("/api/v1/valuations/{$pid}/{$v2}/return", ['reason' => 'Revisar cantidades'])->assertOk();
        $alerts = $this->as($this->s)->getJson('/api/v1/dashboard/alerts')->json('data.alerts');
        $returned = array_values(array_filter($alerts, fn ($x) => $x['code'] === 'RETURNED'));
        $this->assertSame(['Revisar cantidades', "/valuaciones/listado/{$pid}/{$v2}"], [$returned[0]['message'], $returned[0]['link']]);
        $this->assertNotContains('TO_APPROVE', self::codes($this->as($this->s2)->getJson('/api/v1/dashboard/alerts')->json('data.alerts')));

        // Pasado el plazo y sin valuar en 45 días: plazo vencido (crítica) y sin valuar.
        $this->travelTo('2026-04-10 10:00:00');
        $r = $this->as($this->s)->getJson('/api/v1/dashboard/alerts')->assertOk()->json('data');
        $this->assertContains('OVERDUE', self::codes($r['alerts'], 'OBRA-1'));
        $this->assertContains('NO_VALUATION', self::codes($r['alerts'], 'OBRA-1'));
        $this->assertSame('critical', $r['alerts'][0]['level']);
        $this->assertGreaterThanOrEqual(1, $r['counts']['critical']);
        $row = $this->as($this->s)->getJson('/api/v1/dashboard/portfolio')->json('data.projects.0');
        $this->assertTrue($row['overdue']);
        $this->assertSame('100.00', $row['programmedPct']);
        $this->assertTrue($row['behind']);

        // Reportes: catálogo según permisos y descargas de la empresa.
        $codes = array_column($this->as($this->s)->getJson('/api/v1/dashboard/reports')->assertOk()->json('data'), 'code');
        $this->assertContains('PORTFOLIO', $codes);
        $this->assertContains('BUDGET', $codes);
        foreach (['PORTFOLIO', 'VALUATIONS'] as $code) {
            $this->as($this->s)->get("/api/v1/dashboard/reports/{$code}?format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->as($this->s)->get("/api/v1/dashboard/reports/{$code}?format=xlsx")->assertOk();
        }
        $this->as($this->s)->getJson('/api/v1/dashboard/reports/OTRO?format=pdf')->assertNotFound();
        $this->as($this->s)->getJson('/api/v1/dashboard/reports/PORTFOLIO?format=doc')->assertStatus(422);

        // Consulta: ve la cartera, no el catálogo de reportes ni la descarga.
        $this->as($this->viewer)->getJson('/api/v1/dashboard/portfolio')->assertOk()->assertJsonPath('data.projects.0.code', 'OBRA-1');
        $this->as($this->viewer)->getJson('/api/v1/dashboard/reports')->assertForbidden();
        $this->as($this->viewer)->get('/api/v1/dashboard/reports/PORTFOLIO?format=pdf')->assertForbidden();
    }
}
