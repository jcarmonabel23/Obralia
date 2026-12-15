<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7: mediciones y valuaciones.
 *
 * projects.advance_pct / deductions   condiciones de pago: % de anticipo que se amortiza en cada valuación y
 *                                     retenciones que se copian a cada valuación nueva.
 * measurements                        cómputos métricos por partida (largo × ancho × alto × veces); aprobados,
 *                                     sirven para cargar las cantidades de una valuación.
 * advances                            anticipos recibidos.
 * valuations                          valuaciones: borrador → enviada → aprobada. Al aprobar se congelan los montos
 *                                     y la tasa de cambio; nunca se recalculan con la tasa de hoy.
 * valuation_items / _deductions       cantidades del período y retenciones de cada valuación.
 */
return new class extends Migration
{
    public function up(): void
    {
        $company = function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
        };
        $audit = function (Blueprint $t) {
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        };

        Schema::table('projects', function (Blueprint $t) {
            $t->decimal('advance_pct', 9, 4)->default(0);
            $t->jsonb('deductions')->default('[]');
        });
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_advance_pct_ck CHECK (advance_pct >= 0 AND advance_pct <= 100)');

        Schema::create('valuations', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->unsignedInteger('number');
            $t->string('label', 40)->nullable();
            $t->date('period_start');
            $t->date('period_end');
            $t->date('valuation_date');
            $t->boolean('is_final')->default(false);
            $t->string('status', 10)->default('DRAFT');
            $t->string('currency_code', 3);
            $t->decimal('vat_pct', 9, 4)->default(0);
            $t->decimal('advance_pct', 9, 4)->default(0);
            $t->decimal('gross', 22, 4)->default(0);
            $t->decimal('amortization', 22, 4)->default(0);
            $t->decimal('net', 22, 4)->default(0);
            $t->decimal('vat', 22, 4)->default(0);
            $t->decimal('deductions', 22, 4)->default(0);
            $t->decimal('payable', 22, 4)->default(0);
            $t->string('rate_type', 10)->default('BCV');
            $t->decimal('rate', 20, 8)->nullable();
            $t->date('rate_date')->nullable();
            $t->uuid('submitted_by')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->uuid('approved_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->text('return_reason')->nullable();
            $t->text('notes')->nullable();
            $audit($t);
            $t->unique(['project_id', 'number']);
            $t->unique(['project_id', 'id']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });
        DB::statement("ALTER TABLE valuations ADD CONSTRAINT valuations_ck CHECK (status IN ('DRAFT','SUBMITTED','APPROVED') AND period_end >= period_start AND number > 0)");
        // Una sola valuación abierta (borrador o enviada) por obra: las cantidades anteriores son siempre las aprobadas.
        DB::statement("CREATE UNIQUE INDEX valuations_open_uq ON valuations (project_id) WHERE status <> 'APPROVED'");

        Schema::create('valuation_items', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('valuation_id');
            $t->uuid('budget_item_id');
            $t->decimal('quantity', 20, 4);
            $t->decimal('unit_price', 20, 4);
            $t->decimal('amount', 22, 4);
            $t->timestampsTz();
            $t->unique(['valuation_id', 'budget_item_id']);
            $t->index(['project_id', 'budget_item_id']);
            $t->foreign(['project_id', 'valuation_id'])->references(['project_id', 'id'])->on('valuations')->cascadeOnDelete();
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items');
        });

        Schema::create('valuation_deductions', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('valuation_id');
            $t->string('name', 120);
            $t->string('base', 5);
            $t->decimal('pct', 9, 4);
            $t->decimal('amount', 22, 4)->default(0);
            $t->unsignedSmallInteger('order_list')->default(0);
            $t->timestampsTz();
            $t->foreign(['project_id', 'valuation_id'])->references(['project_id', 'id'])->on('valuations')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE valuation_deductions ADD CONSTRAINT valuation_deductions_ck CHECK (base IN ('GROSS','NET','VAT') AND pct >= 0 AND pct <= 100)");

        Schema::create('measurements', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->uuid('budget_item_id');
            $t->date('measured_on');
            $t->string('description', 300)->nullable();
            $t->decimal('length', 14, 4)->nullable();
            $t->decimal('width', 14, 4)->nullable();
            $t->decimal('height', 14, 4)->nullable();
            $t->decimal('times', 12, 4)->default(1);
            $t->decimal('quantity', 20, 4);
            $t->string('status', 10)->default('DRAFT');
            $t->uuid('approved_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->uuid('valuation_id')->nullable();
            $audit($t);
            $t->index(['project_id', 'budget_item_id']);
            $t->index('valuation_id');
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE measurements ADD CONSTRAINT measurements_valuation_fk FOREIGN KEY (project_id, valuation_id) REFERENCES valuations (project_id, id) ON DELETE SET NULL (valuation_id)');
        DB::statement("ALTER TABLE measurements ADD CONSTRAINT measurements_ck CHECK (status IN ('DRAFT','APPROVED') AND (valuation_id IS NULL OR status = 'APPROVED'))");

        Schema::create('advances', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->date('received_on');
            $t->string('reference', 60)->nullable();
            $t->decimal('amount', 22, 4);
            $t->text('notes')->nullable();
            $audit($t);
            $t->index('project_id');
        });
        DB::statement('ALTER TABLE advances ADD CONSTRAINT advances_amount_ck CHECK (amount > 0)');

        foreach (['valuations', 'measurements', 'advances'] as $tbl) {
            Pg::businessTable($tbl);
        }
        // Renglones de un documento que ya se audita en su cabecera.
        foreach (['valuation_items', 'valuation_deductions'] as $tbl) {
            Pg::companyIsolation($tbl);
            Pg::touch($tbl);
        }

        Pg::comment('valuations', 'Valuaciones de obra. Aprobada = montos y tasa congelados.', [
            'number' => 'Número correlativo dentro de la obra', 'label' => 'Texto alterno para imprimir, p. ej. "Val. Última"',
            'is_final' => 'Valuación final: amortiza todo el saldo del anticipo',
            'gross' => 'Monto valuado sin IVA', 'amortization' => 'Amortización del anticipo', 'net' => 'Monto valuado menos amortización',
            'vat' => 'IVA sobre el neto (o sobre su utilidad, según la obra)', 'deductions' => 'Suma de retenciones', 'payable' => 'Neto + IVA − retenciones',
            'rate' => 'Tasa (Bs. por US$) congelada al aprobar, del tipo de la obra a la fecha de la valuación',
            'return_reason' => 'Motivo con que se devolvió a borrador',
        ]);
        Pg::comment('valuation_items', 'Cantidad valuada de cada partida en el período.', [
            'unit_price' => 'Precio unitario del presupuesto protegido', 'amount' => 'Cantidad × precio, a 2 decimales',
        ]);
        Pg::comment('valuation_deductions', 'Retenciones de la carátula de una valuación.', [
            'base' => 'GROSS: monto valuado. NET: neto después de amortizar. VAT: IVA',
        ]);
        Pg::comment('measurements', 'Mediciones (cómputos métricos) por partida.', [
            'quantity' => 'Producto de las dimensiones cargadas × veces; sin dimensiones, la cantidad escrita. Negativa para descontar',
            'valuation_id' => 'Valuación que tomó esta medición',
        ]);
        Pg::comment('advances', 'Anticipos recibidos, en la moneda del contrato y sin IVA.');
        DB::unprepared("COMMENT ON COLUMN projects.advance_pct IS 'Anticipo contractual %: se amortiza ese % de cada valuación';
            COMMENT ON COLUMN projects.deductions IS 'Retenciones que se copian a cada valuación: [{name, base GROSS|NET|VAT, pct}]';");

        DB::table('catalogs_modules')->where('code', 'VALUATIONS')->where('offline_message', 'like', 'Disponible en la fase%')
            ->update(['is_offline' => false, 'offline_message' => null]);
    }

    public function down(): void
    {
        foreach (['advances', 'measurements', 'valuation_deductions', 'valuation_items', 'valuations'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['advance_pct', 'deductions']));
    }
};
