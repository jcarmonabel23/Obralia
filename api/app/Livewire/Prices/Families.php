<?php

namespace App\Livewire\Prices;

use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;
use Livewire\Attributes\Url;

class Families extends CrudPage
{
    public const MONTHS = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    #[Url(except: 'MATERIAL')]
    public string $type = 'MATERIAL';

    /** Familia abierta en el panel de índices. */
    public ?string $fam = null;

    public array $idx = [];

    public function updatedType(): void
    {
        $this->page = 1;
        $this->fam = null;
    }

    protected function config(): array
    {
        return ['title' => 'Familias e índices', 'entity' => 'Familia', 'module' => 'PRC_FAMILIES', 'path' => 'prices/families', 'perPage' => 50,
            'subtitle' => 'Agrupan los insumos para la fórmula polinómica; cada familia lleva su serie mensual de índices (BCV/INE).'];
    }

    protected function params(): array
    {
        return ['input_type' => $this->type];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<b>'.e($r['code']).'</b>'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'reference', 'label' => 'Referencia', 'hide' => 'md'],
            ['key' => 'inputs_count', 'label' => 'Insumos', 'type' => 'num', 'decimals' => 0],
            ['key' => 'indexes_count', 'label' => 'Índices', 'type' => 'num', 'decimals' => 0],
        ];
    }

    protected function rowActions(array $row): string
    {
        return '<button type="button" class="btn btn-subtle btn-icon" wire:click="openIndexes(\''.$row['id'].'\')" title="Índices" aria-label="Índices">'.Ui::icon('chart-line', 16).'</button>';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'input_type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => Options::INPUT_TYPE, 'disabledOnEdit' => true],
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
            ['name' => 'name', 'label' => 'Nombre', 'required' => true, 'span' => 2],
            ['name' => 'reference', 'label' => 'Referencia (serie BCV/INE)'],
            ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['input_type' => $this->type, 'is_active' => true];
    }

    protected function filtersView(): ?string
    {
        return 'livewire.prices.families-filter';
    }

    public function openIndexes(string $id): void
    {
        $this->fam = $id;
        $this->idx = ['year' => (int) now()->year, 'month' => (int) now()->month, 'value' => ''];
        $this->resetErrorBag();
    }

    public function saveIndex(): void
    {
        $this->api('PUT', "prices/families/{$this->fam}/indexes", ['indexes' => [['year' => (int) $this->idx['year'], 'month' => (int) $this->idx['month'], 'value' => $this->idx['value']]]], 'idx');
        $this->idx['value'] = '';
        $this->toast('Índice guardado.');
    }

    public function deleteIndex(string $id): void
    {
        $this->api('DELETE', "prices/families/{$this->fam}/indexes/{$id}");
    }

    protected function with(): array
    {
        if (! $this->fam) {
            return ['family' => null];
        }

        return [
            'family' => $this->find($this->fam),
            'indexes' => $this->api('GET', "prices/families/{$this->fam}/indexes")['data'] ?? [],
        ];
    }

    protected function view(): string
    {
        return 'livewire.prices.families';
    }
}
