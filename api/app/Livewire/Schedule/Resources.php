<?php

namespace App\Livewire\Schedule;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Histograma de personal y equipos: cuántos coinciden en obra en cada período. */
class Resources extends Component
{
    public const TYPES = ['LABOR' => 'Mano de obra', 'EQUIPMENT' => 'Equipos'];

    public string $projectId;

    #[Url(except: 'WEEK')]
    public string $unit = 'WEEK';

    #[Url(except: 'LABOR')]
    public string $type = 'LABOR';

    public ?string $pick = null;

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    public function updatedType(): void
    {
        $this->pick = null;
    }

    public function render()
    {
        $unit = in_array($this->unit, ['MONTH', 'WEEK'], true) ? $this->unit : 'WEEK';
        $type = isset(self::TYPES[$this->type]) ? $this->type : 'LABOR';
        ['project' => $p, 'data' => $r] = $this->api('GET', "schedule/{$this->projectId}/resources", ['unit' => $unit]);
        $rows = array_values(array_filter($r['rows'], fn ($x) => $x['input_type'] === $type));
        $chosen = collect($rows)->firstWhere('id', $this->pick);

        return view('livewire.schedule.resources', [
            'p' => $p, 'r' => $r, 'unit' => $unit, 'type' => $type, 'rows' => $rows, 'chosen' => $chosen, 'h' => $chosen ?? $r['totals'][$type],
        ])->title($p['code'].' · Personal y equipos');
    }
}
