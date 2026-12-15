<?php

namespace App\Livewire\Prices;

use App\Livewire\CrudPage;

class Units extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Unidades de medida', 'entity' => 'Unidad', 'module' => 'PRC_UNITS', 'path' => 'prices/units', 'perPage' => 50];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<b>'.e($r['code']).'</b>'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'is_active', 'label' => 'Estado', 'fn' => fn ($r) => self::active($r['is_active'], 'Activa', 'Inactiva')],
        ];
    }

    public static function active(bool $on, string $yes, string $no): string
    {
        return $on ? '<span class="badge bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200">'.$yes.'</span>' : '<span class="badge bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">'.$no.'</span>';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
            ['name' => 'name', 'label' => 'Nombre', 'required' => true],
            ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['is_active' => true];
    }
}
