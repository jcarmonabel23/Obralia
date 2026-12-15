<?php

namespace App\Livewire\Prices;

use App\Livewire\Concerns\UsesCatalogs;
use App\Livewire\CrudPage;
use App\Support\Web\Ui;
use Livewire\Attributes\Url;

class Items extends CrudPage
{
    use UsesCatalogs;

    #[Url(except: '')]
    public string $book = '';

    public function mount(): void
    {
        $this->book = $this->book ?: (string) $this->defaultBook();
    }

    public function updatedBook(): void
    {
        $this->page = 1;
    }

    protected function config(): array
    {
        return ['title' => 'Partidas y análisis de precios (APU)', 'entity' => 'Partida', 'module' => 'PRC_ITEMS', 'path' => 'prices/items',
            'subtitle' => 'Abra una partida para ver su APU calculado en US$ o Bs. con la tasa BCV o paralela.'];
    }

    protected function params(): array
    {
        return ['price_book_id' => $this->book];
    }

    protected function columns(): array
    {
        $cur = $this->bookCurrency($this->book);

        return [
            ['key' => 'code', 'label' => 'Código', 'type' => 'mono'],
            ['key' => 'covenin_code', 'label' => 'COVENIN', 'type' => 'mono', 'hide' => 'md'],
            ['key' => 'description', 'label' => 'Descripción', 'fn' => fn ($r) => '<span class="line-clamp-2">'.e($r['description']).'</span>'],
            ['key' => 'unit_code', 'label' => 'Unidad'],
            ['key' => 'yield', 'label' => 'Rend.', 'type' => 'num', 'hide' => 'sm'],
            ['key' => 'reference_price', 'label' => 'P.U. referencia', 'class' => 'num', 'hide' => 'md', 'fn' => fn ($r) => e(Ui::fmt($r['reference_price'], $cur))],
            ['key' => 'lines_count', 'label' => 'Insumos', 'type' => 'num', 'decimals' => 0, 'hide' => 'lg'],
        ];
    }

    protected function rowUrl(array $row): ?string
    {
        return route('prices.item', $row['id']);
    }

    protected function rowActions(array $row): string
    {
        return '<a href="'.e(route('prices.item', $row['id'])).'" wire:navigate class="btn btn-subtle btn-icon" title="Ver APU" aria-label="APU">'.Ui::icon('calculator', 16).'</a>';
    }

    public static function itemFields(array $units): array
    {
        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
            ['name' => 'covenin_code', 'label' => 'Código COVENIN', 'upper' => true],
            ['name' => 'description', 'label' => 'Descripción', 'required' => true, 'type' => 'textarea', 'span' => 2],
            ['name' => 'unit_code', 'label' => 'Unidad', 'type' => 'select', 'options' => $units],
            ['name' => 'yield', 'label' => 'Rendimiento (unidades por día)', 'type' => 'number', 'required' => true, 'step' => 'any'],
            ['name' => 'notes', 'label' => 'Notas', 'type' => 'textarea', 'span' => 2],
            ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch'],
        ];
    }

    public const ITEM_KEYS = ['code', 'covenin_code', 'description', 'unit_code', 'yield', 'notes', 'is_active'];

    protected function fields(): array
    {
        return self::itemFields($this->unitOptions());
    }

    protected function defaults(): array
    {
        return ['yield' => 1, 'is_active' => true];
    }

    protected function fromForm(array $form, ?array $row): array
    {
        return array_intersect_key($form, array_flip(self::ITEM_KEYS)) + ['price_book_id' => $row['price_book_id'] ?? $this->book];
    }

    protected function filtersView(): ?string
    {
        return 'livewire.prices.book-select';
    }

    protected function with(): array
    {
        return ['books' => $this->bookOptions()];
    }
}
