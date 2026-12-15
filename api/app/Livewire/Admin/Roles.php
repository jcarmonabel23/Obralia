<?php

namespace App\Livewire\Admin;

use App\Livewire\CrudPage;

class Roles extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Roles', 'entity' => 'Rol', 'module' => 'ADM_ROLES', 'path' => 'admin/roles',
            'subtitle' => 'Plantillas de permisos comunes a todas las empresas. El rol se asigna a un usuario por módulo y por empresa.'];
    }

    private function permissionNames(): array
    {
        return once(fn () => \Illuminate\Support\Facades\DB::table('catalogs_permissions')->orderBy('order_list')->pluck('name', 'slug')->all());
    }

    protected function columns(): array
    {
        $names = $this->permissionNames();

        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<b>'.e($r['code']).'</b>'.($r['is_system'] ? ' <span class="badge bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">Sistema</span>' : '')],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'permissions', 'label' => 'Permisos', 'fn' => fn ($r) => collect($r['permissions'] ?? [])->map(fn ($p) => '<span class="badge mr-1 bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200">'.e($names[$p] ?? $p).'</span>')->implode('')],
        ];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true, 'disabledOnEdit' => true],
            ['name' => 'name', 'label' => 'Nombre', 'required' => true],
            ['name' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['name' => 'permissions', 'label' => 'Permisos', 'type' => 'multiselect', 'options' => $this->permissionNames()],
            ['name' => 'is_active', 'label' => 'Activo', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['permissions' => ['access', 'view'], 'is_active' => true];
    }

    protected function canDelete(array $row): bool
    {
        return ! $row['is_system'];
    }

    protected function fromForm(array $form, ?array $row): array
    {
        $keep = ['name', 'description', 'permissions', 'is_active'];

        return array_intersect_key($form, array_flip($row ? $keep : ['code', ...$keep]));
    }
}
