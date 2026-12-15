<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;

/** Reconsideraciones de precios de una obra: una por valuación aprobada y método. */
class Escalations extends Component
{
    /** Métodos: [rótulo, corto, qué hace]. */
    public const METHODS = [
        'POLYNOMIAL' => ['Fórmula polinómica', 'Polinómica', 'Ajusta lo valuado con los índices de cada familia de insumos (mes del presupuesto contra mes de ejecución), según su incidencia en los análisis de precio.'],
        'INPUTS' => ['Variación de precios de insumos', 'Por insumos', 'Recalcula cada partida valuada con los precios nuevos de sus insumos (materiales, equipos y mano de obra).'],
        'EXCHANGE' => ['Diferencial cambiario', 'Cambiaria', 'Para contratos en bolívares con insumos en divisas: recalcula cada partida valuada con la tasa de la ejecución.'],
    ];

    public string $projectId;

    public bool $createOpen = false;

    public array $form = [];

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    public function create(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'add_new');
        $this->resetValidation();
        $this->form = ['valuation_id' => '', 'method' => '', 'escalation_date' => now()->toDateString(), 'notes' => ''];
        $this->createOpen = true;
    }

    public function updatedFormValuationId(): void
    {
        $this->form['method'] = '';
    }

    public function store(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'add_new');
        $this->resetValidation();
        $r = $this->api('POST', "escalations/{$this->projectId}", [
            'valuation_id' => $this->form['valuation_id'] ?: null, 'method' => $this->form['method'] ?: null,
            'escalation_date' => $this->form['escalation_date'], 'notes' => $this->form['notes'],
        ], 'form');
        $this->toast("Reconsideración Nº {$r['data']['number']} creada.");
        $this->redirectRoute('esc.escalation', ['id' => $this->projectId, 'eid' => $r['data']['id']], navigate: true);
    }

    public function render()
    {
        ['project' => $p, 'data' => $d] = $this->api('GET', "escalations/{$this->projectId}");
        $free = array_values(array_filter($d['valuations'], fn ($v) => collect($d['methods'])->contains(fn ($m) => empty($v['escalations'][$m]))));

        return view('livewire.valuations.escalations', [
            'p' => $p, 'd' => $d, 'cur' => $p['currency_code'], 'free' => $free,
            'val' => collect($d['valuations'])->firstWhere('id', $this->form['valuation_id'] ?? null),
        ])->title($p['code'].' · Reconsideraciones');
    }
}
