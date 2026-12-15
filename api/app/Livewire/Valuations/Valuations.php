<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;

/** Valuaciones de una obra: avance acumulado, anticipo y la lista de valuaciones. */
class Valuations extends Component
{
    public const STATUS = ['DRAFT' => ['Borrador', 'gray'], 'SUBMITTED' => ['Por aprobar', 'yellow'], 'APPROVED' => ['Aprobada', 'teal']];

    public string $projectId;

    public bool $createOpen = false;

    public array $form = [];

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    public function create(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'add_new');
        $this->resetValidation();
        $this->form = ['period_start' => '', 'period_end' => '', 'label' => '', 'is_final' => false];
        $this->createOpen = true;
    }

    public function store(): void
    {
        $this->resetValidation();
        $this->authorizeModule('VAL_VALUATIONS', 'add_new');
        $r = $this->api('POST', "valuations/{$this->projectId}", [
            'period_start' => $this->form['period_start'] ?: null, 'period_end' => $this->form['period_end'] ?: null,
            'label' => $this->form['label'], 'is_final' => (bool) $this->form['is_final'],
        ], 'form');
        $this->toast("Valuación Nº {$r['data']['number']} creada.");
        $this->redirectRoute('val.valuation', ['id' => $this->projectId, 'vid' => $r['data']['id']], navigate: true);
    }

    public static function statusBadge(string $s): string
    {
        return \App\Support\Web\Ui::badge(...self::STATUS[$s]);
    }

    public function render()
    {
        ['project' => $p, 'data' => $d] = $this->api('GET', "valuations/{$this->projectId}");

        return view('livewire.valuations.valuations', [
            'p' => $p, 'd' => $d, 'cur' => $p['currency_code'],
            'open' => collect($d['valuations'])->firstWhere(fn ($v) => $v['status'] !== 'APPROVED'),
            'final' => collect($d['valuations'])->contains('is_final', true),
        ])->title($p['code'].' · Valuaciones');
    }
}
