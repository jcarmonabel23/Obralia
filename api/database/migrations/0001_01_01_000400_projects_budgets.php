<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: obras y presupuestos.
 *
 * projects             obra/contrato con los parámetros, la moneda y la tasa CONGELADOS para su presupuesto.
 * project_users        a quién se asignó la obra (quien solo tiene "view" ve únicamente sus obras).
 * project_inputs       insumos propios de la obra: un precio por insumo, compartido por todas sus partidas.
 * budget_items         renglones del presupuesto: capítulos (CHAPTER) y partidas (ITEM).
 * budget_item_inputs   APU de cada partida: qué insumos de la obra usa y en qué cantidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        $company = function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        };
        $audit = function (Blueprint $t) {
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        };

        Schema::create('projects', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->string('code', 30);
            $t->string('name', 300);
            $t->text('description')->nullable();
            $t->string('status', 15)->default('BUDGET');
            // Contrato
            $t->string('contract_number', 60)->nullable();
            $t->string('client_name', 200)->nullable();
            $t->string('client_rif', 20)->nullable();
            $t->string('location', 300)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('state', 100)->nullable();
            $t->date('start_date')->nullable();
            $t->unsignedInteger('duration_days')->nullable();
            // Presupuesto
            $t->string('budget_title', 200)->nullable();
            $t->date('budget_date');
            $t->uuid('price_book_id')->nullable();
            $t->string('currency_code', 3);
            $t->string('rate_type', 10)->default('BCV');
            $t->decimal('budget_rate', 20, 8)->nullable();
            $t->date('budget_rate_date')->nullable();
            $t->decimal('social_benefits_pct', 12, 6);
            $t->decimal('admin_pct', 12, 6);
            $t->decimal('utility_pct', 12, 6);
            $t->decimal('financing_pct', 12, 6)->default(0);
            $t->decimal('vat_pct', 9, 4);
            $t->string('vat_application', 10)->default('TOTAL');
            $t->decimal('hours_per_day', 6, 2)->default(8);
            $t->boolean('round_intermediate')->default(true);
            $t->unsignedSmallInteger('unit_price_decimals')->default(2);
            $t->jsonb('bonuses')->default('[]');
            $t->boolean('is_protected')->default(false);
            $t->timestampTz('protected_at')->nullable();
            $t->uuid('protected_by')->nullable();
            // Totales calculados por BudgetService
            $t->decimal('subtotal', 22, 4)->default(0);
            $t->decimal('vat_amount', 22, 4)->default(0);
            $t->decimal('total', 22, 4)->default(0);
            $t->text('notes')->nullable();
            $t->jsonb('metadata')->default('{}');
            $audit($t);
            $t->unique(['company_id', 'code']);
            $t->unique(['company_id', 'id']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_book_fk FOREIGN KEY (company_id, price_book_id) REFERENCES price_books (company_id, id) ON DELETE SET NULL (price_book_id)');
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_ck CHECK (status IN ('BUDGET','IN_PROGRESS','SUSPENDED','FINISHED','CANCELLED'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_rate_type_ck CHECK (rate_type IN ('BCV','PARALLEL'))");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_vat_ck CHECK (vat_application IN ('TOTAL','UTILITY'))");

        Schema::create('project_users', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('project_id');
            $t->uuid('user_id');
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->unique(['project_id', 'user_id']);
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->index('user_id');
        });

        Schema::create('project_inputs', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->uuid('project_id');
            $t->uuid('source_input_id')->nullable(); // insumo de la base de precios de donde se copió (informativo)
            $t->string('input_type', 10);
            $t->string('code', 30);
            $t->string('description', 500);
            $t->string('unit_code', 20)->nullable();
            $t->uuid('family_id')->nullable();
            $t->decimal('price', 20, 4)->default(0);
            $t->string('currency_code', 3);
            $t->decimal('waste_pct', 9, 4)->default(0);
            $t->decimal('depreciation', 12, 6)->default(0);
            $audit($t);
            $t->unique(['project_id', 'input_type', 'code']);
            $t->unique(['project_id', 'id']);
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
            $t->foreign('currency_code')->references('code')->on('currencies');
        });
        DB::statement('ALTER TABLE project_inputs ADD CONSTRAINT project_inputs_family_fk FOREIGN KEY (company_id, family_id) REFERENCES input_families (company_id, id) ON DELETE SET NULL (family_id)');
        DB::statement("ALTER TABLE project_inputs ADD CONSTRAINT project_inputs_type_ck CHECK (input_type IN ('MATERIAL','EQUIPMENT','LABOR'))");
        DB::statement('ALTER TABLE project_inputs ADD CONSTRAINT project_inputs_price_ck CHECK (price >= 0)');

        Schema::create('budget_items', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->uuid('project_id');
            $t->string('row_type', 10)->default('ITEM');      // CHAPTER | ITEM
            $t->string('origin', 12)->default('ORIGINAL');    // ORIGINAL | EXTRA | ADDITIONAL (fase 8)
            $t->unsignedInteger('position');                    // número de renglón; admite saltos
            $t->string('alt_number', 20)->nullable();
            $t->string('code', 30)->nullable();
            $t->string('covenin_code', 30)->nullable();
            $t->text('description');
            $t->string('unit_code', 20)->nullable();
            $t->decimal('quantity', 20, 4)->default(0);
            $t->decimal('yield', 16, 6)->default(1);
            $t->decimal('assumed_price', 20, 4)->nullable();
            $t->decimal('social_benefits_pct', 12, 6)->nullable(); // nulos = los de la obra
            $t->decimal('admin_pct', 12, 6)->nullable();
            $t->decimal('utility_pct', 12, 6)->nullable();
            $t->decimal('financing_pct', 12, 6)->nullable();
            // Calculados por BudgetService
            $t->decimal('materials_unit', 20, 4)->default(0);
            $t->decimal('equipment_unit', 20, 4)->default(0);
            $t->decimal('labor_unit', 20, 4)->default(0);
            $t->decimal('direct_cost', 20, 4)->default(0);
            $t->decimal('utility_unit', 20, 4)->default(0);
            $t->decimal('calculated_price', 20, 4)->default(0);
            $t->decimal('unit_price', 20, 4)->default(0);
            $t->decimal('total', 22, 4)->default(0);
            $t->uuid('source_template_id')->nullable();
            $t->text('notes')->nullable();
            $audit($t);
            $t->unique(['project_id', 'id']);
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
        });
        // Diferible: renumerar/insertar espacios mueve muchas filas en una sola sentencia.
        DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_position_uq UNIQUE (project_id, position) DEFERRABLE INITIALLY IMMEDIATE');
        DB::statement("ALTER TABLE budget_items ADD CONSTRAINT budget_items_type_ck CHECK (row_type IN ('CHAPTER','ITEM'))");
        DB::statement("ALTER TABLE budget_items ADD CONSTRAINT budget_items_origin_ck CHECK (origin IN ('ORIGINAL','EXTRA','ADDITIONAL'))");
        DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_values_ck CHECK (quantity >= 0 AND yield > 0 AND (assumed_price IS NULL OR assumed_price >= 0))');

        Schema::create('budget_item_inputs', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('project_id');
            $t->uuid('budget_item_id');
            $t->uuid('project_input_id');
            $t->decimal('quantity', 20, 6);
            $t->decimal('waste_pct', 9, 4)->nullable();
            $t->decimal('depreciation', 12, 6)->nullable();
            $t->unsignedInteger('order_list')->default(0);
            $t->timestampsTz();
            $t->unique(['budget_item_id', 'project_input_id']);
            // Las FK incluyen project_id: un APU solo puede usar insumos de su propia obra.
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items')->cascadeOnDelete();
            $t->foreign(['project_id', 'project_input_id'])->references(['project_id', 'id'])->on('project_inputs')->restrictOnDelete();
            $t->index('project_input_id');
            $t->index('project_id');
        });

        foreach (['projects', 'project_users', 'project_inputs', 'budget_items'] as $tbl) {
            Pg::businessTable($tbl);
        }
        Pg::companyIsolation('budget_item_inputs');
        Pg::touch('budget_item_inputs');

        Pg::comment('projects', 'Obras/contratos con los parámetros de su presupuesto.', [
            'budget_rate' => 'Bs. por US$ congelada para el presupuesto; se toma de las tasas aprobadas',
            'bonuses' => 'Copia de los bonos de la empresa al crear la obra: [{name, amount, currency, salary_limit}]',
            'is_protected' => 'Presupuesto protegido: no admite cambios hasta desprotegerlo',
            'vat_application' => 'TOTAL: IVA sobre el presupuesto. UTILITY: solo sobre la utilidad',
        ]);
        Pg::comment('project_users', 'Usuarios asignados a la obra (alcance de quien solo tiene permiso "view").');
        Pg::comment('project_inputs', 'Insumos de la obra con su propio precio, independientes de la base de precios.');
        Pg::comment('budget_items', 'Capítulos y partidas del presupuesto. Una partida pertenece al último capítulo que la precede.', [
            'assumed_price' => 'Precio unitario asumido: si tiene valor sustituye al calculado por el APU',
            'calculated_price' => 'Precio unitario que resulta del APU', 'unit_price' => 'Precio unitario vigente (asumido o calculado)',
        ]);
        Pg::comment('budget_item_inputs', 'Análisis de precio unitario de cada partida del presupuesto.');

        // El módulo se anunció en fases anteriores como "próximamente".
        DB::table('catalogs_modules')->where('code', 'PROJECTS')->where('offline_message', 'like', 'Disponible en la fase%')
            ->update(['is_offline' => false, 'offline_message' => null]);
    }

    public function down(): void
    {
        foreach (['budget_item_inputs', 'budget_items', 'project_inputs', 'project_users', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
