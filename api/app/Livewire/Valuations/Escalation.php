<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;
use App\Livewire\Concerns\ApprovalDocument;
use Livewire\Attributes\Url;

/** Una reconsideración de precios: parámetros del método, detalle y lo que se reconoce. */
class Escalation extends Component
{
    use ApprovalDocument;

    public string $projectId;

    public string $escalationId;

    /** Meses (polinómica) o tasas (cambiaria) en edición. */
    public array $params = [];

    /** Precio nuevo por insumo de la obra (por insumos). */
    public array $prices = [];

    #[Url(except: 'changed')]
    public string $filter = 'changed';

    #[Url(except: '')]
    public string $search = '';

    public bool $dataOpen = false;

    public array $dataForm = [];

    private ?array $loaded = null;

    public function mount(string $id, string $eid): void
    {
        $this->projectId = $id;
        $this->escalationId = $eid;
        $this->sync($this->data());
    }

    private function base(): string
    {
        return "escalations/{$this->projectId}/{$this->escalationId}";
    }

    private function data(): array
    {
        return $this->loaded ??= $this->api('GET', $this->base());
    }

    private static function plain(mixed $v): string
    {
        return $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 8, '.', ''), '0'), '.');
    }

    /** Toma los parámetros y precios guardados. */
    private function sync(array $r): void
    {
        $this->loaded = $r;
        $this->stale = false;
        $e = $r['data']['escalation'];
        $this->params = [
            'base_month' => substr((string) ($e['base_month'] ?? ''), 0, 7), 'current_month' => substr((string) ($e['current_month'] ?? ''), 0, 7),
            'base_rate' => self::plain($e['base_rate'] ?? null), 'current_rate' => self::plain($e['current_rate'] ?? null),
        ];
        $this->prices = [];
        foreach ($r['data']['inputs'] ?? [] as $i) {
            $this->prices[$i['project_input_id']] = self::plain($i['current_value']);
        }
    }

    private function priceEdits(array $inputs): array
    {
        $out = [];
        foreach ($inputs as $i) {
            $v = $this->prices[$i['project_input_id']] ?? null;
            if ($v !== null && abs((float) ($v ?: 0) - (float) $i['current_value']) > 1e-9) {
                $out[$i['project_input_id']] = (float) ($v ?: 0);
            }
        }

        return $out;
    }

    public function discard(): void
    {
        $this->sync($this->api('GET', $this->base()));
    }

    public function recalc(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'edit');
        $method = $this->data()['data']['escalation']['method'];
        $body = $method === 'POLYNOMIAL'
            ? ['base_month' => $this->params['base_month'] ? $this->params['base_month'].'-01' : null, 'current_month' => $this->params['current_month'] ? $this->params['current_month'].'-01' : null]
            : ['base_rate' => $this->params['base_rate'] === '' ? null : (float) $this->params['base_rate'], 'current_rate' => $this->params['current_rate'] === '' ? null : (float) $this->params['current_rate']];
        $this->resetValidation();
        $this->attempt(fn () => $this->sync($this->api('PUT', $this->base(), $body, 'params')), 'Recalculada.');
    }

    public function savePrices(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'edit');
        $edits = $this->priceEdits($this->data()['data']['inputs'] ?? []);
        if ($edits) {
            $rows = array_map(fn ($id, $v) => ['project_input_id' => $id, 'price' => $v], array_keys($edits), $edits);
            $this->attempt(fn () => $this->sync($this->api('PUT', $this->base().'/prices', ['prices' => $rows])), 'Precios guardados y partidas recalculadas.');
        }
    }

    public function submit(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'edit');
        $this->attempt(fn () => $this->api('POST', $this->base().'/submit'), 'Reconsideración enviada a aprobación.');
    }

    public function approve(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'approve');
        $this->attempt(fn () => $this->api('POST', $this->base().'/approve'), 'Reconsideración aprobada.');
    }

    public function returnToDraft(): void
    {
        $this->sendBack($this->base().'/return', 'Devuelta a borrador.');
    }

    public function destroy(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'delete');
        $this->api('DELETE', $this->base());
        $this->toast('Reconsideración eliminada.');
        $this->redirectRoute('esc.escalations', ['id' => $this->projectId], navigate: true);
    }

    public function openData(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'edit');
        $e = $this->data()['data']['escalation'];
        $this->resetValidation();
        $this->dataForm = ['escalation_date' => substr($e['escalation_date'], 0, 10), 'notes' => $e['notes'] ?? ''];
        $this->dataOpen = true;
    }

    public function saveData(): void
    {
        $this->authorizeModule('ESC_ESCALATIONS', 'edit');
        $this->resetValidation();
        $this->stale = true;
        $this->api('PUT', $this->base(), $this->dataForm, 'dataForm');
        $this->dataOpen = false;
        $this->toast('Reconsideración actualizada.');
    }

    public function render()
    {
        if ($this->stale) {
            $this->loaded = null;
        }
        ['project' => $p, 'data' => $d] = $this->data();
        $e = $d['escalation'];
        $all = $d['inputs'] ?? [];
        $edits = $this->priceEdits($all);
        $s = mb_strtolower(trim($this->search));
        $inputs = array_values(array_filter($all, fn ($i) => ($this->filter === 'all' || isset($edits[$i['project_input_id']]) || abs((float) $i['current_value'] - (float) $i['base_value']) > 1e-9)
            && ($s === '' || str_contains(mb_strtolower($i['code']), $s) || str_contains(mb_strtolower($i['description']), $s))));
        $me = $this->ctx()->userId();
        $savedParams = $e['method'] === 'POLYNOMIAL'
            ? [substr((string) $e['base_month'], 0, 7), substr((string) $e['current_month'], 0, 7)] === [$this->params['base_month'], $this->params['current_month']]
            : [self::plain($e['base_rate']), self::plain($e['current_rate'])] === [(string) $this->params['base_rate'], (string) $this->params['current_rate']];

        return view('livewire.valuations.escalation', [
            'p' => $p, 'd' => $d, 'e' => $e, 's' => $d['summary'], 'inputs' => $inputs, 'edits' => $edits, 'me' => $me, 'paramsChanged' => ! $savedParams,
            'editable' => $e['status'] === 'DRAFT' && $this->can('ESC_ESCALATIONS', 'edit'),
            'mine' => $me && ($me === $e['created_by'] || $me === $e['submitted_by']),
        ])->title($p['code'].' · '.$e['name']);
    }
}
