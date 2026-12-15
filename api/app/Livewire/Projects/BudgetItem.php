<?php

namespace App\Livewire\Projects;

use App\Exceptions\ApiException;
use App\Livewire\Component;
use App\Livewire\Concerns\EditsApuLines;
use App\Support\Web\Ui;

/** Análisis de precio de una partida dentro de la obra. */
class BudgetItem extends Component
{
    use EditsApuLines;

    public const PCTS = ['social_benefits_pct' => 'Prestaciones (FCAS) %', 'admin_pct' => 'Administración %', 'utility_pct' => 'Utilidad %', 'financing_pct' => 'Financiamiento %'];

    public const DATA_KEYS = ['code', 'covenin_code', 'description', 'unit_code', 'alt_number', 'quantity', 'yield', 'assumed_price', 'social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'notes'];

    /** Los insumos que aún no están en la obra llevan este prefijo: la API los copia de la base al guardar. */
    private const BOOK = 'book:';

    public string $projectId;

    public string $itemId;

    public bool $dataOpen = false;

    public array $form = [];

    public bool $solveOpen = false;

    public $target = '';

    public string $method = 'UTILITY';

    public ?array $solved = null;

    public ?string $solveError = null;

    private ?array $loaded = null;

    public function mount(string $id, string $itemId): void
    {
        $this->projectId = $id;
        $this->itemId = $itemId;
        $this->detail();
    }

    protected function base(): string
    {
        return "projects/{$this->projectId}/budget";
    }

    protected function detail(): array
    {
        return $this->loaded ??= $this->api('GET', $this->base()."/items/{$this->itemId}");
    }

    protected function editable(): bool
    {
        return $this->can('PRJ_BUDGETS', 'edit') && ! $this->detail()['project']['is_protected'];
    }

    protected function savedLines(): array
    {
        return array_map(fn ($l) => ['input_id' => $l['project_input_id']] + $l, $this->detail()['data']['lines'] ?? []);
    }

    /** Primero los insumos que la obra ya tiene (con su precio propio) y luego los de la base de precios. */
    protected function lookupInputs(string $type, string $q): array
    {
        $p = $this->detail()['project'];
        $books = collect($this->api('GET', 'projects/lookups/catalogs')['priceBooks'] ?? []);
        $bookId = $books->contains('id', $p['price_book_id']) ? $p['price_book_id'] : ($books->first()['id'] ?? null);
        $s = mb_strtolower(ltrim($q, '*'));
        $mine = collect($this->api('GET', $this->base().'/inputs')['data'] ?? [])
            ->filter(fn ($i) => $i['input_type'] === $type && str_contains(mb_strtolower($i['code'].' '.$i['description']), $s))->take(30)->values();
        $known = $mine->map(fn ($i) => $i['code'].'|'.$i['description'])->flip();
        $book = $bookId ? ($this->api('GET', 'projects/lookups/inputs', ['price_book_id' => $bookId, 'input_type' => $type, 'q' => $q])['data'] ?? []) : [];

        return $mine->map(fn ($i) => $i + ['hint' => 'en la obra, '.Ui::money($i['price'], $i['currency_code'])])
            ->concat(collect($book)->reject(fn ($i) => $known->has($i['code'].'|'.$i['description']))
                ->map(fn ($i) => ['id' => self::BOOK.$i['id'], 'hint' => Ui::money($i['price'], $i['currency_code'])] + $i))
            ->all();
    }

    public function saveLines(): void
    {
        $lines = array_map(function ($l) {
            $ref = str_starts_with($l['input_id'], self::BOOK) ? ['input_id' => substr($l['input_id'], strlen(self::BOOK))] : ['project_input_id' => $l['input_id']];

            return $ref + ['quantity' => $l['quantity'], 'waste_pct' => $l['waste_pct'] === '' ? null : $l['waste_pct'], 'depreciation' => $l['depreciation'] === '' ? null : $l['depreciation']];
        }, $this->lines);
        $this->api('PUT', $this->base()."/items/{$this->itemId}/lines", ['lines' => $lines], 'lines');
        $this->editing = false;
        $this->toast('Análisis guardado y partida recalculada.');
    }

    public function openData(): void
    {
        $t = $this->detail()['data'];
        $this->form = array_intersect_key($t, array_flip(self::DATA_KEYS));
        foreach (['quantity', 'yield', 'assumed_price', ...array_keys(self::PCTS)] as $k) {
            $this->form[$k] = $t[$k] === null ? null : (float) $t[$k];
        }
        $this->resetErrorBag();
        $this->dataOpen = true;
    }

    public function saveData(): void
    {
        $body = [];
        foreach (self::DATA_KEYS as $k) {
            $v = $this->form[$k] ?? null;
            $body[$k] = $v === '' ? null : $v;
        }
        $this->api('PUT', $this->base()."/items/{$this->itemId}", $body, 'form');
        $this->dataOpen = false;
        $this->toast('Partida actualizada.');
    }

    public function openSolve(): void
    {
        $this->target = (float) ($this->detail()['apu']['unitPrice'] ?? 0);
        $this->method = 'UTILITY';
        $this->solved = null;
        $this->solveError = null;
        $this->solveOpen = true;
    }

    public function updatedTarget(): void
    {
        $this->solved = null;
    }

    public function updatedMethod(): void
    {
        $this->solved = null;
    }

    public function solve(bool $apply = false): void
    {
        $this->solveError = null;
        try {
            $r = $this->api('POST', $this->base()."/items/{$this->itemId}/solve", ['target_price' => $this->target, 'method' => $this->method, 'apply' => $apply]);
        } catch (ApiException $e) {
            $this->solved = null;
            $this->solveError = $e->getMessage();

            return;
        }
        if (! $apply) {
            $this->solved = $r['data'];

            return;
        }
        $this->solveOpen = false;
        $this->toast('Precio unitario: '.Ui::money($r['data']['achieved'], $this->detail()['project']['currency_code']).'.');
    }

    public function render()
    {
        $this->loaded = null;
        ['project' => $p, 'data' => $t, 'apu' => $a] = $this->detail();
        $siblings = collect($this->api('GET', $this->base())['data']['items'] ?? [])->where('row_type', 'ITEM')->pluck('id')->values();
        $at = $siblings->search($this->itemId);
        $units = collect($this->api('GET', 'projects/lookups/catalogs')['units'] ?? [])->mapWithKeys(fn ($u) => [$u['code'] => $u['code']])->all();
        $fields = [
            ['name' => 'code', 'label' => 'Código', 'upper' => true],
            ['name' => 'covenin_code', 'label' => 'Código COVENIN', 'upper' => true],
            ['name' => 'description', 'label' => 'Descripción', 'type' => 'textarea', 'required' => true],
            ['name' => 'unit_code', 'label' => 'Unidad', 'type' => 'select', 'options' => $units],
            ['name' => 'alt_number', 'label' => 'Nº alterno', 'placeholder' => 'Vacío = '.$t['number']],
            ['name' => 'quantity', 'label' => 'Cantidad', 'type' => 'number', 'min' => 0, 'required' => true],
            ['name' => 'yield', 'label' => 'Rendimiento (unidades por día)', 'type' => 'number', 'min' => 0, 'required' => true],
            ['name' => 'assumed_price', 'label' => 'Precio unitario asumido', 'type' => 'number', 'min' => 0, 'span' => 2,
                'hint' => 'Con un valor aquí, la partida usa este precio en vez del que resulta de su análisis. Déjelo vacío para usar el calculado.'],
        ];
        foreach (self::PCTS as $k => $label) {
            $fields[] = ['name' => $k, 'label' => $label, 'type' => 'number', 'min' => 0, 'placeholder' => 'El de la obra: '.Ui::num($p[$k], 2)];
        }
        $fields[] = ['name' => 'notes', 'label' => 'Notas', 'type' => 'textarea'];

        return view('livewire.projects.budget-item', [
            'p' => $p, 't' => $t, 'a' => $a, 'cur' => $p['currency_code'], 'edit' => $this->editable(), 'fields' => $fields,
            'prev' => $at !== false && $at > 0 ? $siblings[$at - 1] : null,
            'next' => $at !== false && $at < $siblings->count() - 1 ? $siblings[$at + 1] : null,
            'found' => $this->editing ? $this->foundInputs() : [],
        ])->title('Partida '.($t['alt_number'] ?: $t['number']).' · '.$p['code']);
    }
}
