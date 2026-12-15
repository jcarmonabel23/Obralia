<?php

namespace Database\Seeders;

use App\Models\BudgetItem;
use App\Models\Company;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Models\Module;
use App\Models\PriceBook;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserModule;
use App\Services\Companies\CompanyInitializer;
use App\Services\Companies\ParameterService;
use App\Services\Projects\BudgetService;
use App\Services\Projects\ProjectService;
use App\Services\Rates\RateService;
use App\Services\Schedule\ScheduleService;
use App\Services\Valuations\ChangeOrderService;
use App\Services\Valuations\ClosingService;
use App\Services\Valuations\EscalationService;
use App\Services\Valuations\MeasurementService;
use App\Services\Valuations\ValuationService;
use App\Models\Advance;
use App\Models\Valuation;
use App\Support\Context\RequestContext;
use App\Models\ScheduleDependency;
use App\Support\Context\DbContext;
use Illuminate\Database\Seeder;

/**
 * Datos de prueba: tres constructoras ficticias, usuarios con permisos distintos en cada una,
 * una base de precios de referencia en cada empresa, obras con su presupuesto y programa
 * y las tasas del día si hay conexión.
 *
 * Contraseña de los usuarios demo: Obralia*Demo2026 (no se exige cambio, SOLO para pruebas).
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Obralia*Demo2026';

    /** Familia de cada insumo de la base demo (los equipos van a EQU y la mano de obra a MO). */
    private const FAMILY_OF = [
        'CEM-GRIS' => 'CEM', 'ARENA-LAV' => 'AGR', 'PIEDRA-34' => 'AGR', 'AGUA' => 'VAR', 'BLOQ-AR15' => 'MAM', 'BLOQ-CE15' => 'MAM',
        'CABILLA' => 'ACE', 'ALAMBRE-18' => 'ACE', 'TABLA-PINO' => 'MAD', 'CLAVOS' => 'MAD',
        'MEZCL-1S' => 'EQU', 'VIBRADOR' => 'EQU', 'VOLTEO-8' => 'EQU', 'HERR-MEN' => 'EQU',
        'MAESTRO' => 'MO', 'ALBANIL' => 'MO', 'AYUDANTE' => 'MO', 'OBRERO' => 'MO',
    ];

    public const COMPANIES = [
        ['AVILA', 'Constructora Ávila Demo', 'Constructora Ávila Demo, C.A.', 'J-40000001-1', 'Caracas', 'Distrito Capital', '#c2410c'],
        ['LAGO', 'Obras del Lago Demo', 'Obras del Lago Demo, C.A.', 'J-40000002-2', 'Maracaibo', 'Zulia', '#0f766e'],
        ['ORINOCO', 'Ingeniería Orinoco Demo', 'Ingeniería Orinoco Demo, C.A.', 'J-40000003-3', 'Ciudad Guayana', 'Bolívar', '#1d4ed8'],
    ];

    public function run(): void
    {
        $companies = [];
        foreach (self::COMPANIES as [$code, $name, $legal, $rif, $city, $state, $color]) {
            $c = Company::firstOrCreate(['code' => $code], [
                'name' => $name, 'legal_name' => $legal, 'rif' => $rif, 'city' => $city, 'state' => $state, 'brand_color' => $color,
                'address' => "Av. Principal, {$city}", 'email' => strtolower($code).'@obralia.local', 'phone' => '0212-555-0000',
            ]);
            app(CompanyInitializer::class)->init($c);
            $companies[$code] = $c;
        }

        $roles = Role::pluck('id', 'code');
        $groups = [
            'PRICES' => Module::where('parent_code', 'PRICES')->pluck('code')->all(),
            'SETTINGS' => ['SET_COMPANY', 'SET_PARAMETERS'],
            'RATES' => ['SET_CURRENCIES'],
            'AUDIT' => ['ADM_AUDIT'],
            'DASH' => ['DASHBOARD', 'DSH_INDICATORS', 'DSH_ALERTS', 'DSH_REPORTS'],
            'PROJECTS' => ['PRJ_PROJECTS', 'PRJ_BUDGETS'],
            'SCHEDULE' => ['SCH_GANTT', 'SCH_CASHFLOW', 'SCH_RESOURCES'],
            'MEASURE' => ['PRJ_MEASUREMENTS'],
            'VAL' => ['VAL_VALUATIONS', 'VAL_CHANGES', 'ESC_ESCALATIONS', 'CLS_CLOSING'],
            'VAL_TERMS' => ['VAL_ADVANCES', 'VAL_DEDUCTIONS'],
        ];

        // [correo, nombre, cargo, [empresa => [esAdmin, [[grupo, rol], ...]]]]
        $users = [
            ['gerente@obralia.local', 'María Gerente (demo)', 'Gerente general', [
                'AVILA' => [true, []],
                'LAGO' => [false, [['DASH', 'VIEWER'], ['PRICES', 'VIEWER'], ['PROJECTS', 'VIEWER'], ['SCHEDULE', 'VIEWER'], ['SETTINGS', 'VIEWER'], ['RATES', 'VIEWER'],
                    ['MEASURE', 'VIEWER'], ['VAL', 'VIEWER'], ['VAL_TERMS', 'VIEWER']]],
            ]],
            ['presupuesto@obralia.local', 'Pedro Presupuestista (demo)', 'Ingeniero de costos', [
                'AVILA' => [false, [['DASH', 'VIEWER'], ['PRICES', 'ESTIMATOR'], ['PROJECTS', 'ESTIMATOR'], ['SCHEDULE', 'PLANNER'], ['SETTINGS', 'VIEWER'], ['RATES', 'VIEWER'],
                    ['MEASURE', 'ESTIMATOR'], ['VAL', 'ESTIMATOR'], ['VAL_TERMS', 'VIEWER']]],
                'ORINOCO' => [false, [['DASH', 'VIEWER'], ['PRICES', 'ESTIMATOR'], ['PROJECTS', 'ESTIMATOR'], ['RATES', 'VIEWER']]],
            ]],
            ['residente@obralia.local', 'Rosa Residente (demo)', 'Ingeniera residente', [
                // Sin rol: permisos sueltos. Con "view" (y no "view_all") solo ve las obras que tiene asignadas.
                'LAGO' => [false, [['DASH', 'VIEWER'], ['PRICES', 'VIEWER'], ['PROJECTS', ['access', 'view']], ['SCHEDULE', ['access', 'view']], ['RATES', 'VIEWER'],
                    ['MEASURE', 'RESIDENT'], ['VAL', ['access', 'view']]]],
            ]],
            ['administracion@obralia.local', 'Andrés Administración (demo)', 'Administrador', [
                // Aprueba mediciones y valuaciones que prepara el presupuestista, y lleva los anticipos.
                'AVILA' => [false, [['DASH', 'VIEWER'], ['RATES', 'ACCOUNTANT'], ['SETTINGS', 'VIEWER'], ['PROJECTS', 'VIEWER'],
                    ['MEASURE', 'INSPECTOR'], ['VAL', 'INSPECTOR'], ['VAL_TERMS', 'MANAGER']]],
                'LAGO' => [false, [['DASH', 'VIEWER'], ['RATES', 'ACCOUNTANT']]],
                'ORINOCO' => [false, [['DASH', 'VIEWER'], ['RATES', 'ACCOUNTANT']]],
            ]],
            ['consulta@obralia.local', 'Carlos Consulta (demo)', 'Auditor', [
                'AVILA' => [false, [['DASH', 'VIEWER'], ['PRICES', 'VIEWER'], ['PROJECTS', 'VIEWER'], ['SCHEDULE', 'VIEWER'], ['SETTINGS', 'VIEWER'], ['RATES', 'VIEWER'], ['AUDIT', 'VIEWER'],
                    ['MEASURE', 'VIEWER'], ['VAL', 'VIEWER'], ['VAL_TERMS', 'VIEWER']]],
                'LAGO' => [false, [['DASH', 'VIEWER'], ['PRICES', 'VIEWER'], ['PROJECTS', 'VIEWER'], ['SCHEDULE', 'VIEWER'], ['SETTINGS', 'VIEWER'], ['RATES', 'VIEWER'], ['AUDIT', 'VIEWER'],
                    ['MEASURE', 'VIEWER'], ['VAL', 'VIEWER'], ['VAL_TERMS', 'VIEWER']]],
                'ORINOCO' => [false, [['DASH', 'VIEWER'], ['PRICES', 'VIEWER'], ['PROJECTS', 'VIEWER'], ['SCHEDULE', 'VIEWER'], ['SETTINGS', 'VIEWER'], ['RATES', 'VIEWER'], ['AUDIT', 'VIEWER'],
                    ['MEASURE', 'VIEWER'], ['VAL', 'VIEWER'], ['VAL_TERMS', 'VIEWER']]],
            ]],
        ];

        foreach ($users as [$email, $name, $position, $memberships]) {
            $user = User::firstOrCreate(['email' => $email], [
                'name' => $name, 'position' => $position, 'password' => self::PASSWORD,
                'must_change_password' => false, 'password_changed_at' => now(),
            ]);
            $first = true;
            foreach ($memberships as $code => [$isAdmin, $assign]) {
                $cid = $companies[$code]->id;
                UserCompany::firstOrCreate(['user_id' => $user->id, 'company_id' => $cid], ['is_company_admin' => $isAdmin, 'is_default' => $first]);
                $first = false;
                foreach ($assign as [$group, $role]) {
                    foreach ($groups[$group] as $module) {
                        UserModule::updateOrCreate(
                            ['user_id' => $user->id, 'company_id' => $cid, 'module_code' => $module],
                            is_array($role) ? ['role_ids' => [], 'permissions' => $role] : ['role_ids' => [$roles[$role]], 'permissions' => []]
                        );
                    }
                }
            }
        }

        foreach ($companies as $company) {
            $this->manualBook($company);
        }

        try {
            $res = app(RateService::class)->fetchAll();
            foreach ($res['saved'] as $s) {
                $this->command?->info("Tasa {$s['type']} {$s['date']}: {$s['rate']}");
            }
            foreach ($res['errors'] as $e) {
                $this->command?->warn("Tasas: {$e}");
            }
        } catch (\Throwable $e) {
            $this->command?->warn('No se pudieron consultar las tasas: '.$e->getMessage());
        }

        // Después de las tasas: la obra congela la de la fecha de su presupuesto.
        $this->project($companies['AVILA'], 'GENERAL', ['code' => 'VIV-001', 'name' => 'Vivienda unifamiliar Los Naranjos (demo)', 'client_name' => 'Inversiones Los Naranjos Demo, C.A.', 'city' => 'Caracas', 'state' => 'Distrito Capital', 'duration_days' => 180], [
            'OBRAS PRELIMINARES' => [['REPLANTEO', 160], ['EXC-MANO', 24.5]],
            'ESTRUCTURA' => [['BASE-PIEDRA', 6], ['CONC-180', 9.8], ['CONC-210', 5.4], ['ACERO', 1850]],
            'ALBAÑILERÍA' => [['PARED-BC15', 210], ['PARED-B15', 96]],
        ]);
        $this->project($companies['LAGO'], 'GENERAL', ['code' => 'LAG-001', 'name' => 'Ampliación de módulo asistencial (demo)', 'client_name' => 'Alcaldía Demo', 'city' => 'Maracaibo', 'state' => 'Zulia', 'currency_code' => 'VES', 'duration_days' => 120], [
            'PRELIMINARES' => [['REPLANTEO', 320], ['EXC-MANO', 45]],
            'CONCRETO Y PAREDES' => [['CONC-210', 22], ['ENCOFRADO', 280], ['PARED-BC15', 540]],
        ], ['residente@obralia.local']);
        $this->project($companies['LAGO'], 'GENERAL', ['code' => 'LAG-002', 'name' => 'Demolición de depósito (demo)', 'city' => 'Cabimas', 'state' => 'Zulia'], [
            'DEMOLICIONES' => [['DEMOL-PARED', 150], ['BOTE', 400]],
        ]);
        // VIV-001 arrancó hace seis semanas: tiene mediciones, una valuación aprobada y otra en borrador.
        $this->schedule($companies['AVILA'], 'VIV-001', '50', now()->subWeeks(6)->startOfWeek()->toDateString());
        $this->valuations($companies['AVILA'], 'VIV-001');
        $this->changeOrders($companies['AVILA'], 'VIV-001');
        $this->escalations($companies['AVILA'], 'VIV-001');
        $this->project($companies['AVILA'], 'GENERAL', ['code' => 'CAS-001', 'name' => 'Caseta de vigilancia (demo, terminada)', 'client_name' => 'Inversiones Los Naranjos Demo, C.A.', 'city' => 'Caracas', 'state' => 'Distrito Capital', 'duration_days' => 45], [
            'OBRAS' => [['REPLANTEO', 40], ['CONC-180', 2.5], ['PARED-BC15', 36]],
        ]);
        $this->finished($companies['AVILA'], 'CAS-001');
        $this->residentMeasurement($companies['LAGO'], 'LAG-001');
        $this->schedule($companies['LAGO'], 'LAG-001', '100');
        $this->project($companies['ORINOCO'], 'GENERAL', ['code' => 'ORI-001', 'name' => 'Caseta de vigilancia (demo)', 'city' => 'Ciudad Guayana', 'state' => 'Bolívar', 'duration_days' => 45], [
            'ESTRUCTURA' => [['CONC-210', 12.5]],
            'ALBAÑILERÍA' => [['PARED-B15', 84]],
        ]);
    }

    /** @param array<string, list<array{0: string, 1: float}>> $chapters capítulo => [código de partida, cantidad] */
    private function project(Company $company, string $bookCode, array $data, array $chapters, array $assign = []): void
    {
        DbContext::forCompany($company->id, function () use ($company, $bookCode, $data, $chapters, $assign) {
            $book = PriceBook::where('code', $bookCode)->first();
            if (! $book || Project::where('code', $data['code'])->exists()) {
                return;
            }
            // Los parámetros se leen por empresa y el servicio los guarda en memoria.
            app(ParameterService::class)->forget();
            $project = app(ProjectService::class)->create($data + ['price_book_id' => $book->id, 'location' => $company->address]);
            $budget = app(BudgetService::class);
            $budget->mutate($project, function (Project $p) use ($budget, $book, $chapters) {
                $pos = 0;
                foreach ($chapters as $name => $items) {
                    BudgetItem::create(['project_id' => $p->id, 'row_type' => 'CHAPTER', 'position' => ++$pos, 'description' => $name]);
                    foreach ($items as [$code, $qty]) {
                        if ($tpl = ItemTemplate::where('price_book_id', $book->id)->where('code', $code)->first()) {
                            $budget->addFromTemplate($p, $tpl, (string) $qty, ++$pos);
                        }
                    }
                }
                $budget->recalculate($p);
            });
            foreach (User::whereIn('email', $assign)->get() as $u) {
                ProjectUser::create(['project_id' => $project->id, 'user_id' => $u->id]);
            }
            $this->command?->info("Obra demo {$data['code']} → {$company->code}");
        });
    }

    /** Programa demo: partidas encadenadas en orden (con solape si pct < 100) desde el próximo lunes. */
    private function schedule(Company $company, string $code, string $pct, ?string $start = null): void
    {
        DbContext::forCompany($company->id, function () use ($code, $pct, $start) {
            $p = Project::where('code', $code)->first();
            if (! $p || ScheduleDependency::where('project_id', $p->id)->exists()) {
                return;
            }
            $p->update(['start_date' => $p->start_date ?? $start ?? now()->next('Monday')->toDateString()]);
            app(ScheduleService::class)->sequence($p, 'ALL', $pct);
        });
    }

    /** Ejecuta $fn como el usuario indicado (autoría y segregación de funciones). */
    private function as(string $email, callable $fn): mixed
    {
        $ctx = app(RequestContext::class);
        $prev = $ctx->user;
        $ctx->user = User::where('email', $email)->firstOrFail();
        try {
            return DbContext::forCompany(DbContext::companyId(), $fn, $ctx->user->id);
        } finally {
            $ctx->user = $prev;
        }
    }

    /**
     * Anticipo del 30 %, retenciones, mediciones y dos valuaciones: la 1 aprobada (la prepara el presupuestista y la
     * aprueba administración) y la 2 en borrador. Sin tasa del día, la 1 queda enviada.
     */
    private function valuations(Company $company, string $code): void
    {
        DbContext::forCompany($company->id, function () use ($code) {
            $p = Project::where('code', $code)->first();
            if (! $p || Valuation::where('project_id', $p->id)->exists()) {
                return;
            }
            $items = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->orderBy('position')->get()->values();
            $start = $p->start_date->copy();
            // El presupuesto se hizo un mes antes del inicio: la valuación 1 cae en otro mes de índices (reconsideraciones).
            \Illuminate\Support\Facades\DB::table('projects')->where('id', $p->id)->update(['budget_date' => $start->copy()->subMonth()->toDateString()]);
            $p->refresh();
            $vs = app(ValuationService::class);
            $ms = app(MeasurementService::class);

            $this->as('presupuesto@obralia.local', function () use ($p, $items, $start, $ms) {
                app(BudgetService::class)->setProtected($p, true);
                $p->update(['contract_number' => 'CT-2026-014 (demo)', 'advance_pct' => 30, 'deductions' => [
                    ['name' => 'Retención de fiel cumplimiento', 'base' => 'GROSS', 'pct' => '5'],
                    ['name' => 'Retención de ISLR', 'base' => 'NET', 'pct' => '2'],
                    ['name' => 'Retención de IVA', 'base' => 'VAT', 'pct' => '75'],
                ]]);
                $day = fn (int $n) => $start->copy()->addDays($n)->toDateString();
                $ms->save($p, null, ['budget_item_id' => $items[0]->id, 'measured_on' => $day(1), 'description' => 'Área de la parcela', 'length' => 16, 'width' => 10]);
                $ms->save($p, null, ['budget_item_id' => $items[1]->id, 'measured_on' => $day(4), 'description' => 'Zanjas ejes A-C', 'length' => 35, 'width' => 0.5, 'height' => 0.7, 'times' => 2]);
                $ms->save($p, null, ['budget_item_id' => $items[2]->id, 'measured_on' => $day(7), 'description' => 'Bases B1 a B6', 'quantity' => 6]);
                $ms->save($p, null, ['budget_item_id' => $items[3]->id, 'measured_on' => $day(9), 'description' => 'Fundaciones ejes A y B', 'quantity' => 4.9]);
                $ms->save($p, null, ['budget_item_id' => $items[5]->id, 'measured_on' => $day(17), 'description' => 'Acero de columnas, planilla 3', 'quantity' => 900]);
            });
            $this->as('administracion@obralia.local', function () use ($p, $start) {
                Advance::create(['project_id' => $p->id, 'received_on' => $start->copy()->subDays(7)->toDateString(), 'reference' => 'TRF-0001 (demo)',
                    'amount' => (string) \Brick\Math\BigDecimal::of($p->subtotal)->multipliedBy('0.30')->toScale(2, \Brick\Math\RoundingMode::HALF_UP)]);
                $ids = \App\Models\Measurement::where('project_id', $p->id)->where('measured_on', '<', $start->copy()->addDays(14)->toDateString())->pluck('id')->all();
                app(MeasurementService::class)->approve($p, $ids);
            });
            $v1 = $this->as('presupuesto@obralia.local', function () use ($p, $start, $vs) {
                $v = $vs->create($p->fresh(), ['period_start' => $start->toDateString(), 'period_end' => $start->copy()->addDays(13)->toDateString(), 'valuation_date' => now()->toDateString()]);
                $vs->loadMeasurements($p, $v);
                $vs->submit($p, $v);

                return $v;
            });
            try {
                $this->as('administracion@obralia.local', fn () => $vs->approve($p, $v1));
                $this->as('presupuesto@obralia.local', function () use ($p, $start, $items, $vs) {
                    $v = $vs->create($p->fresh(), ['period_end' => $start->copy()->addDays(27)->toDateString(), 'valuation_date' => now()->toDateString()]);
                    $vs->setQuantities($p, $v, [['budget_item_id' => $items[3]->id, 'quantity' => '4.9'], ['budget_item_id' => $items[4]->id, 'quantity' => '5.4']]);
                });
                $this->command?->info("Valuaciones demo de {$code}: Nº 1 aprobada, Nº 2 en borrador");
            } catch (\App\Exceptions\ApiException $e) {
                $this->command?->warn("Valuación demo de {$code} sin aprobar: {$e->getMessage()}");
            }
        });
    }

    /** Acta de modificación Nº 1 aprobada: un aumento, una disminución y dos obras extras (una con análisis de la base). */
    private function changeOrders(Company $company, string $code): void
    {
        DbContext::forCompany($company->id, function () use ($code) {
            $p = Project::where('code', $code)->first();
            if (! $p || ! $p->is_protected || \App\Models\ChangeOrder::where('project_id', $p->id)->exists()) {
                return;
            }
            $items = BudgetItem::where('project_id', $p->id)->original()->where('row_type', 'ITEM')->orderBy('position')->get()->values();
            $cs = app(ChangeOrderService::class);
            $c = $this->as('presupuesto@obralia.local', function () use ($p, $items, $cs) {
                $c = $cs->create($p, ['title' => 'Ajustes de losa y paredes (demo)', 'order_date' => now()->toDateString(),
                    'reason' => 'Cambio de espesor de la losa de techo y supresión de la pared de arcilla del lindero, según instrucción de la inspección (demo).']);
                $cs->setQuantities($p, $c, [['budget_item_id' => $items[4]->id, 'quantity' => '1.6'], ['budget_item_id' => $items[7]->id, 'quantity' => '-16']]);
                if ($tpl = ItemTemplate::where('price_book_id', $p->price_book_id)->where('code', 'DEMOL-PARED')->first()) {
                    $cs->addExtra($p, $c, ['template_id' => $tpl->id, 'quantity' => '12']);
                }
                $cs->addExtra($p, $c, ['description' => 'IMPERMEABILIZACIÓN DE LOSA DE TECHO CON MANTO ASFÁLTICO DE 3 MM (precio convenido, demo).',
                    'unit_code' => 'M2', 'unit_price' => '14.50', 'quantity' => '60']);
                $cs->submit($p, $c);

                return $c;
            });
            $this->as('administracion@obralia.local', fn () => $cs->approve($p, $c));
            $this->command?->info("Acta de modificación demo de {$code}: Nº 1 aprobada");
        });
    }

    /**
     * Reconsideración Nº 1 de la valuación 1 por fórmula polinómica, aprobada, y la Nº 2 por insumos en borrador
     * (el cemento subió de 9,50 a 10,50 US$).
     */
    private function escalations(Company $company, string $code): void
    {
        DbContext::forCompany($company->id, function () use ($code) {
            $p = Project::where('code', $code)->first();
            $v = $p ? Valuation::where('project_id', $p->id)->where('number', 1)->where('status', 'APPROVED')->first() : null;
            if (! $v || \App\Models\Escalation::where('project_id', $p->id)->exists()) {
                return;
            }
            $es = app(EscalationService::class);
            $e = $this->as('presupuesto@obralia.local', function () use ($p, $v, $es) {
                $e = $es->create($p, ['valuation_id' => $v->id, 'method' => 'POLYNOMIAL', 'notes' => 'Índices por familia cargados en la base de precios (demo).']);
                $es->submit($p, $e);

                return $e;
            });
            $this->as('administracion@obralia.local', fn () => $es->approve($p, $e));
            $this->as('presupuesto@obralia.local', function () use ($p, $v, $es) {
                $e = $es->create($p, ['valuation_id' => $v->id, 'method' => 'INPUTS']);
                $cem = \App\Models\ProjectInput::where('project_id', $p->id)->where('code', 'CEM-GRIS')->first();
                if ($cem && \App\Models\EscalationLine::where('escalation_id', $e->id)->where('project_input_id', $cem->id)->exists()) {
                    $es->setPrices($p, $e, [['project_input_id' => $cem->id, 'price' => '10.50']]);
                }
            });
            $this->command?->info("Reconsideraciones demo de {$code}: Nº 1 polinómica aprobada, Nº 2 por insumos en borrador");
        });
    }

    /**
     * Obra terminada y cerrada: anticipo del 20 %, valuación 1 y valuación final aprobadas (quedan 4 M2 de pared sin
     * ejecutar), reconsideración polinómica de la valuación 1 y cierre aprobado.
     */
    private function finished(Company $company, string $code): void
    {
        DbContext::forCompany($company->id, function () use ($code) {
            $p = Project::where('code', $code)->first();
            if (! $p || Valuation::where('project_id', $p->id)->exists()) {
                return;
            }
            $start = now()->subMonths(3)->startOfWeek();
            \Illuminate\Support\Facades\DB::table('projects')->where('id', $p->id)->update([
                'start_date' => $start->toDateString(), 'budget_date' => $start->copy()->subMonth()->toDateString(), 'status' => 'IN_PROGRESS',
            ]);
            $p->refresh();
            $items = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->orderBy('position')->get()->values();
            $vs = app(ValuationService::class);
            $day = fn (int $n) => $start->copy()->addDays($n)->toDateString();
            $this->as('presupuesto@obralia.local', function () use ($p) {
                app(BudgetService::class)->setProtected($p, true);
                $p->update(['contract_number' => 'CT-2026-009 (demo)', 'advance_pct' => 20, 'deductions' => [['name' => 'Retención de fiel cumplimiento', 'base' => 'GROSS', 'pct' => '5']]]);
            });
            $this->as('administracion@obralia.local', fn () => Advance::create(['project_id' => $p->id, 'received_on' => $day(-5), 'reference' => 'TRF-0101 (demo)',
                'amount' => (string) \Brick\Math\BigDecimal::of($p->fresh()->subtotal)->multipliedBy('0.20')->toScale(2, \Brick\Math\RoundingMode::HALF_UP)]));
            $valuate = function (array $q, string $from, string $to, bool $final) use ($p, $vs) {
                $v = $this->as('presupuesto@obralia.local', function () use ($p, $vs, $q, $from, $to, $final) {
                    $v = $vs->create($p->fresh(), ['period_start' => $from, 'period_end' => $to, 'valuation_date' => now()->toDateString(), 'is_final' => $final]);
                    $vs->setQuantities($p, $v, $q);
                    $vs->submit($p, $v);

                    return $v;
                });
                $this->as('administracion@obralia.local', fn () => $vs->approve($p, $v));

                return $v;
            };
            try {
                $v1 = $valuate([['budget_item_id' => $items[0]->id, 'quantity' => '40'], ['budget_item_id' => $items[1]->id, 'quantity' => '2.5']], $day(0), $day(20), false);
                $valuate([['budget_item_id' => $items[2]->id, 'quantity' => '32']], $day(21), $day(44), true);
                $es = app(EscalationService::class);
                $e = $this->as('presupuesto@obralia.local', function () use ($p, $v1, $es) {
                    $e = $es->create($p, ['valuation_id' => $v1->id, 'method' => 'POLYNOMIAL']);
                    $es->submit($p, $e);

                    return $e;
                });
                $this->as('administracion@obralia.local', fn () => $es->approve($p, $e));
                $cs = app(ClosingService::class);
                $this->as('presupuesto@obralia.local', function () use ($p, $cs, $day) {
                    $cs->create($p, ['closing_date' => now()->toDateString(), 'completion_date' => $day(44), 'acceptance_date' => $day(50),
                        'observations' => 'Quedan 4 M2 de pared sin ejecutar por instrucción del propietario. Garantía de un año sobre la obra ejecutada (demo).']);
                    $cs->submit($p);
                });
                $this->as('administracion@obralia.local', fn () => $cs->approve($p));
                $this->command?->info("Obra demo {$code} terminada: dos valuaciones, una reconsideración y cierre aprobado");
            } catch (\App\Exceptions\ApiException $x) {
                $this->command?->warn("Cierre demo de {$code} incompleto: {$x->getMessage()}");
            }
        });
    }

    /** Una medición por aprobar cargada por la residente en su obra. */
    private function residentMeasurement(Company $company, string $code): void
    {
        DbContext::forCompany($company->id, function () use ($code) {
            $p = Project::where('code', $code)->first();
            if (! $p || \App\Models\Measurement::where('project_id', $p->id)->exists()) {
                return;
            }
            $item = BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->orderBy('position')->first();
            $this->as('residente@obralia.local', fn () => app(MeasurementService::class)->save($p, null, [
                'budget_item_id' => $item->id, 'measured_on' => now()->toDateString(), 'description' => 'Replanteo del módulo norte', 'length' => 20, 'width' => 8,
            ]));
        });
    }

    /** Base de precios de referencia (precios ilustrativos en USD), en la base predeterminada de la empresa. */
    private function manualBook(Company $company): void
    {
        DbContext::forCompany($company->id, function () {
            $book = PriceBook::where('is_default', true)->first();
            if (! $book || Input::where('price_book_id', $book->id)->exists()) {
                return;
            }
            $book->update(['name' => 'Precios de referencia 2026 (demo)', 'description' => 'Precios ilustrativos para pruebas; no son una cotización.']);
            // Familias de insumos con índices mensuales ilustrativos (base 100 hace doce meses), para la fórmula polinómica.
            $fam = [];
            foreach ([['MATERIAL', 'CEM', 'Cemento y concreto', '2.4'], ['MATERIAL', 'AGR', 'Agregados', '1.6'], ['MATERIAL', 'ACE', 'Acero de refuerzo', '3.1'],
                ['MATERIAL', 'MAM', 'Bloques y mampostería', '1.9'], ['MATERIAL', 'MAD', 'Madera y clavos', '1.4'], ['MATERIAL', 'VAR', 'Otros materiales', '1.2'],
                ['EQUIPMENT', 'EQU', 'Maquinaria y equipos', '2.0'], ['LABOR', 'MO', 'Mano de obra', '4.2']] as [$type, $fc, $fname, $monthly]) {
                $f = \App\Models\InputFamily::firstOrCreate(['input_type' => $type, 'code' => $fc], ['name' => $fname, 'reference' => 'DEMO']);
                $value = \Brick\Math\BigDecimal::of(100);
                for ($m = now()->startOfMonth()->subMonths(12); $m->lte(now()); $m->addMonth()) {
                    \App\Models\FamilyIndex::firstOrCreate(['family_id' => $f->id, 'year' => $m->year, 'month' => $m->month], ['value' => (string) $value->toScale(2, \Brick\Math\RoundingMode::HALF_UP), 'source' => 'DEMO']);
                    $value = $value->multipliedBy(\Brick\Math\BigDecimal::of($monthly)->dividedBy(100, 6)->plus(1));
                }
                $fam[$fc] = $f->id;
            }
            $mk = fn ($type, $code, $desc, $unit, $price, $extra = []) => Input::create(array_merge([
                'price_book_id' => $book->id, 'input_type' => $type, 'code' => $code, 'description' => $desc, 'unit_code' => $unit,
                'price' => $price, 'currency_code' => 'USD', 'price_date' => now()->toDateString(),
                'family_id' => $fam[self::FAMILY_OF[$code] ?? ''] ?? null,
            ], $extra));
            $i = [
                'CEM' => $mk('MATERIAL', 'CEM-GRIS', 'CEMENTO GRIS PORTLAND TIPO I, SACO 42,5 KG', 'SACO', '9.5000', ['waste_pct' => 3]),
                'ARE' => $mk('MATERIAL', 'ARENA-LAV', 'ARENA LAVADA', 'M3', '28.0000', ['waste_pct' => 5]),
                'PIE' => $mk('MATERIAL', 'PIEDRA-34', 'PIEDRA PICADA 3/4"', 'M3', '35.0000', ['waste_pct' => 5]),
                'AGU' => $mk('MATERIAL', 'AGUA', 'AGUA', 'M3', '2.0000'),
                'BLO' => $mk('MATERIAL', 'BLOQ-AR15', 'BLOQUE DE ARCILLA 15 X 20 X 30 CM', 'UND', '0.8500', ['waste_pct' => 3]),
                'ACE' => $mk('MATERIAL', 'CABILLA', 'ACERO DE REFUERZO EN CABILLAS FY 4200 KGF/CM2', 'KG', '1.3500', ['waste_pct' => 5]),
                'ALA' => $mk('MATERIAL', 'ALAMBRE-18', 'ALAMBRE DULCE Nº 18', 'KG', '2.2000'),
                'BLC' => $mk('MATERIAL', 'BLOQ-CE15', 'BLOQUE DE CEMENTO 15 X 20 X 40 CM', 'UND', '0.9500', ['waste_pct' => 3]),
                'MAD' => $mk('MATERIAL', 'TABLA-PINO', 'TABLA DE PINO 1" X 12" PARA ENCOFRADO', 'M2', '9.0000', ['waste_pct' => 10]),
                'CLA' => $mk('MATERIAL', 'CLAVOS', 'CLAVOS DE 2 1/2" A 3"', 'KG', '2.5000'),
                'MEZ' => $mk('EQUIPMENT', 'MEZCL-1S', 'MEZCLADORA DE CONCRETO 1 SACO', 'UND', '2500.0000', ['depreciation' => '0.0015']),
                'VIB' => $mk('EQUIPMENT', 'VIBRADOR', 'VIBRADOR DE CONCRETO A GASOLINA', 'UND', '900.0000', ['depreciation' => '0.0020']),
                'CAM' => $mk('EQUIPMENT', 'VOLTEO-8', 'CAMIÓN VOLTEO 8 M3', 'UND', '60000.0000', ['depreciation' => '0.0012']),
                'HER' => $mk('EQUIPMENT', 'HERR-MEN', 'HERRAMIENTAS MENORES (JUEGO)', 'UND', '150.0000', ['depreciation' => '0.0100']),
                'MAE' => $mk('LABOR', 'MAESTRO', 'MAESTRO DE OBRA DE 1RA', 'DIA', '25.0000'),
                'ALB' => $mk('LABOR', 'ALBANIL', 'ALBAÑIL DE 1RA', 'DIA', '18.0000'),
                'AYU' => $mk('LABOR', 'AYUDANTE', 'AYUDANTE', 'DIA', '14.0000'),
                'OBR' => $mk('LABOR', 'OBRERO', 'OBRERO DE 1RA', 'DIA', '12.0000'),
            ];
            $tpl = function ($code, $covenin, $desc, $unit, $yield, $lines) use ($book, $i) {
                $t = ItemTemplate::create(['price_book_id' => $book->id, 'code' => $code, 'covenin_code' => $covenin, 'description' => $desc, 'unit_code' => $unit, 'yield' => $yield]);
                $n = 0;
                foreach ($lines as [$k, $qty]) {
                    ItemTemplateInput::create(['item_template_id' => $t->id, 'input_id' => $i[$k]->id, 'quantity' => $qty, 'order_list' => ++$n]);
                }
            };
            $tpl('REPLANTEO', 'E.111.000.001', 'REPLANTEO Y NIVELACIÓN DE LA OBRA.', 'M2', '200',
                [['HER', 1], ['MAE', 0.25], ['AYU', 1], ['OBR', 1]]);
            $tpl('EXC-MANO', 'E.211.000.001', 'EXCAVACIÓN EN TIERRA A MANO PARA FUNDACIONES Y ZANJAS, HASTA 1,5 M DE PROFUNDIDAD.', 'M3', '4',
                [['HER', 1], ['MAE', 0.2], ['OBR', 3]]);
            $tpl('BASE-PIEDRA', 'E.311.000.001', 'BASE DE PIEDRA PICADA PARA FUNDACIONES, COMPACTADA.', 'M3', '6',
                [['PIE', 1.25], ['AGU', 0.05], ['HER', 1], ['MAE', 0.2], ['OBR', 3]]);
            $tpl('CONC-180', 'E.351.110.100', "CONCRETO DE f'c 180 KGF/CM2 A LOS 28 DÍAS PARA FUNDACIONES, INCLUYE MEZCLADO, TRANSPORTE Y COLOCACIÓN.", 'M3', '8',
                [['CEM', 7.5], ['ARE', 0.6], ['PIE', 0.8], ['AGU', 0.2], ['MEZ', 1], ['VIB', 1], ['HER', 1], ['MAE', 0.5], ['ALB', 2], ['AYU', 2], ['OBR', 4]]);
            $tpl('CONC-210', 'E.351.110.120', "CONCRETO DE f'c 210 KGF/CM2 A LOS 28 DÍAS PARA LOSAS, INCLUYE MEZCLADO, TRANSPORTE Y COLOCACIÓN.", 'M3', '6',
                [['CEM', 8.5], ['ARE', 0.55], ['PIE', 0.8], ['AGU', 0.2], ['MEZ', 1], ['VIB', 1], ['HER', 1], ['MAE', 0.5], ['ALB', 2], ['AYU', 2], ['OBR', 4]]);
            $tpl('ACERO', 'E.361.000.001', 'SUMINISTRO, PREPARACIÓN Y COLOCACIÓN DE ACERO DE REFUERZO FY 4200 KGF/CM2.', 'KG', '250',
                [['ACE', 1], ['ALA', 0.02], ['HER', 1], ['MAE', 0.25], ['ALB', 2], ['AYU', 2]]);
            $tpl('ENCOFRADO', 'E.341.000.001', 'ENCOFRADO DE MADERA PARA VIGAS Y COLUMNAS, ACABADO CORRIENTE.', 'M2', '12',
                [['MAD', 0.3], ['CLA', 0.15], ['HER', 1], ['MAE', 0.25], ['ALB', 2], ['AYU', 2]]);
            $tpl('PARED-BC15', 'E.411.121.015', 'PARED DE BLOQUES DE CEMENTO DE 15 CM DE ESPESOR, ACABADO CORRIENTE.', 'M2', '20',
                [['BLC', 12.5], ['CEM', 0.3], ['ARE', 0.025], ['AGU', 0.01], ['HER', 1], ['MAE', 0.2], ['ALB', 2], ['AYU', 2]]);
            $tpl('DEMOL-PARED', 'E.051.000.001', 'DEMOLICIÓN DE PAREDES DE BLOQUES, INCLUYE APILAMIENTO DEL MATERIAL.', 'M2', '25',
                [['HER', 1], ['MAE', 0.2], ['OBR', 4]]);
            $tpl('BOTE', 'E.061.000.001', 'CARGA Y BOTE DE ESCOMBROS EN CAMIÓN HASTA 10 KM.', 'M3', '40',
                [['CAM', 1], ['HER', 1], ['OBR', 3]]);
            $tpl('PARED-B15', 'E.411.111.015', 'PARED DE BLOQUES DE ARCILLA DE 15 CM DE ESPESOR, ACABADO CORRIENTE.', 'M2', '15',
                [['BLO', 12.5], ['CEM', 0.25], ['ARE', 0.02], ['AGU', 0.01], ['HER', 1], ['MAE', 0.2], ['ALB', 2], ['AYU', 2]]);
        });
    }
}
