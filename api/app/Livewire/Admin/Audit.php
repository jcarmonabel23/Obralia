<?php

namespace App\Livewire\Admin;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Auditoría: cambios en datos y accesos. */
class Audit extends Component
{
    #[Url(except: 'data')]
    public string $tab = 'data';

    public string $table = '';

    public string $action = '';

    public string $q = '';

    public int $page = 1;

    public ?int $sel = null;

    public function updated($prop): void
    {
        if (in_array($prop, ['table', 'action', 'q', 'tab'], true)) {
            $this->page = 1;
            $this->sel = null;
        }
    }

    public function goto(int $p): void
    {
        $this->page = max(1, $p);
    }

    public function render()
    {
        $data = $this->tab === 'data'
            ? $this->api('GET', 'admin/audit/data', array_filter(['table_name' => $this->table, 'action' => $this->action, 'page' => $this->page, 'perPage' => 50]))
            : $this->api('GET', 'admin/audit/access', array_filter(['q' => $this->q, 'page' => $this->page, 'perPage' => 50]));
        $row = $this->sel !== null && $this->tab === 'data' ? collect($data['data'])->firstWhere('id', $this->sel) : null;

        return view('livewire.admin.audit', ['list' => $data, 'row' => $row])->title('Auditoría');
    }
}
