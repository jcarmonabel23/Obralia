<?php

namespace App\Livewire\Projects;

use App\Livewire\Component;
use App\Support\Web\Options;

/** Explosión de insumos: cantidades, costo e incidencia de cada insumo, con su precio propio en la obra. */
class BudgetInputs extends Component
{
    public array $project;

    public bool $edit = false;

    public string $type = 'ALL';

    public string $term = '';

    public string $order = 'code';

    public bool $formOpen = false;

    public ?string $rowId = null;

    public array $form = [];

    protected function base(): string
    {
        return "projects/{$this->project['id']}/budget/inputs";
    }

    protected function list(): array
    {
        return $this->api('GET', $this->base());
    }

    public function open(?string $id = null): void
    {
        $this->resetErrorBag();
        $this->rowId = $id;
        if ($id) {
            $r = collect($this->list()['data'])->firstWhere('id', $id);
            $this->form = array_intersect_key($r, array_flip(['input_type', 'code', 'description', 'unit_code', 'price', 'currency_code', 'waste_pct', 'depreciation']));
        } else {
            $this->form = ['input_type' => $this->type === 'ALL' ? 'MATERIAL' : $this->type, 'currency_code' => $this->project['currency_code'], 'price' => 0, 'waste_pct' => 0, 'depreciation' => 1];
        }
        $this->formOpen = true;
    }

    public function save(): void
    {
        $v = $this->form;
        $body = ['code' => mb_strtoupper(trim((string) ($v['code'] ?? ''))), 'description' => $v['description'] ?? null, 'unit_code' => $v['unit_code'] ?? null,
            'price' => $v['price'] ?? null, 'currency_code' => $v['currency_code'] ?? null, 'waste_pct' => $v['waste_pct'] ?? 0, 'depreciation' => $v['depreciation'] ?? 0];
        if ($this->rowId) {
            $r = $this->api('PUT', $this->base().'/'.$this->rowId, $body, 'form');
            $this->toast('Insumo guardado. '.($r['changed'] ?? 0).' partida(s) recalculada(s).');
        } else {
            $this->api('POST', $this->base(), $body + ['input_type' => $v['input_type']], 'form');
            $this->toast('Insumo creado. Ya puede usarlo en los análisis de esta obra.');
        }
        $this->formOpen = false;
        $this->dispatch('budget-changed');
    }

    public function remove(string $id): void
    {
        $this->api('DELETE', $this->base().'/'.$id);
        $this->toast('Insumo eliminado.');
        $this->dispatch('budget-changed');
    }

    public function render()
    {
        $q = $this->list();
        $t = mb_strtolower(trim($this->term));
        $rows = collect($q['data'])->filter(fn ($r) => ($this->type === 'ALL' || $r['input_type'] === $this->type)
            && ($t === '' || str_contains(mb_strtolower($r['code'].' '.$r['description']), $t)));
        if ($this->order === 'cost') {
            $rows = $rows->sortByDesc(fn ($r) => (float) $r['total']);
        }
        $units = collect($this->api('GET', 'projects/lookups/catalogs')['units'] ?? [])->mapWithKeys(fn ($u) => [$u['code'] => $u['code']])->all();

        return view('livewire.projects.budget-inputs', [
            'rows' => $rows->values()->all(), 'totals' => $q['totals'], 'cur' => $this->project['currency_code'],
            'fields' => [
                ['name' => 'input_type', 'label' => 'Tipo', 'type' => 'select', 'options' => Options::INPUT_TYPE, 'required' => true, 'disabledOnEdit' => true, 'live' => true],
                ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
                ['name' => 'description', 'label' => 'Descripción', 'type' => 'textarea', 'required' => true],
                ['name' => 'unit_code', 'label' => 'Unidad', 'type' => 'select', 'options' => $units, 'hidden' => fn ($v) => ($v['input_type'] ?? '') !== 'MATERIAL'],
                ['name' => 'price', 'label' => 'Precio (salario diario en mano de obra)', 'type' => 'number', 'min' => 0, 'required' => true],
                ['name' => 'currency_code', 'label' => 'Moneda', 'type' => 'select', 'options' => Options::CURRENCY, 'required' => true],
                ['name' => 'waste_pct', 'label' => 'Desperdicio %', 'type' => 'number', 'min' => 0, 'hidden' => fn ($v) => ($v['input_type'] ?? '') !== 'MATERIAL'],
                ['name' => 'depreciation', 'label' => 'Depreciación por día (factor)', 'type' => 'number', 'min' => 0, 'hidden' => fn ($v) => ($v['input_type'] ?? '') !== 'EQUIPMENT'],
            ],
        ]);
    }
}
