<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 9: reconsideraciones de precios.
 *
 * Una reconsideración ajusta el precio de lo ejecutado en una valuación aprobada, por uno de tres métodos:
 *
 * POLYNOMIAL   fórmula polinómica: coeficientes de incidencia por familia de insumos (sacados de los análisis de precio
 *              de lo valuado) × (índice del mes de ejecución ÷ índice del mes del presupuesto − 1).
 * INPUTS       variación de precios de insumos: cada partida valuada se recalcula con los precios nuevos.
 * EXCHANGE     diferencial cambiario (contratos en Bs.): cada partida valuada se recalcula con la tasa nueva.
 *
 * En los tres se descuenta la parte cubierta por el anticipo (la amortizada en esa valuación), que no se reconsidera.
 * Flujo: borrador → enviada → aprobada (aprueba otra persona). Una por valuación y método.
 *
 * escalations        cabecera, parámetros (meses o tasas) y totales.
 * escalation_lines   FAMILY: coeficiente e índices por familia. INPUT: precio base y nuevo de un insumo.
 *                    ITEM: partida valuada con su precio de contrato y su precio recalculado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escalations', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->uuid('valuation_id');
            $t->string('method', 10);
            $t->date('escalation_date');
            $t->date('base_month')->nullable();
            $t->date('current_month')->nullable();
            $t->decimal('base_rate', 20, 8)->nullable();
            $t->decimal('current_rate', 20, 8)->nullable();
            $t->string('status', 10)->default('DRAFT');
            $t->decimal('valued', 22, 4)->default(0);
            $t->decimal('amortization', 22, 4)->default(0);
            $t->decimal('gross', 22, 4)->default(0);
            $t->decimal('advance_share', 22, 4)->default(0);
            $t->decimal('variation', 22, 4)->default(0);
            $t->jsonb('checks')->default('[]');
            $t->uuid('submitted_by')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->uuid('approved_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->text('return_reason')->nullable();
            $t->text('notes')->nullable();
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['project_id', 'number']);
            $t->unique(['project_id', 'id']);
            $t->unique(['valuation_id', 'method']);
            $t->foreign(['project_id', 'valuation_id'])->references(['project_id', 'id'])->on('valuations');
        });
        DB::statement("ALTER TABLE escalations ADD CONSTRAINT escalations_ck CHECK (status IN ('DRAFT','SUBMITTED','APPROVED')
            AND method IN ('POLYNOMIAL','INPUTS','EXCHANGE') AND number > 0
            AND (base_month IS NULL OR extract(day FROM base_month) = 1) AND (current_month IS NULL OR extract(day FROM current_month) = 1)
            AND (base_rate IS NULL OR base_rate > 0) AND (current_rate IS NULL OR current_rate > 0))");

        Schema::create('escalation_lines', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->uuid('escalation_id');
            $t->string('kind', 6);
            $t->unsignedInteger('position')->default(0);
            $t->uuid('family_id')->nullable();
            $t->uuid('project_input_id')->nullable();
            $t->uuid('budget_item_id')->nullable();
            $t->string('code', 40)->nullable();
            $t->text('description');
            $t->string('unit_code', 20)->nullable();
            $t->string('currency_code', 3)->nullable();
            $t->decimal('coefficient', 14, 10)->nullable();
            $t->decimal('quantity', 22, 4)->nullable();
            $t->decimal('base_value', 22, 8)->nullable();
            $t->decimal('current_value', 22, 8)->nullable();
            $t->decimal('amount', 22, 4)->default(0);
            $t->decimal('variation', 22, 4)->default(0);
            $t->timestampsTz();
            $t->index('escalation_id');
            $t->foreign(['project_id', 'escalation_id'])->references(['project_id', 'id'])->on('escalations')->cascadeOnDelete();
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items');
            $t->foreign(['project_id', 'project_input_id'])->references(['project_id', 'id'])->on('project_inputs');
        });
        DB::statement("ALTER TABLE escalation_lines ADD CONSTRAINT escalation_lines_ck CHECK (kind IN ('FAMILY','INPUT','ITEM')
            AND (kind <> 'INPUT' OR project_input_id IS NOT NULL) AND (kind <> 'ITEM' OR budget_item_id IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX escalation_lines_input_uq ON escalation_lines (escalation_id, project_input_id) WHERE kind = \'INPUT\'');

        Pg::businessTable('escalations');
        Pg::companyIsolation('escalation_lines');
        Pg::touch('escalation_lines');

        Pg::comment('escalations', 'Reconsideraciones de precios de una valuación aprobada. Aprobada = montos congelados.', [
            'method' => 'POLYNOMIAL: fórmula polinómica por índices. INPUTS: variación de precios de insumos. EXCHANGE: diferencial cambiario',
            'base_month' => 'Mes de los índices base (el del presupuesto), día 1', 'current_month' => 'Mes de los índices de ejecución, día 1',
            'base_rate' => 'Tasa del presupuesto (Bs. por US$)', 'current_rate' => 'Tasa de la ejecución (Bs. por US$)',
            'valued' => 'Monto valuado sin IVA', 'amortization' => 'Anticipo amortizado en la valuación',
            'gross' => 'Variación sobre todo lo valuado', 'advance_share' => 'Parte de la variación cubierta por el anticipo (se descuenta)',
            'variation' => 'Reconsideración a reconocer: gross − advance_share, sin IVA',
            'checks' => 'Verificaciones del último cálculo: [{code, level error|warning, message, items}]',
        ]);
        Pg::comment('escalation_lines', 'Detalle de una reconsideración.', [
            'kind' => 'FAMILY: familia con su coeficiente e índices. INPUT: insumo con precio base y nuevo. ITEM: partida valuada',
            'coefficient' => 'Incidencia de la familia en lo valuado (0 a 1)',
            'base_value' => 'Índice base, precio base del insumo o precio de contrato de la partida',
            'current_value' => 'Índice actual, precio nuevo del insumo o precio recalculado de la partida',
            'amount' => 'Parte de lo valuado a la que se aplica', 'variation' => 'Variación de la línea, sin descontar anticipo',
        ]);

        DB::table('catalogs_modules')->where('code', 'ESCALATION')->where('offline_message', 'like', 'Disponible en la fase%')
            ->update(['is_offline' => false, 'offline_message' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('escalation_lines');
        Schema::dropIfExists('escalations');
    }
};
