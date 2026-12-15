<?php

namespace Tests\Feature;

use App\Livewire\Valuations;
use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Models\Valuation;
use App\Support\Context\DbContext;
use Livewire\Livewire;

/** Interfaz web, fase 12.6: mediciones, valuaciones, anticipos y retenciones. */
class WebValuationsTest extends ObraliaTestCase
{
    public function test_valuation_screens(): void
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
        $this->user('aprueba@test.local', [$c->id => [true, []]]);
        $pid = $this->as($s)->postJson('/api/v1/projects', ['name' => 'Obra valuada', 'budget_date' => '2026-01-02', 'start_date' => '2026-01-05', 'vat_pct' => 16])->json('data.id');
        [$a, $b] = $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/items/import", ['items' => [
            ['template_id' => $tpl, 'quantity' => 50], ['template_id' => $tpl, 'quantity' => 20],
        ]])->json('data.ids');
        $this->as($s)->putJson("/api/v1/projects/{$pid}/budget/items/{$a}", ['assumed_price' => 100])->assertOk();
        $this->as($s)->postJson("/api/v1/projects/{$pid}/budget/protect")->assertOk();

        $this->webAs('elabora@test.local', '/valuaciones/listado')->get('/valuaciones/listado')->assertSee('Obra valuada')->assertSee('Protegido');
        $this->get('/obras/mediciones')->assertOk()->assertSee('Mediciones');

        // Retenciones y anticipo de la obra.
        $this->get("/valuaciones/retenciones/{$pid}")->assertOk()->assertSee('Retenciones de la carátula');
        Livewire::test(Valuations\Deductions::class, ['id' => $pid])->call('addRow', 0)->assertSet('dirty', true)->call('addRow')
            ->call('save')->assertSet('rows.0.name', 'Retención de fiel cumplimiento')->assertSet('dirty', false)->assertCount('rows', 1);
        $this->get("/valuaciones/anticipos/{$pid}")->assertOk()->assertSee('Anticipo pactado');
        Livewire::test(Valuations\Advances::class, ['id' => $pid])->set('pct', '10')->call('savePct')->assertHasNoErrors()
            ->call('create')->set('form.amount', '')->call('save')->assertHasErrors('form.amount')
            ->set('form.amount', 500)->set('form.reference', 'TRF-1')->call('save')->assertHasNoErrors()->assertSee('TRF-1')->assertSee('10,00 %');

        // Mediciones: cargar (dimensiones y cantidad directa), editar, eliminar; no se aprueban las propias.
        $this->get("/obras/mediciones/{$pid}")->assertOk()->assertSee('Resumen por partida');
        $m = Livewire::test(Valuations\Measurements::class, ['id' => $pid])->call('create')->set('form.budget_item_id', $a)
            ->set('form.length', 2)->set('form.width', 3)->set('form.times', 2)->assertSee('12,0000')->call('save', true)->assertSet('editOpen', true)
            ->set('form.quantity', 5)->call('save')->assertSet('editOpen', false)->assertSee('Por aprobar');
        $mids = collect($m->instance()->render()->getData()['rows'])->pluck('id')->all();
        $this->assertCount(2, $mids);
        $m->call('edit', $mids[1])->set('form.quantity', 4)->call('save')->assertSee('4,00')->call('remove', $mids[1]);
        $m->call('toggleAll', true)->assertSee('No puede aprobar mediciones que usted cargó');

        // Valuación: crear, cantidades, pasar de lo contratado, datos, enviar.
        Livewire::test(Valuations\Valuations::class, ['id' => $pid])->assertSee('Aún no hay valuaciones')->call('create')->set('form.period_end', '2026-02-28')
            ->call('store')->assertHasNoErrors()->assertRedirect();
        $vid = Valuation::withoutGlobalScopes()->where('project_id', $pid)->value('id');
        $this->get("/valuaciones/listado/{$pid}/{$vid}")->assertOk()->assertSee('Carátula')->assertSee('Retención de fiel cumplimiento');
        $v = Livewire::test(Valuations\Valuation::class, ['id' => $pid, 'vid' => $vid])->assertSee('Datos y retenciones')->assertDontSee('Traer mediciones')
            ->set("qty.{$a}", 60)->assertSee('1 cambio(s) sin guardar')->call('saveQuantities')->assertSee('pasan de lo contratado')
            ->call('submit')->assertSet('problem.message', fn ($x) => is_string($x))
            ->call('fillPending', $a)->call('saveQuantities')->assertDontSee('pasan de lo contratado')->assertSee('5.000,00')
            ->call('openData')->call('addRow', 2)->set('dataForm.notes', 'Primera valuación')->call('saveData')->assertHasNoErrors()->assertSee('Retención de ISLR')->assertSee('Primera valuación')
            ->set('filter', 'current')->assertViewHas('rows', fn ($r) => count(array_filter($r, fn ($x) => $x['row_type'] === 'ITEM')) === 1)->set('filter', 'all')
            ->call('submit')->assertSee('Por aprobar');
        $this->assertSame('SUBMITTED', Valuation::withoutGlobalScopes()->find($vid)->status);

        // Quien la envió no la aprueba; otra persona sí.
        $v->call('approve');
        $this->assertSame('SUBMITTED', Valuation::withoutGlobalScopes()->find($vid)->status);
        $this->webAs('aprueba@test.local', "/valuaciones/listado/{$pid}/{$vid}");
        Livewire::test(Valuations\Valuation::class, ['id' => $pid, 'vid' => $vid])->call('openReturn')->call('returnToDraft')->assertSet('returnOpen', true);
        Livewire::test(Valuations\Valuation::class, ['id' => $pid, 'vid' => $vid])->call('approve')->assertSee('Aprobada')->assertSee('Reabrir');
        Livewire::test(Valuations\Valuations::class, ['id' => $pid])->assertSee('Valuación Nº 1')->assertSee('Aprobada');

        $this->get(route('val.export', ['what' => 'valuation', 'id' => $pid, 'vid' => $vid, 'doc' => 'cover', 'format' => 'pdf']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('val.export', ['what' => 'measurements', 'id' => $pid, 'format' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('val.export', ['what' => 'otro', 'id' => $pid]))->assertNotFound();
    }
}
