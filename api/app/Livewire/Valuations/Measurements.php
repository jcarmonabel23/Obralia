<?php

namespace App\Livewire\Valuations;

use App\Livewire\Component;
use Livewire\Attributes\Url;

/** Mediciones de una obra: cómputos por partida, su aprobación y el resumen contra lo contratado. */
class Measurements extends Component
{
    private const DIMS = ['length', 'width', 'height'];

    public string $projectId;

    #[Url(except: 'list')]
    public string $tab = 'list';

    #[Url(except: '')]
    public string $item = '';

    #[Url(except: 'all')]
    public string $status = 'all';

    /** @var string[] */
    public array $selected = [];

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
        return $this->loaded ??= $this->api('GET', "measurements/{$this->projectId}");
    }

    public function updatedItem(): void
    {
        $this->selected = [];
    }

    public function updatedStatus(): void
    {
        $this->selected = [];
    }

    public function pick(string $itemId): void
    {
        $this->item = $itemId;
        $this->tab = 'list';
        $this->selected = [];
    }

    private function blank(): array
    {
        return ['budget_item_id' => $this->item ?: null, 'measured_on' => now()->toDateString(), 'description' => '', 'length' => '', 'width' => '', 'height' => '', 'times' => 1, 'quantity' => ''];
    }

    public function create(): void
    {
        $this->authorizeModule('PRJ_MEASUREMENTS', 'add_new');
        $this->resetValidation();
        $this->editingId = null;
        $this->form = $this->blank();
        $this->editOpen = true;
    }

    public function edit(string $mid): void
    {
        $this->authorizeModule('PRJ_MEASUREMENTS', 'edit');
        $m = collect($this->data()['data']['rows'])->firstWhere('id', $mid);
        if (! $m || $m['status'] !== 'DRAFT') {
            $this->toast('Solo se editan mediciones por aprobar.', 'warning');

            return;
        }
        $this->resetValidation();
        $n = fn ($v) => $v === null ? '' : (float) $v;
        $noDims = $m['length'] === null && $m['width'] === null && $m['height'] === null;
        $this->editingId = $mid;
        $this->form = [
            'budget_item_id' => $m['budget_item_id'], 'measured_on' => substr($m['measured_on'], 0, 10), 'description' => $m['description'] ?? '',
            'length' => $n($m['length']), 'width' => $n($m['width']), 'height' => $n($m['height']), 'times' => (float) $m['times'],
            'quantity' => $noDims && (float) $m['times'] ? (float) $m['quantity'] / (float) $m['times'] : '',
        ];
        $this->editOpen = true;
    }

    /** Cantidad que resulta del formulario (null si falta). */
    public static function total(array $f): ?float
    {
        $dims = array_filter(array_map(fn ($k) => $f[$k] ?? '', self::DIMS), fn ($x) => $x !== '' && $x !== null);
        $base = $dims ? array_product(array_map('floatval', $dims)) : (($f['quantity'] ?? '') === '' || $f['quantity'] === null ? null : (float) $f['quantity']);

        return $base === null ? null : $base * (float) ($f['times'] ?? 0);
    }

    public function save(bool $again = false): void
    {
        $this->resetValidation();
        $f = $this->form;
        $v = fn ($x) => $x === '' || $x === null ? null : (float) $x;
        $hasDims = collect(self::DIMS)->contains(fn ($k) => ($f[$k] ?? '') !== '' && $f[$k] !== null);
        $body = [
            'budget_item_id' => $f['budget_item_id'] ?: null, 'measured_on' => $f['measured_on'] ?: null, 'description' => trim((string) $f['description']) ?: null,
            'length' => $v($f['length']), 'width' => $v($f['width']), 'height' => $v($f['height']), 'times' => $v($f['times']) ?? 1,
            'quantity' => $hasDims ? null : $v($f['quantity']),
        ];
        if (! $body['budget_item_id'] || ! self::total($f)) {
            $this->addError('form.quantity', 'Elija la partida y cargue una cantidad distinta de cero.');

            return;
        }
        if ($this->editingId) {
            $this->authorizeModule('PRJ_MEASUREMENTS', 'edit');
            $this->api('PUT', "measurements/{$this->projectId}/{$this->editingId}", $body, 'form');
        } else {
            $this->authorizeModule('PRJ_MEASUREMENTS', 'add_new');
            $this->api('POST', "measurements/{$this->projectId}", $body, 'form');
        }
        $this->toast('Medición guardada.');
        if ($again && ! $this->editingId) {
            $this->form = array_merge($f, ['description' => '', 'length' => '', 'width' => '', 'height' => '', 'times' => 1, 'quantity' => '']);
        } else {
            $this->editOpen = false;
        }
    }

    public function remove(string $mid): void
    {
        $this->authorizeModule('PRJ_MEASUREMENTS', 'delete');
        $this->api('DELETE', "measurements/{$this->projectId}/{$mid}");
        $this->selected = array_values(array_diff($this->selected, [$mid]));
        $this->toast('Medición eliminada.');
    }

    /** Aprueba o quita la aprobación de las seleccionadas que lo admiten. */
    public function bulk(string $action): void
    {
        $this->authorizeModule('PRJ_MEASUREMENTS', 'approve');
        [, $toApprove, $toUnapprove] = $this->selection($this->filtered());
        $ids = array_column($action === 'approve' ? $toApprove : $toUnapprove, 'id');
        if (! $ids) {
            return;
        }
        $this->api('POST', "measurements/{$this->projectId}/".($action === 'approve' ? 'approve' : 'unapprove'), ['ids' => $ids]);
        $this->selected = [];
        $this->toast($action === 'approve' ? count($ids).' medición(es) aprobada(s).' : 'Aprobación quitada.');
    }

    public function toggleAll(bool $on): void
    {
        $this->selected = $on ? array_column($this->filtered(), 'id') : [];
    }

    private function filtered(): array
    {
        return array_values(array_filter($this->data()['data']['rows'], fn ($m) => (! $this->item || $m['budget_item_id'] === $this->item)
            && ($this->status === 'all' || $m['status'] === $this->status)));
    }

    /** [seleccionadas, por aprobar, por quitar aprobación]. */
    private function selection(array $rows): array
    {
        $sel = array_values(array_filter($rows, fn ($m) => in_array($m['id'], $this->selected, true)));

        return [
            $sel,
            array_values(array_filter($sel, fn ($m) => $m['status'] === 'DRAFT')),
            array_values(array_filter($sel, fn ($m) => $m['status'] === 'APPROVED' && (! $m['valuation_id'] || $m['valuation_status'] === 'DRAFT'))),
        ];
    }

    public function render()
    {
        $this->loaded = null;
        ['project' => $p, 'data' => $d] = $this->data();
        $items = array_values(array_filter($d['summary'], fn ($r) => $r['row_type'] === 'ITEM'));
        $rows = $this->filtered();
        [$sel, $toApprove, $toUnapprove] = $this->selection($rows);
        $me = $this->ctx()->userId();

        return view('livewire.valuations.measurements', [
            'p' => $p, 'd' => $d, 'items' => $items, 'rows' => $rows, 'number' => array_column($items, 'number', 'id'),
            'sel' => $sel, 'toApprove' => $toApprove, 'toUnapprove' => $toUnapprove,
            'ownSelected' => collect($toApprove)->contains(fn ($m) => $m['created_by'] === $me),
            'approver' => $this->can('PRJ_MEASUREMENTS', 'approve'),
            'it' => collect($items)->firstWhere('id', $this->form['budget_item_id'] ?? null), 'total' => $this->editOpen ? self::total($this->form) : null,
        ])->title($p['code'].' · Mediciones');
    }
}
