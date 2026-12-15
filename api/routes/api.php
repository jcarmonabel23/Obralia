<?php

use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Admin\AuditController;
use App\Http\Controllers\Api\V1\Admin\CompaniesController;
use App\Http\Controllers\Api\V1\Admin\ModulesController;
use App\Http\Controllers\Api\V1\Admin\RolesController;
use App\Http\Controllers\Api\V1\Admin\UsersController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Prices\FamiliesController;
use App\Http\Controllers\Api\V1\Prices\InputsController;
use App\Http\Controllers\Api\V1\Prices\ItemTemplatesController;
use App\Http\Controllers\Api\V1\Prices\LookupsController;
use App\Http\Controllers\Api\V1\Prices\PriceBooksController;
use App\Http\Controllers\Api\V1\Prices\UnitsController;
use App\Http\Controllers\Api\V1\Projects\BudgetsController;
use App\Http\Controllers\Api\V1\Projects\ProjectsController;
use App\Http\Controllers\Api\V1\Schedule\ScheduleController;
use App\Http\Controllers\Api\V1\Projects\ProjectPickerController;
use App\Http\Controllers\Api\V1\Valuations\MeasurementsController;
use App\Http\Controllers\Api\V1\Valuations\ChangeOrdersController;
use App\Http\Controllers\Api\V1\Valuations\EscalationsController;
use App\Http\Controllers\Api\V1\Valuations\ClosingsController;
use App\Http\Controllers\Api\V1\Valuations\ValuationsController;
use App\Http\Controllers\Api\V1\Settings\BonusesController;
use App\Http\Controllers\Api\V1\Settings\CompanyProfileController;
use App\Http\Controllers\Api\V1\Settings\ParametersController;
use App\Http\Controllers\Api\V1\Settings\RatesController;
use App\Http\Controllers\Api\V1\SystemController;
use Illuminate\Support\Facades\Route;

/*
| Obralia API v1. Todas las rutas responden JSON. Autenticación: Bearer (token de acceso) +
| cookie httpOnly de refresh. Autorización: middleware module:<MÓDULO>,<permiso> sobre la empresa activa.
*/

Route::get('health', [SystemController::class, 'health'])->name('health');

// --- Autenticación (públicas, con límite por IP) -------------------------------------------------
Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->name('login');
    Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->name('otp');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot');
});
Route::post('auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:api')->name('auth.refresh');

// --- Sesión (permiten estar pendiente de cambio de contraseña) ----------------------------------
Route::prefix('auth')->name('auth.')->middleware(['auth.token:allow-password-change', 'throttle:api'])->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('change-password', [AuthController::class, 'changePassword'])->name('change-password');
});

