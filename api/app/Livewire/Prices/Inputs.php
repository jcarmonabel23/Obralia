<?php

namespace App\Livewire\Prices;

use App\Livewire\Concerns\UsesCatalogs;
use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;
use Livewire\Attributes\Url;

class Inputs extends CrudPage
{
    use UsesCatalogs;

    #[Url(except: '')]
    public string $book = '';

    #[Url(except: 'MATERIAL')]
    public string $type = 'MATERIAL';

    #[Url(except: '')]
    public string $family = '';

    /** Insumo abierto en el historial de precios. */
    public ?string $hist = null;

    public bool $adjustOpen = false;

    public $pct = 10;

    public function mount(): void
    {
        $this->book = $this->book ?: (string) $this->defaultBook();
    }

    public function updatedBook(): void
    {
        $this->page = 1;
    }

    public function updatedType(): void
    {
        $this->page = 1;
        $this->family = '';
    }

    public function updatedFamily(): void
    {
        $this->page = 1;
    }

    protected function config(): array
    {
        $p = Ui::prefs();

        return ['title' => 'Insumos · '.Ui::INPUT_TYPE[$this->type], 'entity' => 'Insumo', 'module' => 'PRC_INPUTS', 'path' => 'prices/inputs',
            'subtitle' => 'Precios mostrados en '.($p['currency'] === 'USD' ? 'dólares' : 'bolívares').' con tasa '.($p['rateType'] === 'BCV' ? 'BCV' : 'paralela').'; el precio original se conserva en su moneda.'];
    }

    protected function params(): array
    {
        return array_filter(['price_book_id' => $this->book, 'input_type' => $this->type, 'family_id' => $this->family, 'sort' => 'code']);
    }

    protected function columns(): array
    {
        $cols = [
            ['key' => 'code', 'label' => 'Código', 'type' => 'mono'],
            ['key' => 'description', 'label' => 'Descripción'],
            ['key' => 'unit_code', 'label' => 'Unidad'],
            ['key' => 'family_name', 'label' => 'Familia', 'hide' => 'lg', 'fn' => fn ($r) => '<span class="line-clamp-1 text-xs dimmed">'.e($r['family_name'] ?? '—').'</span>'],
        ];
        if ($this->type === 'MATERIAL') {
            $cols[] = ['key' => 'waste_pct', 'label' => 'Desp. %', 'type' => 'num'];
        }
        if ($this->type === 'EQUIPMENT') {
            $cols[] = ['key' => 'depreciation', 'label' => 'Deprec.', 'type' => 'num', 'decimals' => 4];
        }

        return array_merge($cols, [
            ['key' => 'price', 'label' => $this->type === 'LABOR' ? 'Salario/día' : 'Precio', 'class' => 'num',
                'fn' => fn ($r) => '<span title="'.e('Original: '.Ui::money($r['price'], $r['currency_code'], 4).' · '.Ui::other($r['price'], $r['currency_code'])).'">'.e(Ui::fmt($r['price'], $r['currency_code'])).'</span>'],
            ['key' => 'price_date', 'label' => 'Fecha', 'type' => 'date', 'hide' => 'md'],
            ['key' => 'uses_count', 'label' => 'Usos', 'type' => 'num', 'decimals' => 0, 'hide' => 'md'],
        ]);
    }

    protected function rowActions(array $row): string
    {
        return '<button type="button" class="btn btn-subtle btn-icon dimmed" wire:click="$set(\'hist\', \''.$row['id'].'\')" title="Historial de precios" aria-label="Historial">'.Ui::icon('history', 16).'</button>';
    }

    protected function fields(): array
    {
        $t = $this->type;

        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
            ['name' => 'unit_code', 'label' => 'Unidad', 'type' => 'select', 'options' => $this->unitOptions(true)],
            ['name' => 'description', 'label' => 'Descripción', 'required' => true, 'type' => 'textarea', 'span' => 2],
            ['name' => 'family_id', 'label' => 'Familia', 'type' => 'select', 'options' => $this->familyOptions($t), 'span' => 2],
            ['name' => 'price', 'label' => $t === 'LABOR' ? 'Salario diario' : 'Precio / costo', 'type' => 'number', 'required' => true, 'step' => 'any'],
            ['name' => 'currency_code', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'options' => Options::CURRENCY],
            ['name' => 'waste_pct', 'label' => 'Desperdicio %', 'type' => 'number', 'step' => 'any', 'hidden' => fn () => $t !== 'MATERIAL'],
            ['name' => 'depreciation', 'label' => 'Depreciación (factor por día)', 'type' => 'number', 'step' => 'any', 'hint' => 'Ej.: 0,0015 = 0,15 % del costo por día', 'hidden' => fn () => $t !== 'EQUIPMENT'],
            ['name' => 'price_date', 'label' => 'Fecha del precio', 'type' => 'date'],
            ['name' => 'supplier', 'label' => 'Proveedor', 'hidden' => fn () => $t === 'LABOR'],
            ['name' => 'is_imported', 'label' => 'Importado', 'type' => 'switch', 'hidden' => fn () => $t === 'LABOR'],
            ['name' => 'is_active', 'label' => 'Activo', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['currency_code' => $this->bookCurrency($this->book), 'is_active' => true, 'is_imported' => false, 'waste_pct' => 0,
            'depreciation' => $this->type === 'EQUIPMENT' ? 0.001 : 0, 'price_date' => now()->toDateString()];
    }

    protected function fromForm(array $form, ?array $row): array
    {
        $keys = ['code', 'unit_code', 'description', 'family_id', 'price', 'currency_code', 'waste_pct', 'depreciation', 'price_date', 'supplier', 'is_imported', 'is_active'];

        return array_merge(array_intersect_key($form, array_flip($keys)), [
            'price_book_id' => $row['price_book_id'] ?? $this->book,
            'input_type' => $row['input_type'] ?? $this->type,
        ]);
    }

    protected function filtersView(): ?string
    {
        return 'livewire.prices.inputs-filter';
    }

    protected function headerView(): ?string
    {
        return 'livewire.prices.inputs-header';
    }

    public function adjust(): void
    {
        $r = $this->api('POST', 'prices/inputs/adjust', ['price_book_id' => $this->book, 'input_type' => $this->type, 'family_id' => $this->family ?: null, 'percent' => $this->pct], 'adj');
        $this->adjustOpen = false;
        $this->toast(($r['updated'] ?? 0).' precio(s) ajustado(s). El precio anterior quedó en el historial.');
    }

    protected function with(): array
    {
        return [
            'books' => $this->bookOptions(),
            'families' => $this->familyOptions($this->type),
            'input' => $this->hist ? $this->find($this->hist) : null,
            'history' => $this->hist ? ($this->api('GET', "prices/inputs/{$this->hist}/history")['data'] ?? []) : [],
        ];
    }

    protected function view(): string
    {
        return 'livewire.prices.inputs';
    }
}
