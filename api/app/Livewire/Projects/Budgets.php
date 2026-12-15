<?php

namespace App\Livewire\Projects;

use App\Livewire\CrudPage;

/** Entrada al módulo de presupuestos: elegir la obra. */
class Budgets extends CrudPage
{
    protected function config(): array
    {
        return ['title' => 'Presupuestos', 'module' => 'PRJ_BUDGETS', 'path' => 'projects', 'noAdd' => true, 'noEdit' => true, 'deletePerm' => '-',
            'subtitle' => 'Elija una obra para abrir su presupuesto, sus análisis de precios y sus insumos.', 'searchPlaceholder' => 'Buscar obra…',
            'empty' => 'No hay obras a su alcance. Si espera ver alguna, pida que se la asignen.'];
    }

    protected function columns(): array
    {
        return Projects::listColumns();
    }

    protected function rowUrl(array $row): ?string
    {
        return route('budget', $row['id']);
    }
}
