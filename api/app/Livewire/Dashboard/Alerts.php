<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Alertas del usuario: documentos por aprobar o devueltos, obras atrasadas o vencidas y tasas. Se calculan al abrir. */
class Alerts extends Component
{
    #[Url(except: 'all')]
    public string $level = 'all';

    public function render()
    {
        $r = $this->api('GET', 'dashboard/alerts')['data'];
        $list = $this->level === 'all' ? $r['alerts'] : array_values(array_filter($r['alerts'], fn ($a) => $a['level'] === $this->level));

        return view('livewire.dashboard.alerts', ['all' => $r['alerts'], 'counts' => $r['counts'], 'list' => $list])->title('Alertas');
    }
}
