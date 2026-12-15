<?php

namespace App\Livewire;

use Livewire\Attributes\Url;

/**
 * Listado con búsqueda dinámica, paginación y formulario de alta/edición en modal, sobre un recurso
 * REST de la API (index / store / update / destroy). Equivale al CrudPage del cliente React.
 *
 * Columnas: ['key' => 'name', 'label' => 'Nombre', 'type' => text|num|money|date|datetime|bool|mono,
 *            'fn' => fn (array $row) => string (HTML), 'class' => '', 'hide' => 'md' (oculta bajo ese ancho)]
 * Campos:   ['name', 'label', 'type' => text|email|number|select|multiselect|switch|textarea|color|date,
 *            'required', 'options' => [valor => etiqueta], 'span' => 2, 'upper', 'disabledOnEdit',
 *            'hidden' => fn (array $form) => bool, 'live', 'hint', 'placeholder', 'step']
 */
abstract class CrudPage extends Component
{
    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 1)]
    public int $page = 1;

    /** Filtros adicionales enviados como parámetros del listado. */
    public array $filter = [];

    public bool $modal = false;

    public ?string $editId = null;

    public array $form = [];

    /** @return array{title: string, module: string, path: string, entity?: string, subtitle?: string, perPage?: int, noSearch?: bool, searchPlaceholder?: string, modalWidth?: string, rowLink?: bool, addPerm?: string, deletePerm?: string} */
    abstract protected function config(): array;

    abstract protected function columns(): array;

    protected function fields(): array
    {
        return [];
    }

    protected function defaults(): array
    {
        return [];
    }

    protected function toForm(array $row): array
    {
        return $row;
    }

    protected function fromForm(array $form, ?array $row): array
    {
        return $form;
    }

    protected function params(): array
    {
        return array_filter($this->filter, fn ($v) => $v !== null && $v !== '');
    }

    protected function canDelete(array $row): bool
    {
        return true;
    }

    /** HTML de acciones extra por fila (botones). */
    protected function rowActions(array $row): string
    {
        return '';
    }

    /** Enlace de la fila (si la fila abre una ficha). */
    protected function rowUrl(array $row): ?string
    {
        return null;
    }

    /** Vista opcional con filtros adicionales (se incluye junto al buscador). */
    protected function filtersView(): ?string
    {
        return null;
    }

    /** Vista opcional con botones adicionales del encabezado. */
    protected function headerView(): ?string
    {
        return null;
    }

    /** Se llama tras guardar o eliminar. */
    protected function afterSave(): void {}

    public function updatedQ(): void
    {
        $this->page = 1;
    }

    public function updatedFilter(): void
    {
        $this->page = 1;
    }

    public function goto(int $page): void
    {
        $this->page = max(1, $page);
    }

    protected function list(): array
    {
        $c = $this->config();

        return $this->api('GET', $c['path'], array_merge(['q' => $this->q, 'page' => $this->page, 'perPage' => $c['perPage'] ?? 25], $this->params()));
    }

    protected function find(string $id): array
    {
        $row = collect($this->list()['data'] ?? [])->firstWhere('id', $id);
        abort_unless($row, 404);

        return $row;
    }

    public function create(): void
    {
        $this->authorizeModule($this->config()['module'], $this->config()['addPerm'] ?? 'add_new');
        $this->resetErrorBag();
        $this->editId = null;
        $this->form = $this->defaults();
        $this->modal = true;
    }

    public function edit(string $id): void
    {
        $this->authorizeModule($this->config()['module'], 'edit');
        $this->resetErrorBag();
        $this->editId = $id;
        $this->form = $this->toForm($this->find($id));
        foreach ($this->fields() as $f) {
            if (($f['type'] ?? '') === 'date' && ! empty($this->form[$f['name']])) {
                $this->form[$f['name']] = substr((string) $this->form[$f['name']], 0, 10);
            }
        }
        $this->modal = true;
    }

    public function save(): void
    {
        $c = $this->config();
        foreach ($this->fields() as $f) {
            if (! empty($f['upper']) && isset($this->form[$f['name']]) && is_string($this->form[$f['name']])) {
                $this->form[$f['name']] = mb_strtoupper(trim($this->form[$f['name']]));
            }
            if (($f['type'] ?? 'text') === 'number' && ($this->form[$f['name']] ?? null) === '') {
                $this->form[$f['name']] = null;
            }
        }
        $row = $this->editId ? $this->find($this->editId) : null;
        $body = $this->fromForm($this->form, $row);
        if ($this->editId) {
            $this->api('PUT', $c['path'].'/'.$this->editId, $body, 'form');
            $this->toast('Cambios guardados.');
        } else {
            $this->api('POST', $c['path'], $body, 'form');
            $this->toast(($c['entity'] ?? 'Registro').' creado.');
        }
        $this->modal = false;
        $this->afterSave();
    }

    public function delete(string $id): void
    {
        $this->api('DELETE', $this->config()['path'].'/'.$id);
        $this->toast('Eliminado.');
        $this->afterSave();
    }

    protected function view(): string
    {
        return 'livewire.crud';
    }

    protected function with(): array
    {
        return [];
    }

    public function render()
    {
        $c = $this->config();
        $list = $this->list();

        return view($this->view(), array_merge([
            'c' => $c,
            'rows' => $list['data'] ?? [],
            'meta' => $list['meta'] ?? null,
            'columns' => $this->columns(),
            'fields' => $this->fields(),
            'canAdd' => $this->can($c['module'], $c['addPerm'] ?? 'add_new'),
            'canEdit' => $this->can($c['module'], 'edit'),
            'canDel' => $this->can($c['module'], $c['deletePerm'] ?? 'delete'),
            'cell' => fn (array $col, array $row) => $this->cell($col, $row),
            'actionsFor' => fn (array $row) => $this->rowActions($row),
            'urlFor' => fn (array $row) => $this->rowUrl($row),
            'deletable' => fn (array $row) => $this->canDelete($row),
            'filtersView' => $this->filtersView(),
            'headerView' => $this->headerView(),
        ], $this->with()))->title($c['title']);
    }

    // --- Ayudas para las vistas -------------------------------------------------------------------

    protected function cell(array $col, array $row): string
    {
        if (isset($col['fn'])) {
            return (string) $col['fn']($row);
        }
        $v = data_get($row, $col['key']);

        return match ($col['type'] ?? 'text') {
            'num' => e(\App\Support\Web\Ui::num($v, $col['decimals'] ?? 2)),
            'money' => e(\App\Support\Web\Ui::money($v, $row[$col['currencyKey'] ?? 'currency'] ?? 'USD', $col['decimals'] ?? 2)),
            'date' => e(\App\Support\Web\Ui::date($v)),
            'datetime' => e(\App\Support\Web\Ui::dateTime($v)),
            'bool' => $v ? '<span class="text-emerald-600">Sí</span>' : '<span class="dimmed">No</span>',
            'mono' => '<span class="mono">'.e($v ?? '—').'</span>',
            default => e($v === null || $v === '' ? '—' : (is_array($v) ? implode(', ', $v) : $v)),
        };
    }

}
