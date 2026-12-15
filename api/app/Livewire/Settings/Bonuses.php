<?php

namespace App\Livewire\Settings;

use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;

class Bonuses extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Bonos por trabajador y día', 'entity' => 'Bono', 'module' => 'SET_PARAMETERS', 'path' => 'settings/bonuses', 'noSearch' => true, 'addPerm' => 'edit', 'deletePerm' => 'edit',
            'subtitle' => 'Se suman a la mano de obra de cada APU (ej. cesta ticket). Con límite de salario solo aplican a trabajadores que ganen hasta ese monto.'];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<b>'.e($r['code']).'</b>'],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'amount', 'label' => 'Monto/día', 'type' => 'money', 'currencyKey' => 'currency_code'],
            ['key' => 'salary_limit', 'label' => 'Límite salario', 'class' => 'num', 'fn' => fn ($r) => e($r['salary_limit'] ? Ui::money($r['salary_limit'], $r['currency_code']) : 'Todos')],
            ['key' => 'is_active', 'label' => 'Estado', 'fn' => fn ($r) => $r['is_active'] ? '<span class="badge bg-teal-50 text-teal-800">Activo</span>' : '<span class="badge bg-zinc-100 text-zinc-600">Inactivo</span>'],
        ];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true],
            ['name' => 'name', 'label' => 'Nombre', 'required' => true],
            ['name' => 'amount', 'label' => 'Monto por día', 'type' => 'number', 'required' => true, 'min' => 0],
            ['name' => 'currency_code', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'options' => Options::CURRENCY],
            ['name' => 'salary_limit', 'label' => 'Límite de salario diario (opcional)', 'type' => 'number', 'min' => 0],
            ['name' => 'is_active', 'label' => 'Activo', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['currency_code' => 'USD', 'is_active' => true];
    }
}
