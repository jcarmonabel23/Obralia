<?php

namespace Tests\Feature;

use App\Livewire\Projects;
use App\Livewire\Schedule;
use App\Models\BudgetItem;
use App\Models\ExchangeRate;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\PriceBook;
use App\Models\Project;
use App\Support\Context\DbContext;
use Livewire\Livewire;

/** Interfaz web, fase 12.5: cronograma. */
class WebScheduleTest extends ObraliaTestCase
{
    public function test_schedule_screens(): void
    {
        $c = $this->company('A');
        ExchangeRate::create(['rate_date' => '2026-01-10', 'rate_type' => 'BCV', 'rate' => '100', 'source' => 'MANUAL', 'status' => 'APPROVED']);
        $tpl = DbContext::forCompany($c->id, function () {
            $book = PriceBook::where('is_default', true)->value('id');
            $man = Input::create(['price_book_id' => $book, 'input_type' => 'LABOR', 'code' => 'OBRERO', 'description' => 'OBRERO', 'price' => 20, 'currency_code' => 'USD']);
            $t = ItemTemplate::create(['price_book_id' => $book, 'code' => 'P1', 'description' => 'PARTIDA UNO', 'unit_code' => 'M3', 'yield' => 10]);
            ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $man->id, 'quantity' => 2, 'order_list' => 0]);

            return $t->id;
        });
        $this->user('ana@test.local', [$c->id => [true, []]]);
        $this->webAs('ana@test.local', '/cronograma/gantt');

        Livewire::test(Projects\Projects::class)->call('create')->set('form.name', 'Obra cronograma')->set('form.budget_date', '2026-01-15')
            ->set('form.start_date', '2026-02-02')->set('form.duration_days', 60)->call('save')->assertHasNoErrors();
        $pid = Project::where('name', 'Obra cronograma')->value('id');
        Livewire::test(Projects\Budget::class, ['id' => $pid])->call('openAdd')->call('toggle', $tpl)->set("picked.{$tpl}.quantity", 100)->call('addItems')
            ->call('openAdd')->call('toggle', $tpl)->set("picked.{$tpl}.quantity", 50)->call('addItems');
        [$a, $b] = BudgetItem::where('project_id', $pid)->orderBy('position')->pluck('id')->all();

        // Listados de cada vista.
        $this->get('/cronograma/gantt')->assertOk()->assertSee('Obra cronograma');
        $this->get('/cronograma/desembolsos')->assertOk()->assertSee('Desembolsos y curva S');

        // Gantt: encadenar, ajustar una partida, calendario y líneas base.
        $this->get("/cronograma/gantt/{$pid}")->assertOk()->assertSee('PARTIDA UNO')->assertSee('Sin precedencias');
        $g = Livewire::test(Schedule\Gantt::class, ['id' => $pid])->set('scope', 'ALL')->call('sequence')->assertHasNoErrors()->assertSee('1FC');
        $g->call('openTask', $b)->set('task.crews', 2)->call('saveTask')->assertSet('taskError', null)->assertSet('taskOpen', false);
        $g->call('openTask', $a)->call('addPred')->set('task.preds.0.id', $b)->call('saveTask')->assertNotSet('taskError', null); // ciclo
        $g->call('openCalendar')->set('newHoliday', '2026-02-16')->call('addHoliday')->call('saveCalendar')->assertHasNoErrors();
        $this->assertSame(['2026-02-16'], DbContext::forCompany($c->id, fn () => Project::find($pid)->holidays));
        $g->set('baselineName', 'Contrato')->call('saveBaseline')->assertHasNoErrors()->assertSee('Línea base: Contrato');
        $g->set('zoom', 'DAY')->assertSee('Plazo')->set('onlyCritical', true)->set('zoom', 'MONTH');

        // Desembolsos y recursos.
        Livewire::test(Schedule\Cashflow::class, ['id' => $pid])->assertSee('Curva S')->assertSee('Línea base: Contrato')
            ->set('unit', 'WEEK')->assertSee('Semana del')->set('view', 'items')->assertSee('PARTIDA UNO');
        Livewire::test(Schedule\Resources::class, ['id' => $pid])->assertSee('OBRERO')->assertSee('Máximo simultáneo')
            ->set('pick', DbContext::forCompany($c->id, fn () => \App\Models\ProjectInput::where('project_id', $pid)->value('id')))->assertSee('Ver el total')
            ->set('type', 'EQUIPMENT')->assertSee('La obra no usa equipos');

        $this->get(route('schedule.export', ['id' => $pid, 'what' => 'cashflow', 'format' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->get(route('schedule.export', ['id' => $pid, 'what' => 'otro', 'format' => 'xlsx']))->assertNotFound();
    }
}
