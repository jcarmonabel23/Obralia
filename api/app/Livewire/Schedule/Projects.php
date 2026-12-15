<?php

namespace App\Livewire\Schedule;

use App\Livewire\CrudPage;
use App\Support\Web\Options;

/** Entrada a cada pantalla del cronograma: las obras a su alcance en esa pantalla. */
class Projects extends CrudPage
{
    public const VIEWS = [
        'SCH_GANTT' => ['schedule.gantt', 'Programa', 'cronograma/gantt'],
        'SCH_CASHFLOW' => ['schedule.cashflow', 'Desembolsos y curva S', 'cronograma/desembolsos'],
        'SCH_RESOURCES' => ['schedule.resources', 'Personal y equipos', 'cronograma/recursos'],
    ];

    public string $view = 'SCH_GANTT';

    public function mount(): void
    {
        $this->view = request()->route('module') ?? 'SCH_GANTT';
    }

    protected function config(): array
    {
        return ['title' => self::VIEWS[$this->view][1], 'module' => $this->view, 'path' => 'schedule/projects', 'noAdd' => true, 'noEdit' => true, 'deletePerm' => '-',
            'subtitle' => 'Elija una obra. El cronograma se calcula con las cantidades y los rendimientos de su presupuesto.', 'searchPlaceholder' => 'Buscar obra…',
            'empty' => 'No hay obras a su alcance. Si espera ver alguna, pida que se la asignen.'];
    }

    protected function params(): array
    {
        return ['module' => $this->view];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'type' => 'mono'],
            ['key' => 'name', 'label' => 'Obra', 'fn' => fn ($r) => '<div class="font-medium">'.e($r['name']).'</div><div class="text-xs dimmed">'.e(implode(' · ', array_filter([$r['client_name'] ?? null, $r['city'] ?? null]))).'</div>'],
            ['key' => 'status', 'label' => 'Estado', 'hide' => 'sm', 'fn' => fn ($r) => Options::statusBadge($r['status'])],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date', 'hide' => 'md'],
            ['key' => 'duration_days', 'label' => 'Plazo (días)', 'class' => 'num', 'hide' => 'md', 'fn' => fn ($r) => e($r['duration_days'] ?? '—')],
        ];
    }

    protected function rowUrl(array $row): ?string
    {
        return route(self::VIEWS[$this->view][0], $row['id']);
    }
}
