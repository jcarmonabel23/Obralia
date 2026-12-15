<?php

namespace App\Livewire\Settings;

use App\Livewire\Component;
use App\Support\Web\Ui;
use Livewire\Attributes\Url;

/** Monedas y tasas de cambio: vigentes, histórico, consultas automáticas, carga manual y aprobación. */
class Rates extends Component
{
    #[Url(except: 'rates')]
    public string $tab = 'rates';

    public string $type = '';

    public string $status = '';

    public int $page = 1;

    public bool $manual = false;

    public array $new = [];

    public function updated($prop): void
    {
        if (in_array($prop, ['type', 'status'], true)) {
            $this->page = 1;
        }
    }

    public function goto(int $p): void
    {
        $this->page = max(1, $p);
    }

    public function fetchNow(): void
    {
        $r = $this->api('POST', 'settings/rates/fetch');
        foreach ($r['saved'] as $s) {
            $this->toast(Ui::RATE_LABEL[$s['type']].' '.Ui::date($s['date']).': Bs. '.Ui::num($s['rate'], 4));
        }
        foreach ($r['errors'] as $e) {
            $this->toast('Fuente no disponible: '.$e, 'error');
        }
        if (! $r['saved'] && ! $r['errors']) {
            $this->toast('Sin cambios: las tasas ya estaban registradas.', 'info');
        }
    }

    public function openManual(): void
    {
        $this->authorizeModule('SET_CURRENCIES', 'add_new');
        $this->resetErrorBag();
        $this->new = ['date' => now()->toDateString(), 'type' => 'PARALLEL', 'rate' => '', 'notes' => ''];
        $this->manual = true;
    }

    public function saveManual(): void
    {
        $this->api('POST', 'settings/rates', [
            'date' => $this->new['date'], 'type' => $this->new['type'],
            'rate' => $this->new['rate'] === '' ? null : $this->new['rate'], 'notes' => $this->new['notes'] ?: null,
        ], 'new');
        $this->manual = false;
        $this->toast('Tasa registrada. Queda pendiente de aprobación por otro usuario.');
    }

    public function act(string $id, string $action): void
    {
        abort_unless(in_array($action, ['approve', 'reject'], true), 404);
        $this->api('POST', "settings/rates/{$id}/{$action}");
        $this->toast($action === 'approve' ? 'Tasa aprobada.' : 'Tasa rechazada.');
    }

    public function render()
    {
        $list = $this->tab === 'rates'
            ? $this->api('GET', 'settings/rates', array_filter(['type' => $this->type, 'status' => $this->status, 'page' => $this->page, 'perPage' => 25]))
            : null;

        return view('livewire.settings.rates', [
            'latest' => Ui::rates(),
            'list' => $list,
            'runs' => $this->tab === 'runs' ? ($this->api('GET', 'settings/rates/runs')['data'] ?? []) : [],
            'me' => $this->ctx()->userId(),
        ])->title('Monedas y tasas');
    }
}
