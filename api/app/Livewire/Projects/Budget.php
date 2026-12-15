<?php

namespace App\Livewire\Projects;

use App\Livewire\Component;
use App\Support\Web\Ui;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/** Presupuesto de una obra: partidas por capítulo, insumos y resumen. */
class Budget extends Component
{
    public string $projectId;

    #[Url(except: 'items')]
    public string $tab = 'items';

    // Agregar partidas de la base.
    public bool $addOpen = false;

    public ?string $addBefore = null;

    public string $addBook = '';

    public string $addQ = '';

    /** [template_id => ['code', 'description', 'unit_code', 'quantity']] */
    public array $picked = [];

    // Capítulo nuevo o cambio de nombre.
    public bool $chapterOpen = false;

    public ?string $chapterId = null;

    public ?string $chapterBefore = null;

    public string $chapterName = '';

    public bool $vat = true;

    public function mount(string $id): void
    {
        $this->projectId = $id;
        $this->budget();
    }

    /** Caché de la petición; render() siempre lee el estado nuevo tras las acciones. */
    private ?array $loaded = null;

    protected function budget(): array
    {
        return $this->loaded ??= $this->api('GET', "projects/{$this->projectId}/budget");
    }

    protected function base(): string
    {
        return "projects/{$this->projectId}/budget";
    }

    protected function editable(): bool
    {
        return $this->can('PRJ_BUDGETS', 'edit') && ! $this->budget()['project']['is_protected'];
    }

    protected function priceBooks(): array
    {
        return once(fn () => $this->api('GET', 'projects/lookups/catalogs')['priceBooks'] ?? []);
    }

    /** Un cambio en los insumos de la obra recalcula partidas y totales. */
    #[On('budget-changed')]
    public function refreshBudget(): void {}

    // --- Operaciones ---------------------------------------------------------------------------------

    public function op(string $action): void
    {
        $changed = fn ($r) => ($r['changed'] ?? 0) ? $r['changed'].' partida(s) cambiaron de precio.' : 'Ninguna partida cambió de precio.';
        match ($action) {
            'sort' => [$this->api('POST', $this->base().'/sort'), $this->toast('Partidas ordenadas por código COVENIN.')],
            'recalculate', 'refresh-prices', 'refresh-rate', 'sync-parameters' => $this->toast($changed($this->api('POST', $this->base().'/'.$action))),
            'protect' => [$this->api('POST', $this->base().'/protect'), $this->toast('Presupuesto protegido: nadie puede modificarlo.')],
            'unprotect' => [$this->api('POST', $this->base().'/unprotect'), $this->toast('Presupuesto desprotegido.')],
        };
    }

    public function addBlank(): void
    {
        $r = $this->api('POST', $this->base().'/items', ['row_type' => 'ITEM', 'description' => 'PARTIDA NUEVA', 'quantity' => 1]);
        $this->redirectRoute('budget.item', ['id' => $this->projectId, 'itemId' => $r['data']['id']], navigate: true);
    }

