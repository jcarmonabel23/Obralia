<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;
use App\Livewire\Concerns\ApprovalDocument;
use App\Support\Web\Ui;
use Livewire\Attributes\Url;

/** Cierre de una obra: cuadro de cierre, liquidación y acta de terminación. Sin cierre, una vista previa con lo aprobado. */
class Closing extends Component
{
    use ApprovalDocument;

    public string $projectId;

    #[Url(except: 'all')]
    public string $show = 'all';

    public bool $dataOpen = false;

    public array $dataForm = [];

    private ?array $loaded = null;

    public function mount(string $id): void
    {
        $this->projectId = $id;
    }

    private function base(): string
    {
        return "closings/{$this->projectId}";
    }

    private function data(): array
    {
        return $this->loaded ??= $this->api('GET', $this->base());
    }

    public function openData(): void
    {
        $c = $this->data()['data']['closing'];
        $this->authorizeModule('CLS_CLOSING', $c ? 'edit' : 'add_new');
        $this->resetValidation();
        $today = now()->toDateString();
        $this->dataForm = [
            'closing_date' => substr((string) ($c['closing_date'] ?? $today), 0, 10), 'completion_date' => substr((string) ($c['completion_date'] ?? $today), 0, 10),
            'acceptance_date' => substr((string) ($c['acceptance_date'] ?? ''), 0, 10), 'observations' => $c['observations'] ?? '', 'notes' => $c['notes'] ?? '',
        ];
        $this->dataOpen = true;
    }

    public function saveData(): void
    {
        $exists = (bool) $this->data()['data']['closing'];
        $this->authorizeModule('CLS_CLOSING', $exists ? 'edit' : 'add_new');
        $this->resetValidation();
        $this->stale = true;
        $this->api($exists ? 'PUT' : 'POST', $this->base(), $this->dataForm, 'dataForm');
        $this->dataOpen = false;
        $this->toast($exists ? 'Cierre actualizado.' : 'Cierre iniciado.');
    }

    public function submit(): void
    {
        $this->authorizeModule('CLS_CLOSING', 'edit');
        $this->attempt(fn () => $this->api('POST', $this->base().'/submit'), 'Cierre enviado a aprobación.');
    }

    public function approve(): void
    {
        $this->authorizeModule('CLS_CLOSING', 'approve');
        $this->attempt(fn () => $this->api('POST', $this->base().'/approve'), 'Cierre aprobado: la obra queda terminada.');
    }

    public function returnToDraft(): void
    {
        $this->sendBack($this->base().'/return', 'Devuelto a borrador.');
    }

    public function destroy(): void
    {
        $this->authorizeModule('CLS_CLOSING', 'delete');
        $this->attempt(fn () => $this->api('DELETE', $this->base()), 'Cierre eliminado.');
    }

    public function render()
    {
        if ($this->stale) {
            $this->loaded = null;
        }
        ['project' => $p, 'data' => $d] = $this->data();
        $rows = $d['rows'];
        if ($this->show === 'pending') {
            $keep = [];
            foreach ($rows as $i => $r) {
                if ($r['row_type'] === 'ITEM') {
                    $keep[] = (float) $r['pending'] != 0;
                } else {
                    $next = null;
                    foreach (array_slice($rows, $i + 1) as $x) {
                        if ($x['row_type'] === 'CHAPTER' || (float) $x['pending'] != 0) {
                            $next = $x;
                            break;
                        }
                    }
                    $keep[] = ($next['row_type'] ?? null) === 'ITEM';
                }
            }
            $rows = array_values(array_filter($rows, fn ($r, $i) => $keep[$i], ARRAY_FILTER_USE_BOTH));
        }
        $c = $d['closing'];
        $me = $this->ctx()->userId();

        return view('livewire.valuations.closing', [
            'p' => $p, 'd' => $d, 'c' => $c, 's' => $d['summary'], 'rows' => $rows, 'me' => $me, 'cur' => Ui::SYMBOL[$p['currency_code']] ?? $p['currency_code'],
            'editable' => ($c['status'] ?? null) === 'DRAFT' && $this->can('CLS_CLOSING', 'edit'),
            'mine' => $c && $me && ($me === $c['created_by'] || $me === $c['submitted_by']),
        ])->title($p['code'].' · Cierre');
    }
}
