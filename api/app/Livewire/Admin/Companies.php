<?php

namespace App\Livewire\Admin;

use App\Livewire\CrudPage;
use App\Support\Web\CompanyFields;

class Companies extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Empresas constructoras', 'entity' => 'Empresa', 'module' => 'ADM_COMPANIES', 'path' => 'admin/companies', 'modalWidth' => 'max-w-4xl',
            'subtitle' => 'Cada empresa tiene sus propios datos (aislados en la base de datos), usuarios, permisos, parámetros y bases de precios. Al crearla usted queda como su administrador.'];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($c) => '<span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full" style="background:'.e($c['brand_color'] ?: '#c2410c').'"></span><b>'.e($c['code']).'</b></span>'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'rif', 'label' => 'RIF'],
            ['key' => 'city', 'label' => 'Ciudad', 'hide' => 'md'],
            ['key' => 'is_active', 'label' => 'Estado', 'fn' => fn ($c) => $c['is_active'] ? '<span class="badge bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200">Activa</span>' : '<span class="badge bg-zinc-100 text-zinc-600">Suspendida</span>'],
        ];
    }

    protected function fields(): array
    {
        return [['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true, 'disabledOnEdit' => true], ...CompanyFields::all(), ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch']];
    }

    protected function defaults(): array
    {
        return ['is_active' => true, 'brand_color' => '#c2410c'];
    }

    protected function canDelete(array $row): bool
    {
        return false;
    }

    protected function fromForm(array $form, ?array $row): array
    {
        return array_intersect_key($form, array_flip(['code', ...CompanyFields::keys(), 'is_active']));
    }
}
