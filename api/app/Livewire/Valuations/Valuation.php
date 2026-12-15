<?php

namespace App\Livewire\Valuations;

use App\Exceptions\ApiException;
use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Una valuación: cantidades del período por partida y su carátula. */
class Valuation extends Component
{
    public string $projectId;

    public string $valuationId;

    /** Cantidad de esta valuación por partida, tal como está en los campos. */
    public array $qty = [];

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Url(except: '')]
    public string $search = '';

    public ?array $problem = null;

    public bool $dataOpen = false;

    public array $dataForm = [];

    public array $ded = [];

    public bool $returnOpen = false;

    public string $reason = '';

    private ?array $loaded = null;

    /** Hubo un cambio después de leer la valuación: se vuelve a leer al dibujar. */
    private bool $stale = false;

    public function mount(string $id, string $vid): void
    {
        $this->projectId = $id;
        $this->valuationId = $vid;
        $this->syncQty($this->data());
    }

    private function base(): string
    {
        return "valuations/{$this->projectId}/{$this->valuationId}";
    }

    private function data(): array
    {
        return $this->loaded ??= $this->api('GET', $this->base());
    }

    private function syncQty(array $r): void
    {
        $this->loaded = $r;
        $this->stale = false;
        $this->qty = [];
        foreach ($r['data']['rows'] as $row) {
            if ($row['row_type'] === 'ITEM') {
                $this->qty[$row['id']] = (float) $row['quantity'] ? self::plain($row['quantity']) : '';
            }
        }
    }

    private static function plain(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
    }

    /** Partidas con cantidad distinta de la guardada: [id => cantidad]. */
    private function edits(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if ($r['row_type'] === 'ITEM' && array_key_exists($r['id'], $this->qty) && abs((float) ($this->qty[$r['id']] ?: 0) - (float) $r['quantity']) > 1e-9) {
                $out[$r['id']] = (float) ($this->qty[$r['id']] ?: 0);
            }
        }

        return $out;
    }

    /** Ejecuta una acción que puede fallar con una lista de partidas (se muestra como aviso con detalle). */
    private function run(callable $fn, string $ok): bool
    {
        $this->problem = null;
        $this->stale = true;
        try {
            $fn();
        } catch (ApiException $e) {
            if (is_array($e->details['items'] ?? null)) {
                $this->problem = ['message' => $e->getMessage(), 'items' => array_slice(array_map('strval', $e->details['items']), 0, 12)];

                return false;
            }
            throw $e;
        }
        $this->toast($ok);

        return true;
    }

    public function fillPending(string $itemId): void
    {
        $r = collect($this->data()['data']['rows'])->firstWhere('id', $itemId);
        if ($r && ($pending = (float) $r['budget'] - (float) $r['previous']) > 0) {
            $this->qty[$itemId] = self::plain(round($pending, 4));
        }
    }

    public function discard(): void
    {
        $this->syncQty($this->api('GET', $this->base()));
    }

    public function saveQuantities(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'edit');
        $edits = $this->edits($this->data()['data']['rows']);
        if (! $edits) {
            return;
        }
        $lines = array_map(fn ($id, $q) => ['budget_item_id' => $id, 'quantity' => $q], array_keys($edits), $edits);
        $this->run(fn () => $this->syncQty($this->api('PUT', $this->base().'/items', ['lines' => $lines])), 'Cantidades guardadas.');
    }

    public function fromMeasurements(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'edit');
        $this->run(fn () => $this->api('POST', $this->base().'/measurements'), 'Mediciones agregadas.') && $this->discard();
    }

    public function submit(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'edit');
        $this->run(fn () => $this->api('POST', $this->base().'/submit'), 'Valuación enviada a aprobación.');
    }

    public function approve(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'approve');
        $this->run(fn () => $this->api('POST', $this->base().'/approve'), 'Valuación aprobada: montos y tasa congelados.');
    }

    public function reopen(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'configure');
        $this->run(fn () => $this->api('POST', $this->base().'/reopen'), 'Valuación reabierta.');
    }

    public function openReturn(): void
    {
        $this->reason = '';
        $this->resetValidation();
        $this->returnOpen = true;
    }

    public function returnToDraft(): void
    {
        $this->resetValidation();
        $this->api('POST', $this->base().'/return', ['reason' => $this->reason], 'return');
        $this->returnOpen = false;
        $this->discard();
        $this->toast('Valuación devuelta a borrador.');
    }

    public function destroy(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'delete');
        $this->api('DELETE', $this->base());
        $this->toast('Valuación eliminada.');
        $this->redirectRoute('val.valuations', ['id' => $this->projectId], navigate: true);
    }

    public function openData(): void
    {
        $this->authorizeModule('VAL_VALUATIONS', 'edit');
        ['valuation' => $v, 'deductions' => $ded] = $this->data()['data'];
        $this->resetValidation();
        $this->dataForm = [
            'period_start' => substr($v['period_start'], 0, 10), 'period_end' => substr($v['period_end'], 0, 10), 'valuation_date' => substr($v['valuation_date'], 0, 10),
            'label' => $v['label'] ?? '', 'is_final' => (bool) $v['is_final'], 'notes' => $v['notes'] ?? '',
        ];
        $this->ded = Deductions::normalize($ded);
        $this->dataOpen = true;
    }

    public function addRow(?int $preset = null): void
    {
        $this->ded[] = $preset !== null && isset(Deductions::PRESETS[$preset]) ? Deductions::PRESETS[$preset] : ['name' => '', 'base' => 'GROSS', 'pct' => '0'];
    }

    public function removeRow(int $i): void
    {
        unset($this->ded[$i]);
        $this->ded = array_values($this->ded);
    }

    public function saveData(): void
    {
        $this->resetValidation();
        $this->authorizeModule('VAL_VALUATIONS', 'edit');
        $f = $this->dataForm;
        $r = $this->api('PUT', $this->base(), [
            'period_start' => $f['period_start'], 'period_end' => $f['period_end'], 'valuation_date' => $f['valuation_date'],
            'label' => $f['label'], 'is_final' => (bool) $f['is_final'], 'notes' => $f['notes'], 'deductions' => Deductions::payload($this->ded),
        ], 'dataForm');
        $this->dataOpen = false;
        $this->loaded = $r;
        $this->stale = false;
        $this->toast('Valuación actualizada.');
    }

    public function render()
    {
        if ($this->stale) {
            $this->loaded = null;
        }
        ['project' => $p, 'data' => $d] = $this->data();
        $rows = $d['rows'];
        $edits = $this->edits($rows);
        $s = mb_strtolower(trim($this->search));
        $keep = fn ($r) => $r['row_type'] === 'CHAPTER' || (
            ($this->filter !== 'current' || (float) ($edits[$r['id']] ?? $r['quantity']) !== 0.0)
            && ($this->filter !== 'pending' || (float) $r['remaining'] > 0)
            && ($s === '' || str_contains(mb_strtolower($r['description']), $s) || str_contains(mb_strtolower($r['code'] ?? ''), $s) || $r['number'] === $s));
        $shown = array_values(array_filter($rows, $keep));
        $shown = array_values(array_filter($shown, fn ($r, $i) => $r['row_type'] === 'ITEM' || (($shown[$i + 1]['row_type'] ?? null) === 'ITEM'), ARRAY_FILTER_USE_BOTH));
        $v = $d['valuation'];
        $me = $this->ctx()->userId();

        return view('livewire.valuations.valuation', [
            'p' => $p, 'd' => $d, 'v' => $v, 'rows' => $shown, 'edits' => $edits, 'cur' => $v['currency_code'],
            'editable' => $v['status'] === 'DRAFT' && $this->can('VAL_VALUATIONS', 'edit'),
            'mine' => $me && ($me === $v['created_by'] || $me === $v['submitted_by']), 'me' => $me,
        ])->title($p['code'].' · '.$v['title']);
    }
}
