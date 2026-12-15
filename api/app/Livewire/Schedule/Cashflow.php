<?php

namespace App\Livewire\Schedule;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Desembolsos programados por período y curva S, frente a la línea base activa. */
class Cashflow extends Component
{
    public string $projectId;

    #[Url(except: 'MONTH')]
    public string $unit = 'MONTH';

    public string $view = 'periods';

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    public function render()
    {
        $unit = in_array($this->unit, ['MONTH', 'WEEK'], true) ? $this->unit : 'MONTH';
        ['project' => $p, 'data' => $c] = $this->api('GET', "schedule/{$this->projectId}/cashflow", ['unit' => $unit]);

        return view('livewire.schedule.cashflow', ['p' => $p, 'c' => $c, 'unit' => $unit])->title($p['code'].' · Desembolsos');
    }
}
