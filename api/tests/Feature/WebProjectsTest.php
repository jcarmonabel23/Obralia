<?php

namespace Tests\Feature;

use App\Livewire\Projects;
use App\Models\BudgetItem;
use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Models\Project;
use App\Support\Context\DbContext;
use Livewire\Livewire;

/** Interfaz web, fase 12.4: obras y presupuesto. */
class WebProjectsTest extends ObraliaTestCase
{
    public function test_projects_and_budget_screens(): void
    {
        $c = $this->company('A');
        ExchangeRate::create(['rate_date' => '2026-01-10', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        [$tpl, $cem] = DbContext::forCompany($c->id, function () {
            \App\Models\Bonus::query()->delete();
            $book = PriceBook::where('is_default', true)->value('id');
            $cem = Input::create(['price_book_id' => $book, 'input_type' => 'MATERIAL', 'code' => 'CEM', 'description' => 'CEMENTO', 'unit_code' => 'UND', 'price' => 10, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'covenin_code' => 'E.2', 'description' => 'PARTIDA UNO', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $cem->id, 'quantity' => 2, 'order_list' => 0]);

            return [$t->id, $cem->id];
        });
        $this->user('ana@test.local', [$c->id => [true, []]]);
        $this->webAs('ana@test.local', '/obras/listado');

        // Obra: alta con porcentajes vacíos (toma los de la empresa), duplicado y usuarios asignados.
        $list = Livewire::test(Projects\Projects::class)->call('create')
            ->set('form.name', 'Obra web')->set('form.budget_date', '2026-01-15')->set('form.admin_pct', 10)->set('form.utility_pct', 10)
            ->call('save')->assertHasNoErrors()->assertSee('Obra web');
        $pid = Project::where('name', 'Obra web')->value('id');
        $list->call('openDuplicate', $pid)->set('dup.code', 'copia-1')->call('duplicate')->assertHasNoErrors();
        $this->assertTrue(Project::where('code', 'COPIA-1')->exists());
        $list->call('openTeam', $pid)->assertSee('Usuarios de')->call('saveTeam');
        Livewire::test(Projects\Budgets::class)->assertSee('Obra web')->assertSee('COPIA-1');

        // Presupuesto: agregar partidas de la base, capítulo, cantidad en la tabla, mover y operaciones.
        $this->get("/obras/presupuestos/{$pid}")->assertOk()->assertSee('Obra web');
        $b = Livewire::test(Projects\Budget::class, ['id' => $pid])->call('openAdd')->assertSee('PARTIDA UNO')
            ->call('toggle', $tpl)->set("picked.{$tpl}.quantity", 5)->call('addItems')->assertHasNoErrors()->assertSee('PARTIDA UNO');
        $item = BudgetItem::where('project_id', $pid)->where('row_type', 'ITEM')->firstOrFail();
        $b->call('openChapter', null, $item->id)->set('chapterName', 'obras preliminares')->call('saveChapter')->assertHasNoErrors()->assertSee('OBRAS PRELIMINARES');
        $b->call('saveQuantity', $item->id, '7');
        $this->assertEquals(7, (float) $item->fresh()->quantity);
        $b->call('saveQuantity', $item->id, '-1');
        $this->assertEquals(7, (float) $item->fresh()->quantity);
        $b->call('move', $item->id, -1)->call('op', 'recalculate')->call('op', 'sort');
        $b->set('tab', 'summary')->assertSee('Por capítulo');

        // Insumos de la obra: insumo propio y edición del precio (recalcula partidas).
        $pi = Livewire::test(Projects\BudgetInputs::class, ['project' => Project::find($pid)->toArray() + ['currency_code' => 'USD'], 'edit' => true])->assertSee('CEMENTO');
        $pi->call('open')->set('form.code', 'arena')->set('form.description', 'Arena propia')->set('form.price', 3)->call('save')->assertHasNoErrors()->assertSee('ARENA');
        $row = DbContext::forCompany($c->id, fn () => \App\Models\ProjectInput::where('project_id', $pid)->where('code', 'CEM')->firstOrFail());
        $pi->call('open', $row->id)->set('form.price', 20)->call('save')->assertHasNoErrors()->assertDispatched('budget-changed');

        // Partida: APU, insumos, datos y precio, llegar a un precio.
        $this->get("/obras/presupuestos/{$pid}/partidas/{$item->id}")->assertOk()->assertSee('Precio unitario');
        $d = Livewire::test(Projects\BudgetItem::class, ['id' => $pid, 'itemId' => $item->id])->call('startEditing')
            ->set('lkQ', 'are')->assertSee('Arena propia')->call('addLine', \App\Models\ProjectInput::where('project_id', $pid)->where('code', 'ARENA')->value('id'))
            ->call('saveLines')->assertHasNoErrors();
        $this->assertSame(2, \App\Models\BudgetItemInput::where('budget_item_id', $item->id)->count());
        $d->call('openData')->set('form.assumed_price', 99)->call('saveData')->assertHasNoErrors();
        $this->assertEquals(99, (float) $item->fresh()->assumed_price);
        $d->call('openSolve')->set('target', 150)->call('solve', false)->assertSet('solved.field', 'utility_pct')->call('solve', true);
        $this->assertNull($item->fresh()->assumed_price);

        // Descarga a través de la acción de la API (con su permiso).
        $this->get(route('budget.export', ['id' => $pid, 'doc' => 'budget', 'format' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->assertNotNull($cem);
    }
}
