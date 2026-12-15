<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Home;
use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Support\Context\DbContext;
use Livewire\Livewire;

/** Interfaz web, fase 12.8: tablero, alertas y reportes. */
class WebDashboardTest extends ObraliaTestCase
{
    public function test_dashboard_alerts_and_reports(): void
    {
        $c = $this->company('A');
        ExchangeRate::create(['rate_date' => '2026-01-02', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        $tpl = DbContext::forCompany($c->id, function () {
            $book = PriceBook::where('is_default', true)->value('id');
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'PARTIDA UNO', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 1]);

            return $t->id;
        });
        $s = $this->login($this->user('ana@test.local', [$c->id => [true, []]])->email);
        $this->user('luis@test.local', [$c->id => [true, []]]);
        $pid = $this->as($s)->postJson('/api/v1/projects', ['name' => 'Obra del tablero', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16, 'status' => 'IN_PROGRESS'])->json('data.id');
        $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [['template_id' => $tpl, 'quantity' => 50]]])->assertCreated();
        $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $vid = $this->as($s)->postJson("/api/v1/valuations/{$pid}", ['period_end' => '2026-02-28'])->json('data.id');
        $item = $this->as($s)->getJson("/api/v1/valuations/{$pid}/{$vid}")->json('data.rows.0.id');
        $this->as($s)->putJson("/api/v1/valuations/{$pid}/{$vid}/items", ['lines' => [['budget_item_id' => $item, 'quantity' => 10]]])->assertOk();
        $this->as($s)->postJson("/api/v1/valuations/{$pid}/{$vid}/submit")->assertOk();

        // Tablero de otra persona: ve la valuación por aprobar, la cartera, las tasas y las cifras.
        $this->webAs('luis@test.local', '/')->get('/')->assertSee('Hola, luis@test.local')->assertSee('Cartera de obras')->assertSee('Tasa BCV')->assertSee('Conversor');
        $this->get('/tablero')->assertRedirect('/');
        Livewire::test(Home::class)->assertSee('por aprobar')->set('filter', 'all')->assertSee('Obra del tablero')->set('q', 'zzz')->assertSee('No hay obras con este filtro');

        // Alertas por nivel.
        $this->get('/tablero/alertas')->assertOk()->assertSee('Valuación Nº 1 por aprobar');
        Livewire::test(Dashboard\Alerts::class)->set('level', 'info')->assertSee('por aprobar')->set('level', 'critical')->assertDontSee('Valuación Nº 1 por aprobar');

        // Reportes: los de una obra piden la obra.
        $this->get('/tablero/reportes')->assertOk()->assertSee('Cartera de obras')->assertSee('Elija una obra');
        Livewire::test(Dashboard\Reports::class)->set('search', 'Obra del')->assertSee('Obra del tablero')->call('pick', $pid, 'Obra del tablero')
            ->assertDontSee('Elija una obra')->assertSee('project='.$pid, false);
        $this->get(route('report.export', ['code' => 'PORTFOLIO', 'format' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('report.export', ['code' => 'BUDGET', 'format' => 'pdf', 'project' => $pid]))->assertOk()->assertHeader('content-disposition');
        $this->get(route('report.export', ['code' => 'BUDGET', 'format' => 'pdf']))->assertNotFound();
        $this->get(route('report.export', ['code' => 'NADA', 'format' => 'pdf']))->assertNotFound();
        $this->get(route('dashboard.export', ['format' => 'pdf']))->assertOk()->assertHeader('content-disposition');
    }
}
