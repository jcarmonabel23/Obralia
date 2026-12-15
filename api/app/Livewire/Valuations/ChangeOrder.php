<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;
use App\Livewire\Concerns\ApprovalDocument;
use Livewire\Attributes\Url;

/** Un acta de modificación: aumentos y disminuciones de partidas contratadas y obras extras. */
class ChangeOrder extends Component
{
    use ApprovalDocument;

    public string $projectId;

    public string $orderId;

    /** Variación por partida, tal como está en los campos. */
    public array $qty = [];

    #[Url(except: 'changed')]
    public string $filter = 'changed';

    #[Url(except: '')]
    public string $search = '';

    public bool $dataOpen = false;

    public array $dataForm = [];

    public bool $extraOpen = false;

    public ?string $extraId = null;

    public string $extraMode = 'book';

    public string $tplQ = '';

    public ?string $tplId = null;

    public array $extra = [];

    public ?string $apuId = null;

    public bool $apuOpen = false;

    private ?array $loaded = null;

    public function mount(string $id, string $cid): void
    {
        $this->projectId = $id;
        $this->orderId = $cid;
        $this->syncQty($this->data());
    }

    private function base(): string
    {
        return "change-orders/{$this->projectId}/{$this->orderId}";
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
            if ($row['row_type'] === 'ITEM' && empty($row['own_extra'])) {
                $this->qty[$row['id']] = (float) $row['change'] ? rtrim(rtrim(number_format((float) $row['change'], 4, '.', ''), '0'), '.') : '';
            }
        }
    }

    private function edits(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (array_key_exists($r['id'], $this->qty) && abs((float) ($this->qty[$r['id']] ?: 0) - (float) $r['change']) > 1e-9) {
                $out[$r['id']] = (float) ($this->qty[$r['id']] ?: 0);
            }
        }

        return $out;
    }

    public function discard(): void
    {
        $this->syncQty($this->api('GET', $this->base()));
    }

    public function saveChanges(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $edits = $this->edits($this->data()['data']['rows']);
        if ($edits) {
            $lines = array_map(fn ($id, $q) => ['budget_item_id' => $id, 'quantity' => $q], array_keys($edits), $edits);
            $this->attempt(fn () => $this->syncQty($this->api('PUT', $this->base().'/items', ['lines' => $lines])), 'Variaciones guardadas.');
        }
    }

    public function submit(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $this->attempt(fn () => $this->api('POST', $this->base().'/submit'), 'Acta enviada a aprobación.');
    }

    public function approve(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'approve');
        $this->attempt(fn () => $this->api('POST', $this->base().'/approve'), 'Acta aprobada: el contrato queda modificado.');
    }

    public function returnToDraft(): void
    {
        $this->sendBack($this->base().'/return', 'Acta devuelta a borrador.');
        $this->discard();
    }

    public function destroy(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'delete');
        $this->api('DELETE', $this->base());
        $this->toast('Acta eliminada.');
        $this->redirectRoute('val.changes', ['id' => $this->projectId], navigate: true);
    }

    public function openData(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $o = $this->data()['data']['order'];
        $this->resetValidation();
        $this->dataForm = ['title' => $o['title'], 'order_date' => substr($o['order_date'], 0, 10), 'reason' => $o['reason'] ?? '', 'notes' => $o['notes'] ?? ''];
        $this->dataOpen = true;
    }

    public function saveData(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $this->resetValidation();
        $this->stale = true;
        $this->api('PUT', $this->base(), $this->dataForm, 'dataForm');
        $this->dataOpen = false;
        $this->toast('Acta actualizada.');
    }

    // --- Obras extras ------------------------------------------------------------------------------

    public function openExtra(?string $itemId = null): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $this->resetValidation();
        $this->extraId = $itemId;
        $this->tplQ = '';
        $this->tplId = null;
        $r = $itemId ? collect($this->data()['data']['rows'])->firstWhere('id', $itemId) : null;
        $this->extraMode = ! $r || $r['code'] ? 'book' : 'manual';
        $this->extra = $r
            ? ['description' => $r['description'], 'unit_code' => $r['unit_code'] ?? '', 'unit_price' => $r['code'] ? '' : (float) $r['unit_price'], 'quantity' => (float) $r['change']]
            : ['description' => '', 'unit_code' => '', 'unit_price' => '', 'quantity' => ''];
        $this->extraOpen = true;
    }

    public function saveExtra(): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $this->resetValidation();
        $f = $this->extra;
        $price = $f['unit_price'] === '' || $f['unit_price'] === null ? null : (float) $f['unit_price'];
        $qty = $f['quantity'] === '' ? null : (float) $f['quantity'];
        if (! $this->extraId && $this->extraMode === 'book' && ! $this->tplId) {
            $this->addError('extra.template', 'Elija una partida de la base de precios.');

            return;
        }
        $this->stale = true;
        if ($this->extraId) {
            $this->api('PUT', $this->base()."/extras/{$this->extraId}", ['description' => $f['description'], 'unit_code' => $f['unit_code'], 'unit_price' => $price, 'quantity' => $qty], 'extra');
        } elseif ($this->extraMode === 'book') {
            $this->api('POST', $this->base().'/extras', ['template_id' => $this->tplId, 'quantity' => $qty] + ($price !== null ? ['unit_price' => $price] : []), 'extra');
        } else {
            $this->api('POST', $this->base().'/extras', ['description' => $f['description'], 'unit_code' => mb_strtoupper((string) $f['unit_code']), 'unit_price' => $price, 'quantity' => $qty], 'extra');
        }
        $this->extraOpen = false;
        $this->toast('Obra extra guardada.');
    }

    public function removeExtra(string $itemId): void
    {
        $this->authorizeModule('VAL_CHANGES', 'edit');
        $this->attempt(fn () => $this->api('DELETE', $this->base()."/extras/{$itemId}"), 'Obra extra quitada.');
    }

    public function showApu(string $itemId): void
    {
        $this->apuId = $itemId;
        $this->apuOpen = true;
    }

    public function render()
    {
        if ($this->stale) {
            $this->loaded = null;
        }
        ['project' => $p, 'data' => $d] = $this->data();
        $all = $d['rows'];
        $edits = $this->edits($all);
        $s = mb_strtolower(trim($this->search));
        $keep = fn ($r) => $r['row_type'] === 'CHAPTER' || (empty($r['own_extra'])
            && ($this->filter !== 'changed' || (float) ($edits[$r['id']] ?? $r['change']) !== 0.0)
            && ($s === '' || str_contains(mb_strtolower($r['description']), $s) || str_contains(mb_strtolower($r['code'] ?? ''), $s) || mb_strtolower($r['number']) === $s));
        $rows = array_values(array_filter($all, $keep));
        $rows = array_values(array_filter($rows, fn ($r, $i) => $r['row_type'] === 'ITEM' || (($rows[$i + 1]['row_type'] ?? null) === 'ITEM'), ARRAY_FILTER_USE_BOTH));
        $o = $d['order'];
        $me = $this->ctx()->userId();
        $isNewBook = $this->extraOpen && ! $this->extraId && $this->extraMode === 'book';

        return view('livewire.valuations.change-order', [
            'p' => $p, 'd' => $d, 'o' => $o, 'rows' => $rows, 'extras' => array_values(array_filter($all, fn ($r) => ! empty($r['own_extra']))), 'edits' => $edits,
            'cur' => $p['currency_code'], 'me' => $me,
            'editable' => $o['status'] === 'DRAFT' && $this->can('VAL_CHANGES', 'edit'),
            'mine' => $me && ($me === $o['created_by'] || $me === $o['submitted_by']),
            'belowValued' => count(array_filter($all, fn ($r) => $r['row_type'] === 'ITEM' && ! empty($r['below_valued']))),
            'templates' => $isNewBook ? $this->api('GET', "change-orders/{$this->projectId}/templates", ['q' => $this->tplQ])['data'] : [],
            'apu' => $this->apuOpen && $this->apuId ? $this->api('GET', $this->base()."/apu/{$this->apuId}")['data'] : null,
        ])->title($p['code'].' · '.$o['name']);
    }
}
