<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;

/** Actas de modificación de una obra y cómo queda su contrato. */
class ChangeOrders extends Component
{
    public string $projectId;

    public bool $createOpen = false;

    public array $form = [];

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    public function create(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'add_new');
        $this->resetValidation();
        $this->form = ['title' => '', 'order_date' => now()->toDateString(), 'reason' => ''];
        $this->createOpen = true;
    }

    public function store(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'add_new');
        $this->resetValidation();
        $r = $this->api('POST', "change-orders/{$this->projectId}", $this->form, 'form');
        $this->toast("Acta Nº {$r['data']['number']} creada.");
        $this->redirectRoute('val.change', ['id' => $this->projectId, 'cid' => $r['data']['id']], navigate: true);
    }

    public function render()
    {
        ['project' => $p, 'data' => $d] = $this->api('GET', "change-orders/{$this->projectId}");

        return view('livewire.valuations.change-orders', [
            'p' => $p, 'd' => $d, 'cur' => $p['currency_code'], 'open' => collect($d['orders'])->firstWhere(fn ($o) => $o['status'] !== 'APPROVED'),
        ])->title($p['code'].' · Modificaciones');
    }
}
