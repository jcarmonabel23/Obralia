<?php

namespace App\Livewire\Projects;

use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;

/** Datos de las obras: contrato, parámetros del presupuesto y usuarios asignados. */
class Projects extends CrudPage
{
    public const PCT_FIELDS = ['social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'vat_pct'];

    public const FORM_FIELDS = ['code', 'name', 'description', 'status', 'contract_number', 'client_name', 'client_rif', 'location', 'city', 'state', 'start_date',
        'duration_days', 'budget_title', 'budget_date', 'price_book_id', 'currency_code', 'rate_type', ...self::PCT_FIELDS, 'vat_application', 'notes'];

    public string $status = '';

    /** Obra en el diálogo de duplicar o de usuarios asignados. */
    public ?string $dupId = null;

    public array $dup = ['code' => '', 'name' => ''];

    public bool $dupOpen = false;

    public ?string $teamId = null;

    public bool $teamOpen = false;

    public array $team = [];

    public function updatedStatus(): void
    {
        $this->page = 1;
    }

    protected function config(): array
    {
        return ['title' => 'Obras', 'entity' => 'Obra', 'module' => 'PRJ_PROJECTS', 'path' => 'projects', 'modalWidth' => 'max-w-4xl',
            'subtitle' => 'Cada obra guarda su moneda, su tasa y sus porcentajes: los cambios posteriores de la empresa no la alteran.',
            'searchPlaceholder' => 'Buscar por código, nombre, propietario o contrato…'];
    }

    protected function params(): array
    {
        return array_filter(['status' => $this->status]);
    }

    public static function listColumns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<span class="inline-flex items-center gap-1 whitespace-nowrap"><span class="mono">'.e($r['code']).'</span>'.($r['is_protected'] ? '<span title="Presupuesto protegido" class="dimmed">'.Ui::icon('lock', 14).'</span>' : '').'</span>'],
            ['key' => 'name', 'label' => 'Obra', 'fn' => fn ($r) => '<div class="font-medium">'.e($r['name']).'</div><div class="text-xs dimmed">'.e(implode(' · ', array_filter([$r['client_name'] ?? null, $r['city'] ?? null]))).'</div>'],
            ['key' => 'status', 'label' => 'Estado', 'hide' => 'sm', 'fn' => fn ($r) => Options::statusBadge($r['status'])],
            ['key' => 'budget_date', 'label' => 'Fecha', 'type' => 'date', 'hide' => 'md'],
            ['key' => 'items_count', 'label' => 'Partidas', 'type' => 'num', 'decimals' => 0, 'hide' => 'lg'],
            ['key' => 'total', 'label' => 'Total con IVA', 'class' => 'num', 'fn' => fn ($r) => '<div class="font-semibold">'.e(Ui::money($r['total'], $r['currency_code'])).'</div>'
                .(! empty($r['equivalent']) ? '<div class="text-xs dimmed">'.e(Ui::money($r['equivalent']['total'], $r['equivalent']['currency'])).'</div>' : '')],
        ];
    }

    protected function columns(): array
    {
        return self::listColumns();
    }

    protected function catalogs(): array
    {
        return once(fn () => $this->api('GET', 'projects/lookups/catalogs'));
    }

    protected function fields(): array
    {
        $c = $this->catalogs();
        $d = $c['defaults'] ?? [];
        $def = fn ($k) => isset($d[$k]) ? 'Empresa: '.Ui::num($d[$k], 2).' %' : null;

        return [
            ['name' => 'code', 'label' => 'Código', 'upper' => true, 'placeholder' => 'Vacío = correlativo automático'],
            ['name' => 'status', 'label' => 'Estado', 'type' => 'select', 'options' => Options::projectStatus(), 'required' => true],
            ['name' => 'name', 'label' => 'Nombre de la obra', 'required' => true, 'span' => 2],
            ['name' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['name' => 'client_name', 'label' => 'Propietario o ente contratante'],
            ['name' => 'client_rif', 'label' => 'RIF del propietario', 'upper' => true],
            ['name' => 'contract_number', 'label' => 'Nº de contrato'],
            ['name' => 'location', 'label' => 'Ubicación'],
            ['name' => 'city', 'label' => 'Ciudad'],
            ['name' => 'state', 'label' => 'Estado (entidad)'],
            ['name' => 'start_date', 'label' => 'Fecha de inicio', 'type' => 'date'],
            ['name' => 'duration_days', 'label' => 'Plazo de ejecución (días)', 'type' => 'number', 'step' => '1', 'min' => 1],
            ['name' => 'budget_title', 'label' => 'Título del presupuesto impreso', 'placeholder' => 'Presupuesto'],
            ['name' => 'budget_date', 'label' => 'Fecha del presupuesto', 'type' => 'date', 'required' => true, 'hint' => 'Define la tasa de cambio que queda congelada'],
            ['name' => 'currency_code', 'label' => 'Moneda del contrato', 'type' => 'select', 'options' => Options::CURRENCY, 'required' => true],
            ['name' => 'rate_type', 'label' => 'Tasa de cambio', 'type' => 'select', 'options' => Options::RATE_TYPE, 'required' => true],
            ['name' => 'price_book_id', 'label' => 'Base de precios', 'type' => 'select', 'span' => 2,
                'options' => collect($c['priceBooks'] ?? [])->mapWithKeys(fn ($b) => [$b['id'] => $b['code'].' · '.$b['name']])->all()],
            ['name' => 'social_benefits_pct', 'label' => 'Prestaciones sociales (FCAS) %', 'type' => 'number', 'min' => 0, 'placeholder' => $def('social_benefits_pct')],
            ['name' => 'admin_pct', 'label' => 'Administración %', 'type' => 'number', 'min' => 0, 'max' => 100, 'placeholder' => $def('admin_pct')],
            ['name' => 'utility_pct', 'label' => 'Utilidad %', 'type' => 'number', 'min' => 0, 'max' => 100, 'placeholder' => $def('utility_pct')],
            ['name' => 'financing_pct', 'label' => 'Financiamiento %', 'type' => 'number', 'min' => 0, 'max' => 100, 'placeholder' => $def('financing_pct')],
            ['name' => 'vat_pct', 'label' => 'IVA %', 'type' => 'number', 'min' => 0, 'max' => 100, 'placeholder' => $def('vat_pct')],
            ['name' => 'vat_application', 'label' => 'Aplicación del IVA', 'type' => 'select', 'placeholder' => 'La de la empresa',
                'options' => ['TOTAL' => 'Sobre el total', 'UTILITY' => 'Solo sobre la utilidad']],
            ['name' => 'notes', 'label' => 'Notas', 'type' => 'textarea'],
        ];
    }

    protected function defaults(): array
    {
        return ['status' => 'BUDGET', 'budget_date' => now()->toDateString(), 'currency_code' => 'USD', 'rate_type' => 'BCV',
            'price_book_id' => $this->catalogs()['priceBooks'][0]['id'] ?? null];
    }

    protected function toForm(array $row): array
    {
        foreach (self::PCT_FIELDS as $k) {
            $row[$k] = isset($row[$k]) ? (float) $row[$k] : null;
        }

        return $row;
    }

    protected function fromForm(array $form, ?array $row): array
    {
        $out = [];
        foreach (self::FORM_FIELDS as $k) {
            $v = $form[$k] ?? null;
            // Un porcentaje vacío no se envía: al crear toma el de la empresa y al editar conserva el actual.
            if ((in_array($k, self::PCT_FIELDS, true) || $k === 'vat_application') && ($v === null || $v === '')) {
                continue;
            }
            $out[$k] = $v === '' ? null : $v;
        }

        return $out;
    }

    protected function canDelete(array $row): bool
    {
        return $row['status'] === 'BUDGET' && ! $row['is_protected'];
    }

    protected function rowUrl(array $row): ?string
    {
        return $this->can('PRJ_BUDGETS', 'view') ? route('budget', $row['id']) : null;
    }

    protected function rowActions(array $row): string
    {
        $h = '';
        if ($this->can('PRJ_BUDGETS', 'view')) {
            $h .= '<a href="'.e(route('budget', $row['id'])).'" wire:navigate class="btn btn-subtle btn-icon" title="Presupuesto" aria-label="Presupuesto">'.Ui::icon('calculator', 16).'</a>';
        }
        if ($this->can('PRJ_PROJECTS', 'configure')) {
            $h .= '<button type="button" class="btn btn-subtle btn-icon" wire:click="openTeam(\''.$row['id'].'\')" title="Usuarios asignados" aria-label="Usuarios asignados">'.Ui::icon('users', 16).'</button>';
        }
        if ($this->can('PRJ_PROJECTS', 'add_new')) {
            $h .= '<button type="button" class="btn btn-subtle btn-icon" wire:click="openDuplicate(\''.$row['id'].'\')" title="Duplicar" aria-label="Duplicar">'.Ui::icon('copy', 16).'</button>';
        }

        return $h;
    }

    protected function filtersView(): ?string
    {
        return 'livewire.projects.status-filter';
    }

    public function openDuplicate(string $id): void
    {
        $p = $this->find($id);
        $this->dupId = $id;
        $this->dup = ['code' => mb_substr($p['code'].'-C', 0, 30), 'name' => mb_substr($p['name'].' (copia)', 0, 300)];
        $this->resetErrorBag();
        $this->dupOpen = true;
    }

    public function duplicate(): void
    {
        $this->api('POST', "projects/{$this->dupId}/duplicate", ['code' => mb_strtoupper(trim($this->dup['code'])), 'name' => $this->dup['name']], 'dup');
        $this->dupOpen = false;
        $this->toast('Obra duplicada con todo su presupuesto.');
    }

    public function openTeam(string $id): void
    {
        $this->teamId = $id;
        $this->team = collect($this->api('GET', "projects/{$id}/members")['data'] ?? [])->where('assigned', true)->pluck('id')->values()->all();
        $this->teamOpen = true;
    }

    public function saveTeam(): void
    {
        $this->api('PUT', "projects/{$this->teamId}/members", ['userIds' => $this->team]);
        $this->teamOpen = false;
        $this->toast('Usuarios asignados.');
    }

    protected function with(): array
    {
        return [
            'dupProject' => $this->dupOpen && $this->dupId ? $this->find($this->dupId) : null,
            'teamProject' => $this->teamOpen && $this->teamId ? $this->find($this->teamId) : null,
            'members' => $this->teamOpen && $this->teamId ? ($this->api('GET', "projects/{$this->teamId}/members")['data'] ?? []) : [],
        ];
    }

    protected function view(): string
    {
        return 'livewire.projects.projects';
    }
}
