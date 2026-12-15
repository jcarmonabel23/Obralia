<?php

use App\Http\Controllers\Web\AuthController;
use App\Livewire;
use Illuminate\Support\Facades\Route;

/*
| Interfaz web (Blade + Livewire). Mismas rutas que tenía el cliente React. La autenticación usa la sesión
| de Laravel enlazada a user_sessions (middleware auth.web) y cada pantalla exige el permiso de su módulo.
*/

// --- Ingreso (público) ---------------------------------------------------------------------------
Route::get('ingresar', [AuthController::class, 'showLogin'])->name('login');
Route::post('ingresar', [AuthController::class, 'login']);
Route::post('ingresar/codigo', [AuthController::class, 'verify'])->name('login.verify');
Route::post('ingresar/reiniciar', [AuthController::class, 'restart'])->name('login.restart');
Route::post('recuperar-clave', [AuthController::class, 'forgot'])->name('password.forgot');

// --- Sesión (permite estar pendiente de cambio de contraseña) -------------------------------------
Route::middleware('auth.web:allow-password-change')->group(function () {
    Route::get('cambiar-clave', [AuthController::class, 'showChangePassword'])->name('password.change');
    Route::post('cambiar-clave', [AuthController::class, 'changePassword']);
    Route::post('salir', [AuthController::class, 'logout'])->name('logout');
});

