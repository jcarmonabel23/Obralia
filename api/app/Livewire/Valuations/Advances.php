<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;

/** Anticipo de la obra: % que se amortiza en cada valuación y pagos recibidos. */
class Advances extends Component
{
    public string $projectId;

    public ?string $pct = null;

    public bool $editOpen = false;

    public ?string $editingId = null;

    public array $form = [];

    private ?array $loaded = null;

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    private function data(): array
    {
        return $this->loaded ??= $this->api('GET', "valuations/{$this->projectId}/advances");
    }

    public function savePct(): void
    {
        $this->authorizeModule('VAL_ADVANCES', 'edit');
        $this->api('PUT', "valuations/{$this->projectId}/advances/terms", ['advance_pct' => (float) ($this->pct ?: 0)], 'terms');
        $this->pct = null;
        $this->toast('Porcentaje de anticipo guardado.');
    }

    public function create(): void
    {
        $this->authorizeModule('VAL_ADVANCES', 'add_new');
        $this->resetValidation();
        $this->editingId = null;
        $this->form = ['received_on' => now()->toDateString(), 'reference' => '', 'amount' => '', 'notes' => ''];
        $this->editOpen = true;
    }

    public function edit(string $aid): void
    {
        $this->authorizeModule('VAL_ADVANCES', 'edit');
        $r = collect($this->data()['data']['rows'])->firstWhere('id', $aid) ?? abort(404);
        $this->resetValidation();
        $this->editingId = $aid;
        $this->form = ['received_on' => substr($r['received_on'], 0, 10), 'reference' => $r['reference'] ?? '', 'amount' => (float) $r['amount'], 'notes' => $r['notes'] ?? ''];
        $this->editOpen = true;
    }

    public function save(): void
    {
        $this->resetValidation();
        $this->authorizeModule('VAL_ADVANCES', $this->editingId ? 'edit' : 'add_new');
        $body = ['received_on' => $this->form['received_on'] ?: null, 'reference' => $this->form['reference'], 'notes' => $this->form['notes'],
            'amount' => $this->form['amount'] === '' ? null : (float) $this->form['amount']];
        $this->editingId
            ? $this->api('PUT', "valuations/{$this->projectId}/advances/{$this->editingId}", $body, 'form')
            : $this->api('POST', "valuations/{$this->projectId}/advances", $body, 'form');
        $this->editOpen = false;
        $this->toast('Anticipo guardado.');
    }

    public function remove(string $aid): void
    {
        $this->authorizeModule('VAL_ADVANCES', 'delete');
        $this->api('DELETE', "valuations/{$this->projectId}/advances/{$aid}");
        $this->toast('Anticipo eliminado.');
    }

    public function render()
    {
        $this->loaded = null;
        ['project' => $p, 'data' => $d] = $this->data();
        $this->pct ??= (string) (float) $d['status']['pct'];

        return view('livewire.valuations.advances', ['p' => $p, 's' => $d['status'], 'rows' => $d['rows'], 'cur' => $p['currency_code']])->title($p['code'].' · Anticipos');
    }
}
