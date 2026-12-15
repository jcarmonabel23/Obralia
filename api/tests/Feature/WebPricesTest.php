<?php

namespace Tests\Feature;

use App\Livewire\Prices;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\PriceBook;
use Livewire\Livewire;

/** Interfaz web, fase 12.3: base de precios. */
class WebPricesTest extends ObraliaTestCase
{
    public function test_price_book_screens(): void
    {
        $a = $this->company('A');
        $this->user('root@test.local', [$a->id => [true, []]], true);
        $this->webAs('root@test.local', '/precios/bases');

        Livewire::test(Prices\PriceBooks::class)->call('create')->set('form.code', 'b1')->set('form.name', 'Base uno')
            ->call('save')->assertHasNoErrors()->assertSee('B1');
        $book = PriceBook::where('code', 'B1')->firstOrFail();
        Livewire::test(Prices\Units::class)->call('create')->set('form.code', 'm3x')->set('form.name', 'Metro cúbico x')->call('save')->assertHasNoErrors();

        $in = Livewire::test(Prices\Inputs::class, ['book' => $book->id])->set('book', $book->id)->call('create')
            ->set('form.code', 'cem')->set('form.description', 'Cemento')->set('form.unit_code', 'M3X')->set('form.price', '10')
            ->call('save')->assertHasNoErrors()->assertSee('CEM');
        $cem = Input::where('code', 'CEM')->firstOrFail();
        $in->set('pct', 10)->call('adjust')->assertHasNoErrors();
        $this->assertEquals(11, (float) $cem->fresh()->price);
        $in->set('hist', $cem->id)->assertSee('Precio actual');
        $this->get('/precios/insumos?book='.$book->id)->assertOk()->assertSee('CEM');

        Livewire::test(Prices\Families::class)->call('create')->set('form.code', 'f1')->set('form.name', 'Cementos')->call('save')->assertHasNoErrors();

        $items = Livewire::test(Prices\Items::class)->set('book', $book->id)->call('create')
            ->set('form.code', 'p1')->set('form.description', 'Partida uno')->set('form.yield', 5)->call('save')->assertHasNoErrors();
        $tpl = ItemTemplate::where('code', 'P1')->firstOrFail();
        $this->get('/precios/partidas/'.$tpl->id)->assertOk()->assertSee('Partida uno');

        $d = Livewire::test(Prices\ItemDetail::class, ['id' => $tpl->id])->call('startEditing')
            ->set('lkQ', 'cem')->call('addLine', $cem->id)->set('lines.0.quantity', '2')->call('saveLines')->assertHasNoErrors()
            ->assertSee('Precio unitario');
        $this->assertSame(1, $tpl->lines()->count());
        $d->set('over.admin_pct', 500)->assertHasErrors('over.admin_pct')->set('over.admin_pct', '')->assertHasNoErrors();
        $d->call('openDuplicate')->set('dupCode', 'p2')->call('duplicate')->assertHasNoErrors();
        $this->assertTrue(ItemTemplate::where('code', 'P2')->exists());
    }
}
