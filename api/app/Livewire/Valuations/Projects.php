<?php

namespace App\Livewire\Valuations;

use App\Livewire\CrudPage;
use App\Support\Web\Options;
use App\Support\Web\Ui;
use Illuminate\Support\Facades\Route;

/** Entrada a cada pantalla por obra de valuaciones: las obras a su alcance en esa pantalla. */
class Projects extends CrudPage
{
    /** Pantallas por obra, en el orden del selector: [ruta con {id}, rótulo, listado]. */
    public const VIEWS = [
        'VAL_VALUATIONS' => ['val.valuations', 'Valuaciones', 'valuaciones/listado'],
        'PRJ_MEASUREMENTS' => ['val.measurements', 'Mediciones', 'obras/mediciones'],
        'VAL_ADVANCES' => ['val.advances', 'Anticipos', 'valuaciones/anticipos'],
        'VAL_DEDUCTIONS' => ['val.deductions', 'Retenciones', 'valuaciones/retenciones'],
        'VAL_CHANGES' => ['val.changes', 'Modificaciones', 'valuaciones/modificaciones'],
        'ESC_ESCALATIONS' => ['esc.escalations', 'Reconsideraciones', 'reconsideraciones/listado'],
        'CLS_CLOSING' => ['cls.closing', 'Cierre', 'cierre/obras'],
    ];

    public const HELP = [
        'VAL_VALUATIONS' => 'Elija una obra. Para valuar, su presupuesto debe estar protegido.',
        'PRJ_MEASUREMENTS' => 'Elija una obra para cargar o aprobar sus mediciones.',
        'VAL_ADVANCES' => 'Elija una obra para registrar su anticipo y ver cuánto falta por amortizar.',
        'VAL_DEDUCTIONS' => 'Elija una obra para definir las retenciones de su carátula.',
        'VAL_CHANGES' => 'Elija una obra para tramitar aumentos, disminuciones y obras extras. Su presupuesto debe estar protegido.',
        'ESC_ESCALATIONS' => 'Elija una obra para reconsiderar los precios de sus valuaciones aprobadas.',
        'CLS_CLOSING' => 'Elija una obra para ver su cuadro de cierre y tramitar el cierre y el acta de terminación.',
    ];

    public string $view = 'VAL_VALUATIONS';

    public function mount(): void
    {
        $m = request()->route('module');
        $this->view = isset(self::VIEWS[$m]) ? $m : 'VAL_VALUATIONS';
    }

    /** Pantallas ya disponibles que el usuario puede ver. */
    public static function available(): array
    {
        return array_filter(self::VIEWS, fn ($v, $m) => Route::has($v[0]) && Ui::can($m, 'view'), ARRAY_FILTER_USE_BOTH);
    }

    protected function config(): array
    {
        return ['title' => self::VIEWS[$this->view][1], 'module' => $this->view, 'path' => 'project-picker', 'noAdd' => true, 'noEdit' => true, 'deletePerm' => '-',
            'subtitle' => self::HELP[$this->view], 'searchPlaceholder' => 'Buscar obra…',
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
            ['key' => 'is_protected', 'label' => 'Presupuesto', 'hide' => 'md', 'fn' => fn ($r) => $r['is_protected'] ? Ui::badge('Protegido', 'teal') : Ui::badge('Abierto', 'gray')],
            ['key' => 'subtotal', 'label' => 'Contrato sin IVA', 'class' => 'num', 'hide' => 'md', 'fn' => fn ($r) => e(Ui::money($r['subtotal'], $r['currency_code']))],
            ['key' => 'start_date', 'label' => 'Inicio', 'type' => 'date', 'hide' => 'lg'],
        ];
    }

    protected function rowUrl(array $row): ?string
    {
        return route(self::VIEWS[$this->view][0], $row['id']);
    }
}