    public function saveQuantity(string $rowId, mixed $value): void
    {
        try {
            $this->api('PUT', $this->base()."/items/{$rowId}", ['quantity' => $value]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->toast(collect($e->errors())->flatten()->first(), 'error');
        }
    }

    public function move(string $rowId, int $dir): void
    {
        $rows = $this->budget()['data']['items'];
        $i = collect($rows)->search(fn ($r) => $r['id'] === $rowId);
        $before = self::target($rows, $i, $dir);
        if ($before !== false) {
            $this->api('POST', $this->base()."/items/{$rowId}/move", ['before_id' => $before]);
        }
    }

    /**
     * Renglón ante el cual queda el que se mueve (null = al final; false = no se puede mover).
     * Un capítulo salta bloques completos; una partida, un renglón.
     */
    public static function target(array $rows, int $i, int $dir): string|null|false
    {
        if ($rows[$i]['row_type'] === 'ITEM') {
            if ($dir < 0) {
                return $rows[$i - 1]['id'] ?? false;
            }

            return $i + 1 < count($rows) ? ($rows[$i + 2]['id'] ?? null) : false;
        }
        $heads = array_keys(array_filter($rows, fn ($r) => $r['row_type'] === 'CHAPTER'));
        $k = array_search($i, $heads, true);
        if ($dir < 0) {
            return $k > 0 ? $rows[$heads[$k - 1]]['id'] : false;
        }

        return $k + 1 < count($heads) ? (isset($heads[$k + 2]) ? $rows[$heads[$k + 2]]['id'] : null) : false;
    }

    public function remove(string $rowId): void
    {
        $this->api('DELETE', $this->base()."/items/{$rowId}");
        $this->toast('Eliminado.');
    }

    // --- Capítulos -----------------------------------------------------------------------------------

    public function openChapter(?string $rowId = null, ?string $before = null): void
    {
        $row = $rowId ? collect($this->budget()['data']['items'])->firstWhere('id', $rowId) : null;
        $this->chapterId = $rowId;
        $this->chapterBefore = $before;
        $this->chapterName = $row['description'] ?? '';
        $this->resetErrorBag();
        $this->chapterOpen = true;
    }

    public function saveChapter(): void
    {
        $name = mb_strtoupper(trim($this->chapterName));
        if ($this->chapterId) {
            $this->api('PUT', $this->base()."/items/{$this->chapterId}", ['description' => $name], 'chapter');
        } else {
            $this->api('POST', $this->base().'/items', ['row_type' => 'CHAPTER', 'description' => $name, 'before_id' => $this->chapterBefore], 'chapter');
        }
        $this->chapterOpen = false;
    }

    // --- Agregar partidas de la base -----------------------------------------------------------------

    public function openAdd(?string $before = null): void
    {
        $books = collect($this->priceBooks());
        $own = $this->budget()['project']['price_book_id'];
        $this->addBook = $books->contains('id', $own) ? $own : ($books->first()['id'] ?? '');
        $this->addBefore = $before;
        $this->addQ = '';
        $this->picked = [];
        $this->addOpen = true;
    }

    public function toggle(string $templateId): void
    {
        if (isset($this->picked[$templateId])) {
            unset($this->picked[$templateId]);

            return;
        }
        $t = collect($this->templates())->firstWhere('id', $templateId);
        if ($t) {
            $this->picked[$templateId] = ['code' => $t['code'], 'description' => $t['description'], 'unit_code' => $t['unit_code'], 'quantity' => 1];
        }
    }

    protected function templates(): array
    {
        return $this->addBook ? ($this->api('GET', 'projects/lookups/templates', ['price_book_id' => $this->addBook, 'q' => $this->addQ])['data'] ?? []) : [];
    }

    public function addItems(): void
    {
        $items = collect($this->picked)->map(fn ($p, $id) => ['template_id' => $id, 'quantity' => (float) ($p['quantity'] ?: 0)])->values()->all();
        $this->api('POST', $this->base().'/items/import', ['before_id' => $this->addBefore, 'items' => $items], 'add');
        $this->toast(count($items).' partida(s) agregadas con su análisis.');
        $this->addOpen = false;
        $this->picked = [];
    }

    public function render()
    {
        $this->loaded = null;
        ['project' => $p, 'data' => $b] = $this->budget();

        return view('livewire.projects.budget', [
            'p' => $p, 'b' => $b, 'edit' => $this->editable(),
            'chapterTotal' => collect($b['chapters'])->pluck('total', 'id'),
            'books' => $this->addOpen ? collect($this->priceBooks())->mapWithKeys(fn ($x) => [$x['id'] => $x['code'].' · '.$x['name']])->all() : [],
            'templates' => $this->addOpen ? $this->templates() : [],
            'cur' => $p['currency_code'],
            'decimals' => max(2, (int) ($p['unit_price_decimals'] ?? 2)),
        ])->title($p['code'].' · Presupuesto');
    }
}
