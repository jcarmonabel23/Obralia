<?php

namespace Tests\Feature;

use App\Livewire\Valuations;
use App\Models\ChangeOrder;
use App\Models\Escalation;
use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use Livewire\Livewire;
use App\Support\Context\DbContext;

/** Interfaz web, fase 12.7: actas de modificación, reconsideraciones y cierre. */
class WebClosingTest extends ObraliaTestCase
{
    public function test_change_orders_escalations_and_closing(): void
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
        $s = $this->login($this->user('elabora@test.local', [$c->id => [true, []]])->email);
        $s2 = $this->login($this->user('aprueba@test.local', [$c->id => [true, []]])->email);
        $pid = $this->as($s)->postJson('/api/v1/projects', ['name' => 'Obra por cerrar', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16])->json('data.id');
        [$a, $b] = $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [
            ['template_id' => $tpl, 'quantity' => 50], ['template_id' => $tpl, 'quantity' => 20],
        ]])->json('data.ids');
        $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();
        $vid = $this->as($s)->postJson("/api/v1/valuations/{$pid}", ['period_end' => '2026-02-28'])->json('data.id');
        $this->as($s)->putJson("/api/v1/valuations/{$pid}/{$vid}/items", ['lines' => [['budget_item_id' => $a, 'quantity' => 30]]])->assertOk();
        $this->as($s)->postJson("/api/v1/valuations/{$pid}/{$vid}/submit")->assertOk();
        $this->as($s2)->postJson("/api/v1/valuations/{$pid}/{$vid}/approve")->assertOk();

        // Actas de modificación.
        $this->webAs('elabora@test.local', '/valuaciones/modificaciones')->get("/valuaciones/modificaciones/{$pid}")->assertOk()->assertSee('Aún no hay actas de modificación');
        Livewire::test(Valuations\ChangeOrders::class, ['id' => $pid])->call('create')->set('form.title', '')->call('store')->assertHasErrors('form.title')
            ->set('form.title', 'Ajuste de fundaciones')->call('store')->assertHasNoErrors()->assertRedirect();
        $cid = ChangeOrder::withoutGlobalScopes()->where('project_id', $pid)->value('id');
        $this->get("/valuaciones/modificaciones/{$pid}/{$cid}")->assertOk()->assertSee('Ajuste de fundaciones')->assertSee('Sin aumentos ni disminuciones');
        $co = Livewire::test(Valuations\ChangeOrder::class, ['id' => $pid, 'cid' => $cid])->set('filter', 'all')
            ->set("qty.{$a}", -25)->call('saveChanges')->assertSee('por debajo de lo ya valuado')
            ->set("qty.{$a}", 10)->set("qty.{$b}", -5)->call('saveChanges')->assertSet('problem', null)->assertSee('60,00')
            ->call('openExtra')->set('extraMode', 'manual')->set('extra.description', 'MURO DE CONTENCIÓN')->set('extra.unit_code', 'm3')->set('extra.unit_price', 50)->set('extra.quantity', 4)
            ->call('saveExtra')->assertHasNoErrors()->assertSee('MURO DE CONTENCIÓN')->assertSet('extraOpen', false)
            ->call('openExtra')->call('saveExtra')->assertHasErrors('extra.template')
            ->call('openData')->set('dataForm.notes', 'Por instrucción del inspector')->call('saveData')->assertHasNoErrors()
            ->call('submit')->assertSee('Por aprobar');
        $extra = collect($co->instance()->render()->getData()['extras'])->first()['id'];
        $co->call('showApu', $extra)->assertSee('precio convenido');
        $this->assertSame('SUBMITTED', ChangeOrder::withoutGlobalScopes()->find($cid)->status);

        // Reconsideración por precios de insumos.
        Livewire::test(Valuations\Escalations::class, ['id' => $pid])->assertSee('Aún no hay reconsideraciones')->call('create')
            ->set('form.valuation_id', $vid)->set('form.method', 'INPUTS')->call('store')->assertHasNoErrors()->assertRedirect();
        $eid = Escalation::withoutGlobalScopes()->where('project_id', $pid)->value('id');
        $this->get("/reconsideraciones/listado/{$pid}/{$eid}")->assertOk()->assertSee('Precios de los insumos');
        $es = Livewire::test(Valuations\Escalation::class, ['id' => $pid, 'eid' => $eid])->set('filter', 'all')->assertSee('CEMENTO');
        $pi = $es->viewData('inputs')[0]['project_input_id'];
        $es->set("prices.{$pi}", 12)->assertSee('1 cambio(s) sin guardar')->call('savePrices')->assertSee('+20,00 %')
            ->call('openData')->set('dataForm.notes', 'Alza del cemento')->call('saveData')->assertSee('Alza del cemento');

        // Cierre: vista previa, iniciar, y no se envía con documentos abiertos.
        $this->get("/cierre/obras/{$pid}")->assertOk()->assertSee('Vista previa con lo aprobado');
        Livewire::test(Valuations\Closing::class, ['id' => $pid])->assertSee('Cuadro de cierre')->call('openData')->set('dataForm.completion_date', '2026-03-01')
            ->set('dataForm.closing_date', '2026-03-05')->call('saveData')->assertHasNoErrors()->assertSee('Cierre de obra')->assertSee('Borrador')
            ->call('submit')->assertNotSet('problem', null)->set('show', 'pending')->assertSee('PARTIDA UNO');

        // Otra persona aprueba el acta y la reconsideración, o la devuelve con motivo.
        $this->webAs('aprueba@test.local', "/valuaciones/modificaciones/{$pid}/{$cid}");
        Livewire::test(Valuations\ChangeOrder::class, ['id' => $pid, 'cid' => $cid])->call('approve')->assertSee('Aprobada');
        $this->assertSame('APPROVED', ChangeOrder::withoutGlobalScopes()->find($cid)->status);

        $this->get(route('val.export', ['what' => 'change', 'id' => $pid, 'vid' => $cid, 'format' => 'pdf']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('val.export', ['what' => 'escalation', 'id' => $pid, 'vid' => $eid, 'format' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('val.export', ['what' => 'closing', 'id' => $pid, 'doc' => 'act', 'format' => 'pdf']))->assertOk()->assertHeader('content-disposition');
    }
}