Route::middleware(['auth.token', 'throttle:api'])->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
        Route::get('companies', [AuthController::class, 'companies'])->name('companies');
        Route::post('switch-company', [AuthController::class, 'switchCompany'])->name('switch-company');
        Route::get('sessions', [AuthController::class, 'sessions'])->name('sessions');
        Route::delete('sessions/{id}', [AuthController::class, 'revokeSession'])->name('sessions.revoke');
    });

    Route::get('dashboard', [SystemController::class, 'dashboard'])->middleware('module:DASHBOARD,access');
    Route::prefix('dashboard')->controller(DashboardController::class)->group(function () {
        Route::get('portfolio', 'portfolio')->middleware('module:DSH_INDICATORS,view');
        Route::get('portfolio/export', 'exportPortfolio')->middleware(['module:DSH_INDICATORS,download', 'throttle:export']);
        Route::get('alerts', 'alerts')->middleware('module:DASHBOARD,access');
        Route::get('reports', 'reports')->middleware('module:DSH_REPORTS,view');
        Route::get('reports/{code}', 'report')->middleware(['module:DSH_REPORTS,download', 'throttle:export']);
    });
    Route::get('rates/latest', [RatesController::class, 'latest']);
    Route::get('currencies', [RatesController::class, 'currencies']);
    Route::get('rates/convert', [RatesController::class, 'convert']);

    // --- Administración ---------------------------------------------------------------------
    Route::prefix('admin')->group(function () {
        Route::get('catalog', [UsersController::class, 'catalog'])->middleware('module:ADM_USERS,view');
        Route::get('users', [UsersController::class, 'index'])->middleware('module:ADM_USERS,view');
        Route::get('users/{id}', [UsersController::class, 'show'])->middleware('module:ADM_USERS,view');
        Route::post('users', [UsersController::class, 'store'])->middleware('module:ADM_USERS,add_new');
        Route::put('users/{id}', [UsersController::class, 'update'])->middleware('module:ADM_USERS,edit');
        Route::put('users/{id}/modules', [UsersController::class, 'updateModules'])->middleware('module:ADM_USERS,edit');
        Route::post('users/{id}/reset-password', [UsersController::class, 'resetPassword'])->middleware('module:ADM_USERS,edit');
        Route::post('users/{id}/unlock', [UsersController::class, 'unlock'])->middleware('module:ADM_USERS,edit');
        Route::post('users/{id}/revoke-sessions', [UsersController::class, 'revokeSessions'])->middleware('module:ADM_USERS,edit');
        Route::delete('users/{id}', [UsersController::class, 'destroy'])->middleware('module:ADM_USERS,delete');

        Route::get('roles', [RolesController::class, 'index'])->middleware('module:ADM_ROLES,view');
        Route::get('roles/{id}', [RolesController::class, 'show'])->middleware('module:ADM_ROLES,view');
        Route::post('roles', [RolesController::class, 'store'])->middleware('module:ADM_ROLES,add_new');
        Route::put('roles/{id}', [RolesController::class, 'update'])->middleware('module:ADM_ROLES,edit');
        Route::delete('roles/{id}', [RolesController::class, 'destroy'])->middleware('module:ADM_ROLES,delete');

        Route::get('modules', [ModulesController::class, 'index'])->middleware('module:ADM_MODULES,view');
        Route::put('modules/{id}', [ModulesController::class, 'update'])->middleware('module:ADM_MODULES,edit');

        Route::get('companies', [CompaniesController::class, 'index'])->middleware('module:ADM_COMPANIES,view');
        Route::get('companies/{id}', [CompaniesController::class, 'show'])->middleware('module:ADM_COMPANIES,view');
        Route::get('companies/{id}/members', [CompaniesController::class, 'members'])->middleware('module:ADM_COMPANIES,view');
        Route::post('companies', [CompaniesController::class, 'store'])->middleware('module:ADM_COMPANIES,add_new');
        Route::put('companies/{id}', [CompaniesController::class, 'update'])->middleware('module:ADM_COMPANIES,edit');

        Route::get('audit/data', [AuditController::class, 'data'])->middleware('module:ADM_AUDIT,view');
        Route::get('audit/access', [AuditController::class, 'access'])->middleware('module:ADM_AUDIT,view');
    });

    // --- Parámetros ---------------------------------------------------------------------------
    Route::prefix('settings')->group(function () {
        Route::get('company', [CompanyProfileController::class, 'show'])->middleware('module:SET_COMPANY,view');
        Route::put('company', [CompanyProfileController::class, 'update'])->middleware('module:SET_COMPANY,edit');
        Route::get('company/reports', [CompanyProfileController::class, 'reports'])->middleware('module:SET_COMPANY,view');
        Route::put('company/reports', [CompanyProfileController::class, 'saveReports'])->middleware('module:SET_COMPANY,edit');
        Route::post('company/logo', [CompanyProfileController::class, 'uploadLogo'])->middleware('module:SET_COMPANY,edit');
        Route::delete('company/logo', [CompanyProfileController::class, 'deleteLogo'])->middleware('module:SET_COMPANY,edit');

        Route::get('parameters', [ParametersController::class, 'index'])->middleware('module:SET_PARAMETERS,view');
        Route::put('parameters', [ParametersController::class, 'update'])->middleware('module:SET_PARAMETERS,edit');
        foreach (['bonuses' => BonusesController::class] as $uri => $ctl) {
            Route::get($uri, [$ctl, 'index'])->middleware('module:SET_PARAMETERS,view');
            Route::post($uri, [$ctl, 'store'])->middleware('module:SET_PARAMETERS,edit');
            Route::put("{$uri}/{id}", [$ctl, 'update'])->middleware('module:SET_PARAMETERS,edit');
            Route::delete("{$uri}/{id}", [$ctl, 'destroy'])->middleware('module:SET_PARAMETERS,edit');
        }

        Route::get('rates', [RatesController::class, 'index'])->middleware('module:SET_CURRENCIES,view');
        Route::post('rates', [RatesController::class, 'store'])->middleware('module:SET_CURRENCIES,add_new');
        Route::post('rates/fetch', [RatesController::class, 'fetch'])->middleware('module:SET_CURRENCIES,configure');
        Route::get('rates/runs', [RatesController::class, 'runs'])->middleware('module:SET_CURRENCIES,view');
        Route::post('rates/{id}/approve', [RatesController::class, 'approve'])->middleware('module:SET_CURRENCIES,approve');
        Route::post('rates/{id}/reject', [RatesController::class, 'reject'])->middleware('module:SET_CURRENCIES,approve');
    });

    // --- Obras y presupuestos -----------------------------------------------------------------
    Route::prefix('projects')->group(function () {
        // Listas comunes a ambos módulos: exigen acceso al grupo; el alcance por obra lo aplica ProjectAccess.
        Route::middleware('module:PROJECTS,access')->group(function () {
            Route::get('lookups/catalogs', [ProjectsController::class, 'catalogs']);
            Route::get('lookups/templates', [ProjectsController::class, 'templates']);
            Route::get('lookups/inputs', [ProjectsController::class, 'inputs']);
            Route::get('/', [ProjectsController::class, 'index']);
            Route::get('{id}', [ProjectsController::class, 'show']);
        });
        Route::post('/', [ProjectsController::class, 'store'])->middleware('module:PRJ_PROJECTS,add_new');
        Route::put('{id}', [ProjectsController::class, 'update'])->middleware('module:PRJ_PROJECTS,edit');
        Route::delete('{id}', [ProjectsController::class, 'destroy'])->middleware('module:PRJ_PROJECTS,delete');
        Route::post('{id}/duplicate', [ProjectsController::class, 'duplicate'])->middleware('module:PRJ_PROJECTS,add_new');
        Route::get('{id}/members', [ProjectsController::class, 'members'])->middleware('module:PRJ_PROJECTS,configure');
        Route::put('{id}/members', [ProjectsController::class, 'saveMembers'])->middleware('module:PRJ_PROJECTS,configure');

        Route::prefix('{id}/budget')->group(function () {
            Route::middleware('module:PRJ_BUDGETS,view')->group(function () {
                Route::get('/', [BudgetsController::class, 'show']);
                Route::get('items/{itemId}', [BudgetsController::class, 'showItem']);
                Route::get('inputs', [BudgetsController::class, 'inputs']);
            });
            Route::get('export', [BudgetsController::class, 'export'])->middleware(['module:PRJ_BUDGETS,download', 'throttle:export']);
            Route::middleware('module:PRJ_BUDGETS,edit')->group(function () {
                Route::post('items', [BudgetsController::class, 'storeItem']);
                Route::post('items/import', [BudgetsController::class, 'importTemplates']);
                Route::put('items/{itemId}', [BudgetsController::class, 'updateItem']);
                Route::delete('items/{itemId}', [BudgetsController::class, 'destroyItem']);
                Route::post('items/{itemId}/move', [BudgetsController::class, 'moveItem']);
                Route::put('items/{itemId}/lines', [BudgetsController::class, 'saveLines']);
                Route::post('items/{itemId}/solve', [BudgetsController::class, 'solve']);
                Route::post('inputs', [BudgetsController::class, 'storeInput']);
                Route::put('inputs/{inputId}', [BudgetsController::class, 'updateInput']);
                Route::delete('inputs/{inputId}', [BudgetsController::class, 'destroyInput']);
                Route::post('recalculate', [BudgetsController::class, 'recalculate']);
                Route::post('sort', [BudgetsController::class, 'sort']);
                Route::post('refresh-prices', [BudgetsController::class, 'refreshPrices']);
                Route::post('refresh-rate', [BudgetsController::class, 'refreshRate']);
                Route::post('sync-parameters', [BudgetsController::class, 'syncParameters']);
            });
            Route::post('protect', [BudgetsController::class, 'protect'])->middleware('module:PRJ_BUDGETS,configure');
            Route::post('unprotect', [BudgetsController::class, 'unprotect'])->middleware('module:PRJ_BUDGETS,configure');
        });
    });

    // --- Cronograma ---------------------------------------------------------------------------
    Route::prefix('schedule')->controller(ScheduleController::class)->group(function () {
        Route::get('projects', 'projects')->middleware('module:SCHEDULE,access');
        Route::get('{id}/gantt', 'gantt')->middleware('module:SCH_GANTT,view');
        Route::get('{id}/cashflow', 'cashflow')->middleware('module:SCH_CASHFLOW,view');
        Route::get('{id}/resources', 'resources')->middleware('module:SCH_RESOURCES,view');
        Route::get('{id}/gantt/export', 'exportGantt')->middleware(['module:SCH_GANTT,download', 'throttle:export']);
        Route::get('{id}/cashflow/export', 'exportCashflow')->middleware(['module:SCH_CASHFLOW,download', 'throttle:export']);
        Route::get('{id}/resources/export', 'exportResources')->middleware(['module:SCH_RESOURCES,download', 'throttle:export']);
        Route::put('{id}/settings', 'settings')->middleware('module:SCH_GANTT,edit');
        Route::put('{id}/tasks/{itemId}', 'saveTask')->middleware('module:SCH_GANTT,edit');
        Route::post('{id}/sequence', 'sequence')->middleware('module:SCH_GANTT,edit');
        Route::post('{id}/baselines', 'storeBaseline')->middleware('module:SCH_GANTT,add_new');
        Route::put('{id}/baselines/active', 'activateBaseline')->middleware('module:SCH_GANTT,add_new');
        Route::delete('{id}/baselines/{baselineId}', 'destroyBaseline')->middleware('module:SCH_GANTT,delete');
    });

    // --- Mediciones y valuaciones --------------------------------------------------------------
    Route::get('project-picker', ProjectPickerController::class);
    Route::prefix('measurements/{id}')->controller(MeasurementsController::class)->group(function () {
        Route::get('', 'index')->middleware('module:PRJ_MEASUREMENTS,view');
        Route::get('export', 'export')->middleware(['module:PRJ_MEASUREMENTS,download', 'throttle:export']);
        Route::post('', 'store')->middleware('module:PRJ_MEASUREMENTS,add_new');
        Route::post('approve', 'approve')->middleware('module:PRJ_MEASUREMENTS,approve');
        Route::post('unapprove', 'unapprove')->middleware('module:PRJ_MEASUREMENTS,approve');
        Route::put('{mid}', 'update')->middleware('module:PRJ_MEASUREMENTS,edit');
        Route::delete('{mid}', 'destroy')->middleware('module:PRJ_MEASUREMENTS,delete');
    });
    Route::prefix('valuations/{id}')->controller(ValuationsController::class)->group(function () {
        Route::get('advances', 'advances')->middleware('module:VAL_ADVANCES,view');
        Route::put('advances/terms', 'advanceTerms')->middleware('module:VAL_ADVANCES,edit');
        Route::post('advances', 'storeAdvance')->middleware('module:VAL_ADVANCES,add_new');
        Route::put('advances/{aid}', 'updateAdvance')->middleware('module:VAL_ADVANCES,edit');
        Route::delete('advances/{aid}', 'destroyAdvance')->middleware('module:VAL_ADVANCES,delete');
        Route::get('deductions', 'deductions')->middleware('module:VAL_DEDUCTIONS,view');
        Route::put('deductions', 'saveDeductions')->middleware('module:VAL_DEDUCTIONS,edit');
        Route::get('', 'index')->middleware('module:VAL_VALUATIONS,view');
        Route::post('', 'store')->middleware('module:VAL_VALUATIONS,add_new');
        Route::get('{vid}', 'show')->middleware('module:VAL_VALUATIONS,view');
        Route::get('{vid}/export', 'export')->middleware(['module:VAL_VALUATIONS,download', 'throttle:export']);
        Route::put('{vid}', 'update')->middleware('module:VAL_VALUATIONS,edit');
        Route::put('{vid}/items', 'items')->middleware('module:VAL_VALUATIONS,edit');
        Route::post('{vid}/measurements', 'fromMeasurements')->middleware('module:VAL_VALUATIONS,edit');
        Route::post('{vid}/submit', 'submit')->middleware('module:VAL_VALUATIONS,edit');
        Route::post('{vid}/return', 'returnToDraft')->middleware('module:VAL_VALUATIONS,view');
        Route::post('{vid}/approve', 'approve')->middleware('module:VAL_VALUATIONS,approve');
        Route::post('{vid}/reopen', 'reopen')->middleware('module:VAL_VALUATIONS,configure');
        Route::delete('{vid}', 'destroy')->middleware('module:VAL_VALUATIONS,delete');
    });
    Route::prefix('change-orders/{id}')->controller(ChangeOrdersController::class)->group(function () {
        Route::get('', 'index')->middleware('module:VAL_CHANGES,view');
        Route::post('', 'store')->middleware('module:VAL_CHANGES,add_new');
        Route::get('templates', 'templates')->middleware('module:VAL_CHANGES,edit');
        Route::get('{cid}', 'show')->middleware('module:VAL_CHANGES,view');
        Route::get('{cid}/export', 'export')->middleware(['module:VAL_CHANGES,download', 'throttle:export']);
        Route::get('{cid}/apu/{itemId}', 'apu')->middleware('module:VAL_CHANGES,view');
        Route::put('{cid}', 'update')->middleware('module:VAL_CHANGES,edit');
        Route::put('{cid}/items', 'items')->middleware('module:VAL_CHANGES,edit');
        Route::post('{cid}/extras', 'storeExtra')->middleware('module:VAL_CHANGES,edit');
        Route::put('{cid}/extras/{itemId}', 'updateExtra')->middleware('module:VAL_CHANGES,edit');
        Route::delete('{cid}/extras/{itemId}', 'destroyExtra')->middleware('module:VAL_CHANGES,edit');
        Route::post('{cid}/submit', 'submit')->middleware('module:VAL_CHANGES,edit');
        Route::post('{cid}/return', 'returnToDraft')->middleware('module:VAL_CHANGES,view');
        Route::post('{cid}/approve', 'approve')->middleware('module:VAL_CHANGES,approve');
        Route::delete('{cid}', 'destroy')->middleware('module:VAL_CHANGES,delete');
    });

    Route::prefix('escalations/{id}')->controller(EscalationsController::class)->group(function () {
        Route::get('', 'index')->middleware('module:ESC_ESCALATIONS,view');
        Route::post('', 'store')->middleware('module:ESC_ESCALATIONS,add_new');
        Route::get('{eid}', 'show')->middleware('module:ESC_ESCALATIONS,view');
        Route::get('{eid}/export', 'export')->middleware(['module:ESC_ESCALATIONS,download', 'throttle:export']);
        Route::put('{eid}', 'update')->middleware('module:ESC_ESCALATIONS,edit');
        Route::put('{eid}/prices', 'prices')->middleware('module:ESC_ESCALATIONS,edit');
        Route::post('{eid}/submit', 'submit')->middleware('module:ESC_ESCALATIONS,edit');
        Route::post('{eid}/return', 'returnToDraft')->middleware('module:ESC_ESCALATIONS,view');
        Route::post('{eid}/approve', 'approve')->middleware('module:ESC_ESCALATIONS,approve');
        Route::delete('{eid}', 'destroy')->middleware('module:ESC_ESCALATIONS,delete');
    });

    Route::prefix('closings/{id}')->controller(ClosingsController::class)->group(function () {
        Route::get('', 'show')->middleware('module:CLS_CLOSING,view');
        Route::post('', 'store')->middleware('module:CLS_CLOSING,add_new');
        Route::put('', 'update')->middleware('module:CLS_CLOSING,edit');
        Route::get('export', 'export')->middleware(['module:CLS_CLOSING,download', 'throttle:export']);
        Route::post('submit', 'submit')->middleware('module:CLS_CLOSING,edit');
        Route::post('return', 'returnToDraft')->middleware('module:CLS_CLOSING,view');
        Route::post('approve', 'approve')->middleware('module:CLS_CLOSING,approve');
        Route::delete('', 'destroy')->middleware('module:CLS_CLOSING,delete');
    });

    // --- Base de precios ----------------------------------------------------------------------
    Route::prefix('prices')->group(function () {
        $crud = function (string $uri, string $ctl, string $module) {
            Route::get($uri, [$ctl, 'index'])->middleware("module:{$module},view");
            Route::get("{$uri}/{id}", [$ctl, 'show'])->middleware("module:{$module},view");
            Route::post($uri, [$ctl, 'store'])->middleware("module:{$module},add_new");
            Route::put("{$uri}/{id}", [$ctl, 'update'])->middleware("module:{$module},edit");
            Route::delete("{$uri}/{id}", [$ctl, 'destroy'])->middleware("module:{$module},delete");
        };
        Route::post('inputs/adjust', [InputsController::class, 'adjust'])->middleware('module:PRC_INPUTS,edit');
        Route::get('inputs/{id}/history', [InputsController::class, 'history'])->middleware('module:PRC_INPUTS,view');
        $crud('books', PriceBooksController::class, 'PRC_BOOKS');
        $crud('inputs', InputsController::class, 'PRC_INPUTS');
        $crud('units', UnitsController::class, 'PRC_UNITS');
        $crud('families', FamiliesController::class, 'PRC_FAMILIES');
        Route::get('families/{id}/indexes', [FamiliesController::class, 'indexes'])->middleware('module:PRC_FAMILIES,view');
        Route::put('families/{id}/indexes', [FamiliesController::class, 'saveIndexes'])->middleware('module:PRC_FAMILIES,edit');
        Route::delete('families/{id}/indexes/{indexId}', [FamiliesController::class, 'deleteIndex'])->middleware('module:PRC_FAMILIES,edit');
        $crud('items', ItemTemplatesController::class, 'PRC_ITEMS');
        Route::put('items/{id}/lines', [ItemTemplatesController::class, 'saveLines'])->middleware('module:PRC_ITEMS,edit');
        Route::get('items/{id}/apu', [ItemTemplatesController::class, 'apu'])->middleware('module:PRC_ITEMS,view');
        Route::post('items/{id}/duplicate', [ItemTemplatesController::class, 'duplicate'])->middleware('module:PRC_ITEMS,add_new');

        Route::get('lookups/inputs', [LookupsController::class, 'inputs'])->middleware('module:PRC_ITEMS,view');
        Route::get('lookups/catalogs', [LookupsController::class, 'catalogs'])->middleware('module:PRICES,access');

    });
});
