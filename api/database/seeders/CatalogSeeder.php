<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Catálogos del sistema (idempotente; se ejecuta en cada instalación/actualización). */
class CatalogSeeder extends Seeder
{
    public const PERMISSIONS = [
        'access' => 'Acceso', 'view' => 'Ver lo propio', 'view_all' => 'Ver todo', 'add_new' => 'Crear',
        'edit' => 'Editar', 'delete' => 'Eliminar', 'download' => 'Descargar / exportar', 'import' => 'Importar',
        'approve' => 'Aprobar', 'close' => 'Cerrar', 'configure' => 'Configurar',
    ];

    private const CRUD = ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'download'];

    public static function modules(): array
    {
        return [
            // code, parent, name, icon, route, scope, perms, order, offline message
            ['DASHBOARD', null, 'Tablero', 'layout-dashboard', '/tablero', 'company', ['access'], 10],
            ['DSH_INDICATORS', 'DASHBOARD', 'Resumen e indicadores', 'chart-pie', '/', 'company', ['access', 'view', 'view_all', 'download'], 11],
            ['DSH_ALERTS', 'DASHBOARD', 'Alertas', 'bell', '/tablero/alertas', 'company', ['access', 'view', 'view_all'], 12],
            ['DSH_REPORTS', 'DASHBOARD', 'Reportes', 'report', '/tablero/reportes', 'company', ['access', 'view', 'view_all', 'download'], 13],

            ['PROJECTS', null, 'Obras y presupuestos', 'building-skyscraper', '/obras', 'company', ['access'], 20],
            ['PRJ_PROJECTS', 'PROJECTS', 'Obras', 'building', '/obras/listado', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'configure'], 21],
            ['PRJ_BUDGETS', 'PROJECTS', 'Presupuestos', 'calculator', '/obras/presupuestos', 'company', ['access', 'view', 'view_all', 'edit', 'download', 'configure'], 22],
            ['PRJ_MEASUREMENTS', 'PROJECTS', 'Mediciones', 'ruler-2', '/obras/mediciones', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'approve', 'download'], 23],
            ['SCHEDULE', null, 'Cronograma', 'timeline', '/cronograma', 'company', ['access'], 30],
            ['SCH_GANTT', 'SCHEDULE', 'Programa de obra', 'chart-gantt', '/cronograma/gantt', 'company', self::CRUD, 31],
            ['SCH_CASHFLOW', 'SCHEDULE', 'Desembolsos y curva S', 'chart-line', '/cronograma/desembolsos', 'company', ['access', 'view', 'view_all', 'download'], 32],
            ['SCH_RESOURCES', 'SCHEDULE', 'Personal y equipos', 'chart-bar', '/cronograma/recursos', 'company', ['access', 'view', 'view_all', 'download'], 33],
            ['VALUATIONS', null, 'Valuaciones', 'receipt', '/valuaciones', 'company', ['access'], 40],
            ['VAL_VALUATIONS', 'VALUATIONS', 'Valuaciones', 'file-invoice', '/valuaciones/listado', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'approve', 'configure', 'download'], 41],
            ['VAL_ADVANCES', 'VALUATIONS', 'Anticipos', 'cash', '/valuaciones/anticipos', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete'], 42],
            ['VAL_DEDUCTIONS', 'VALUATIONS', 'Retenciones', 'receipt-tax', '/valuaciones/retenciones', 'company', ['access', 'view', 'view_all', 'edit'], 43],
            ['VAL_CHANGES', 'VALUATIONS', 'Modificaciones', 'arrows-diff', '/valuaciones/modificaciones', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'approve', 'download'], 44],
            ['ESCALATION', null, 'Reconsideraciones', 'trending-up', '/reconsideraciones', 'company', ['access'], 50],
            ['ESC_ESCALATIONS', 'ESCALATION', 'Reconsideraciones de precios', 'trending-up', '/reconsideraciones/listado', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'approve', 'download'], 51],
            ['CLOSING', null, 'Cierre de obra', 'flag', '/cierre', 'company', ['access'], 60],
            ['CLS_CLOSING', 'CLOSING', 'Cierre de obra', 'flag', '/cierre/obras', 'company', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'approve', 'download'], 61],

            ['PRICES', null, 'Base de precios', 'database', '/precios', 'company', ['access'], 70],
            ['PRC_BOOKS', 'PRICES', 'Bases de precios', 'books', '/precios/bases', 'company', self::CRUD, 71],
            ['PRC_INPUTS', 'PRICES', 'Insumos', 'packages', '/precios/insumos', 'company', self::CRUD, 72],
            ['PRC_ITEMS', 'PRICES', 'Partidas y APU', 'list-details', '/precios/partidas', 'company', self::CRUD, 73],
            ['PRC_FAMILIES', 'PRICES', 'Familias e índices', 'category', '/precios/familias', 'company', self::CRUD, 74],
            ['PRC_UNITS', 'PRICES', 'Unidades', 'ruler-measure', '/precios/unidades', 'company', self::CRUD, 75],

            ['SETTINGS', null, 'Parámetros', 'settings', '/parametros', 'company', ['access'], 80],
            ['SET_COMPANY', 'SETTINGS', 'Empresa, logo y firmas', 'building', '/parametros/empresa', 'company', ['access', 'view', 'edit'], 81],
            ['SET_PARAMETERS', 'SETTINGS', 'Parámetros y bonos', 'adjustments', '/parametros/generales', 'company', ['access', 'view', 'edit'], 82],
            ['SET_CURRENCIES', 'SETTINGS', 'Monedas y tasas', 'currency-dollar', '/parametros/tasas', 'global', ['access', 'view', 'view_all', 'add_new', 'approve', 'configure', 'download'], 83],

            ['ADMIN', null, 'Seguridad', 'shield-lock', '/seguridad', 'company', ['access'], 90],
            ['ADM_USERS', 'ADMIN', 'Usuarios y permisos', 'users', '/seguridad/usuarios', 'company', ['access', 'view', 'add_new', 'edit', 'delete'], 91],
            ['ADM_AUDIT', 'ADMIN', 'Auditoría', 'history', '/seguridad/auditoria', 'company', ['access', 'view', 'download'], 92],
            ['ADM_COMPANIES', 'ADMIN', 'Empresas', 'building-community', '/seguridad/empresas', 'platform', ['access', 'view', 'add_new', 'edit'], 93],
            ['ADM_ROLES', 'ADMIN', 'Roles', 'id-badge', '/seguridad/roles', 'platform', ['access', 'view', 'add_new', 'edit', 'delete'], 94],
            ['ADM_MODULES', 'ADMIN', 'Módulos', 'apps', '/seguridad/modulos', 'platform', ['access', 'view', 'edit'], 95],
        ];
    }

    public static function roles(): array
    {
        $all = array_keys(self::PERMISSIONS);

        return [
            ['MANAGER', 'Gerente de proyectos', 'Gestión completa de los módulos asignados.', $all],
            ['ESTIMATOR', 'Presupuestista / ingeniero de costos', 'Bases de precios, partidas, APU y presupuestos.', ['access', 'view', 'view_all', 'add_new', 'edit', 'delete', 'download', 'import']],
            ['PLANNER', 'Planificador', 'Cronogramas y programación de obra.', ['access', 'view', 'view_all', 'add_new', 'edit', 'download']],
            ['RESIDENT', 'Ingeniero residente', 'Mediciones y avance de sus obras.', ['access', 'view', 'add_new', 'edit']],
            ['INSPECTOR', 'Inspector', 'Revisa y aprueba mediciones y valuaciones.', ['access', 'view', 'view_all', 'approve', 'download']],
            ['ACCOUNTANT', 'Administración', 'Tasas de cambio, anticipos y retenciones.', ['access', 'view', 'view_all', 'add_new', 'approve', 'configure', 'download']],
            ['VIEWER', 'Consulta', 'Solo lectura.', ['access', 'view', 'view_all', 'download']],
        ];
    }

    public function run(): void
    {
        $order = 0;
        foreach (self::PERMISSIONS as $slug => $name) {
            DB::table('catalogs_permissions')->updateOrInsert(['slug' => $slug], ['name' => $name, 'order_list' => ++$order]);
        }
        $created = [];
        foreach (self::modules() as $m) {
            [$code, $parent, $name, $icon, $route, $scope, $perms, $ord] = $m;
            $offline = $m[8] ?? null;
            $mod = Module::firstOrNew(['code' => $code]);
            $mod->fill([
                'parent_code' => $parent, 'icon' => $icon, 'route' => $route, 'scope' => $scope, 'permissions' => $perms,
                'is_active' => true,
            ]);
            if (! $mod->exists) {
                $created[] = $code;
                $mod->fill(['name' => $name, 'order_list' => $ord, 'is_offline' => $offline !== null, 'offline_message' => $offline]);
            }
            $mod->save();
        }
        // Al instalar en una base existente, quien ya veía el tablero recibe sus nuevas pantallas con los mismos roles.
        $new = array_values(array_filter($created, fn ($c) => str_starts_with($c, 'DSH_')));
        foreach ($new as $code) {
            DB::statement("INSERT INTO user_modules (user_id, company_id, module_code, role_ids, permissions, created_at, updated_at)
                SELECT user_id, company_id, ?, role_ids, '[]'::jsonb, now(), now() FROM user_modules WHERE module_code = 'DASHBOARD'
                ON CONFLICT (user_id, company_id, module_code) DO NOTHING", [$code]);
        }
        foreach (self::roles() as [$code, $name, $desc, $perms]) {
            $role = Role::firstOrNew(['code' => $code]);
            if (! $role->exists) {
                $role->fill(['name' => $name, 'description' => $desc, 'permissions' => $perms, 'is_system' => true])->save();
            }
        }
        foreach ([['USD', 'Dólar estadounidense', 'US$', 1], ['VES', 'Bolívar', 'Bs.', 2]] as [$code, $name, $symbol, $ord]) {
            DB::table('currencies')->updateOrInsert(['code' => $code], ['name' => $name, 'symbol' => $symbol, 'decimals' => 2, 'order_list' => $ord, 'is_active' => true, 'updated_at' => now(), 'created_at' => now()]);
        }
    }
}