// --- Aplicación -------------------------------------------------------------------------------------
Route::middleware('auth.web')->group(function () {
    Route::post('empresa', [AuthController::class, 'switchCompany'])->name('company.switch');
    Route::post('preferencias', [AuthController::class, 'prefs'])->name('prefs');

    Route::get('/', Livewire\Home::class)->name('home');
    Route::redirect('tablero', '/');
    Route::get('mi-cuenta', Livewire\Account\Profile::class)->name('account');
    Route::get('modulo/{code}', Livewire\Offline::class)->name('offline');

    // Pantallas por módulo: [ruta, componente, módulo]. Las que aún no se migran muestran un aviso.
    $pages = [
        ['tablero/alertas', Livewire\Dashboard\Alerts::class, 'DSH_ALERTS'],
        ['tablero/reportes', Livewire\Dashboard\Reports::class, 'DSH_REPORTS'],
        ['obras/listado', Livewire\Projects\Projects::class, 'PRJ_PROJECTS'],
        ['obras/presupuestos', Livewire\Projects\Budgets::class, 'PRJ_BUDGETS'],
        ['obras/presupuestos/{id}', Livewire\Projects\Budget::class, 'PRJ_BUDGETS'],
        ['obras/presupuestos/{id}/partidas/{itemId}', Livewire\Projects\BudgetItem::class, 'PRJ_BUDGETS'],
        ['obras/mediciones', Livewire\Valuations\Projects::class, 'PRJ_MEASUREMENTS'],
        ['obras/mediciones/{id}', Livewire\Valuations\Measurements::class, 'PRJ_MEASUREMENTS'],
        ['valuaciones/listado', Livewire\Valuations\Projects::class, 'VAL_VALUATIONS'],
        ['valuaciones/listado/{id}', Livewire\Valuations\Valuations::class, 'VAL_VALUATIONS'],
        ['valuaciones/listado/{id}/{vid}', Livewire\Valuations\Valuation::class, 'VAL_VALUATIONS'],
        ['valuaciones/anticipos', Livewire\Valuations\Projects::class, 'VAL_ADVANCES'],
        ['valuaciones/anticipos/{id}', Livewire\Valuations\Advances::class, 'VAL_ADVANCES'],
        ['valuaciones/retenciones', Livewire\Valuations\Projects::class, 'VAL_DEDUCTIONS'],
        ['valuaciones/retenciones/{id}', Livewire\Valuations\Deductions::class, 'VAL_DEDUCTIONS'],
        ['valuaciones/modificaciones', Livewire\Valuations\Projects::class, 'VAL_CHANGES'],
        ['valuaciones/modificaciones/{id}', Livewire\Valuations\ChangeOrders::class, 'VAL_CHANGES'],
        ['valuaciones/modificaciones/{id}/{cid}', Livewire\Valuations\ChangeOrder::class, 'VAL_CHANGES'],
        ['reconsideraciones/listado', Livewire\Valuations\Projects::class, 'ESC_ESCALATIONS'],
        ['reconsideraciones/listado/{id}', Livewire\Valuations\Escalations::class, 'ESC_ESCALATIONS'],
        ['reconsideraciones/listado/{id}/{eid}', Livewire\Valuations\Escalation::class, 'ESC_ESCALATIONS'],
        ['cierre/obras', Livewire\Valuations\Projects::class, 'CLS_CLOSING'],
        ['cierre/obras/{id}', Livewire\Valuations\Closing::class, 'CLS_CLOSING'],
        ['cronograma/gantt', Livewire\Schedule\Projects::class, 'SCH_GANTT'],
        ['cronograma/gantt/{id}', Livewire\Schedule\Gantt::class, 'SCH_GANTT'],
        ['cronograma/desembolsos', Livewire\Schedule\Projects::class, 'SCH_CASHFLOW'],
        ['cronograma/desembolsos/{id}', Livewire\Schedule\Cashflow::class, 'SCH_CASHFLOW'],
        ['cronograma/recursos', Livewire\Schedule\Projects::class, 'SCH_RESOURCES'],
        ['cronograma/recursos/{id}', Livewire\Schedule\Resources::class, 'SCH_RESOURCES'],
        ['precios/bases', Livewire\Prices\PriceBooks::class, 'PRC_BOOKS'],
        ['precios/insumos', Livewire\Prices\Inputs::class, 'PRC_INPUTS'],
        ['precios/partidas', Livewire\Prices\Items::class, 'PRC_ITEMS'],
        ['precios/partidas/{id}', Livewire\Prices\ItemDetail::class, 'PRC_ITEMS'],
        ['precios/familias', Livewire\Prices\Families::class, 'PRC_FAMILIES'],
        ['precios/unidades', Livewire\Prices\Units::class, 'PRC_UNITS'],
        ['parametros/empresa', Livewire\Settings\CompanyProfile::class, 'SET_COMPANY'],
        ['parametros/generales', Livewire\Settings\Parameters::class, 'SET_PARAMETERS'],
        ['parametros/tasas', Livewire\Settings\Rates::class, 'SET_CURRENCIES'],
        ['seguridad/usuarios', Livewire\Admin\Users::class, 'ADM_USERS'],
        ['seguridad/roles', Livewire\Admin\Roles::class, 'ADM_ROLES'],
        ['seguridad/modulos', Livewire\Admin\Modules::class, 'ADM_MODULES'],
        ['seguridad/empresas', Livewire\Admin\Companies::class, 'ADM_COMPANIES'],
        ['seguridad/auditoria', Livewire\Admin\Audit::class, 'ADM_AUDIT'],
    ];
    $names = ['cronograma/gantt/{id}' => 'schedule.gantt', 'cronograma/desembolsos/{id}' => 'schedule.cashflow', 'cronograma/recursos/{id}' => 'schedule.resources', 'obras/presupuestos' => 'budgets', 'obras/presupuestos/{id}' => 'budget', 'obras/presupuestos/{id}/partidas/{itemId}' => 'budget.item', 'precios/partidas' => 'prices.items', 'precios/partidas/{id}' => 'prices.item',
        'valuaciones/listado/{id}' => 'val.valuations', 'valuaciones/listado/{id}/{vid}' => 'val.valuation', 'obras/mediciones/{id}' => 'val.measurements',
        'valuaciones/anticipos/{id}' => 'val.advances', 'valuaciones/retenciones/{id}' => 'val.deductions',
        'valuaciones/modificaciones/{id}' => 'val.changes', 'valuaciones/modificaciones/{id}/{cid}' => 'val.change', 'reconsideraciones/listado/{id}' => 'esc.escalations',
        'reconsideraciones/listado/{id}/{eid}' => 'esc.escalation', 'cierre/obras/{id}' => 'cls.closing'];
    Route::get('descargas/presupuesto/{id}', [App\Http\Controllers\Web\DownloadController::class, 'budget'])->middleware('throttle:export')->name('budget.export');
    Route::get('descargas/cronograma/{id}/{what}', [App\Http\Controllers\Web\DownloadController::class, 'schedule'])->middleware('throttle:export')->name('schedule.export');
    Route::get('descargas/valuaciones/{what}/{id}/{vid?}', [App\Http\Controllers\Web\DownloadController::class, 'valuations'])->middleware('throttle:export')->name('val.export');
    Route::get('descargas/cartera', [App\Http\Controllers\Web\DownloadController::class, 'portfolio'])->middleware('throttle:export')->name('dashboard.export');
    Route::get('descargas/reporte/{code}', [App\Http\Controllers\Web\DownloadController::class, 'report'])->middleware('throttle:export')->name('report.export');

    foreach ($pages as [$uri, $component, $module]) {
        $r = Route::get($uri, $component)->middleware("module:{$module},access")->defaults('module', $module);
        isset($names[$uri]) && $r->name($names[$uri]);
    }
});
