<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Component;

/** Catálogo de reportes: los de la empresa se descargan directo; los de una obra, para la obra elegida arriba. */
class Reports extends Component
{
    public string $search = '';

    public ?string $project = null;

    public ?string $projectLabel = null;

    public function pick(string $id, string $label): void
    {
        $this->project = $id;
        $this->projectLabel = $label;
        $this->search = '';
    }

    public function clear(): void
    {
        $this->project = null;
        $this->projectLabel = null;
    }

    public function render()
    {
        $catalog = $this->api('GET', 'dashboard/reports')['data'];
        $options = $this->can('DSH_REPORTS', 'view') && ! $this->project
            ? $this->api('GET', 'project-picker', ['module' => 'DSH_REPORTS', 'q' => $this->search, 'page' => 1])['data'] : [];

        return view('livewire.dashboard.reports', [
            'catalog' => $catalog, 'groups' => array_values(array_unique(array_column($catalog, 'group'))), 'options' => array_slice($options, 0, 8),
        ])->title('Reportes');
    }
}
