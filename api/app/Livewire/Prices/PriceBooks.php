<?php

namespace App\Livewire\Prices;

use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;

class PriceBooks extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Bases de precios', 'entity' => 'Base de precios', 'module' => 'PRC_BOOKS', 'path' => 'prices/books',
            'subtitle' => 'Cada base agrupa insumos y partidas con su moneda y fecha de precios.'];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'fn' => fn ($r) => '<b>'.e($r['code']).'</b>'.($r['is_default'] ? ' <span class="badge bg-ocre-50 text-ocre-800">Predeterminada</span>' : '')],
            ['key' => 'name', 'label' => 'Nombre'],
            ['key' => 'currency_code', 'label' => 'Moneda'],
            ['key' => 'price_date', 'label' => 'Fecha precios', 'type' => 'date', 'hide' => 'md'],
            ['key' => 'items_count', 'label' => 'Partidas', 'type' => 'num', 'decimals' => 0],
            ['key' => 'inputs', 'label' => 'Insumos', 'class' => 'num', 'fn' => fn ($r) => Ui::num(($r['materials_count'] ?? 0) + ($r['equipment_count'] ?? 0) + ($r['labor_count'] ?? 0), 0)],
        ];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Código', 'required' => true, 'upper' => true, 'hint' => 'Mayúsculas, números, guion'],
            ['name' => 'name', 'label' => 'Nombre', 'required' => true],
            ['name' => 'currency_code', 'label' => 'Moneda', 'type' => 'select', 'required' => true, 'options' => Options::CURRENCY],
            ['name' => 'price_date', 'label' => 'Fecha de los precios', 'type' => 'date'],
            ['name' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['name' => 'is_default', 'label' => 'Base predeterminada', 'type' => 'switch'],
            ['name' => 'is_active', 'label' => 'Activa', 'type' => 'switch'],
        ];
    }

    protected function defaults(): array
    {
        return ['currency_code' => 'USD', 'is_active' => true, 'is_default' => false];
    }

    protected function toForm(array $row): array
    {
        $row['price_date'] = isset($row['price_date']) ? substr((string) $row['price_date'], 0, 10) : null;

        return $row;
    }

    protected function fromForm(array $form, ?array $row): array
    {
        return array_intersect_key($form, array_flip(['code', 'name', 'currency_code', 'price_date', 'description', 'is_default', 'is_active']));
    }

    protected function canDelete(array $row): bool
    {
        return ! $row['is_default'];
    }
}
