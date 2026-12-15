<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 8: aumentos, disminuciones y obras extras.
 *
 * El presupuesto protegido queda como el contrato original y no se toca. Las modificaciones van en actas:
 *
 * change_orders        actas de modificación: borrador → enviada → aprobada (aprueba otra persona). Una abierta por obra.
 * change_order_lines   variación de cantidad de cada partida: aumento (+), disminución (−) u obra extra (+).
 * budget_items         las obras extras son partidas con origin = 'EXTRA' y su acta en change_order_id; su cantidad en el
 *                      presupuesto es 0 (lo contratado sale de las actas aprobadas), así que no alteran el original.
 *
 * Cantidad contratada de una partida = cantidad del presupuesto original + Σ variaciones de las actas aprobadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_orders', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('title', 200);
            $t->date('order_date');
            $t->text('reason')->nullable();
            $t->string('status', 10)->default('DRAFT');
            $t->decimal('increases', 22, 4)->default(0);
            $t->decimal('decreases', 22, 4)->default(0);
            $t->decimal('extras', 22, 4)->default(0);
            $t->decimal('net', 22, 4)->default(0);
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
        });
        DB::statement("ALTER TABLE change_orders ADD CONSTRAINT change_orders_ck CHECK (status IN ('DRAFT','SUBMITTED','APPROVED') AND number > 0)");
        DB::statement("CREATE UNIQUE INDEX change_orders_open_uq ON change_orders (project_id) WHERE status <> 'APPROVED'");

        Schema::table('budget_items', fn (Blueprint $t) => $t->uuid('change_order_id')->nullable());
        DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_change_order_fk FOREIGN KEY (project_id, change_order_id) REFERENCES change_orders (project_id, id)');
        DB::statement("ALTER TABLE budget_items ADD CONSTRAINT budget_items_extra_ck CHECK ((origin = 'EXTRA') = (change_order_id IS NOT NULL) AND (origin <> 'EXTRA' OR (row_type = 'ITEM' AND quantity = 0)))");

        Schema::create('change_order_lines', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->uuid('change_order_id');
            $t->uuid('budget_item_id');
            $t->string('kind', 10);
            $t->decimal('quantity', 20, 4);
            $t->decimal('unit_price', 20, 4)->default(0);
            $t->decimal('amount', 22, 4)->default(0);
            $t->timestampsTz();
            $t->unique(['change_order_id', 'budget_item_id']);
            $t->index(['project_id', 'budget_item_id']);
            $t->foreign(['project_id', 'change_order_id'])->references(['project_id', 'id'])->on('change_orders')->cascadeOnDelete();
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items');
        });
        DB::statement("ALTER TABLE change_order_lines ADD CONSTRAINT change_order_lines_ck CHECK (
            (kind = 'DECREASE' AND quantity < 0) OR (kind IN ('INCREASE','EXTRA') AND quantity > 0))");

        Pg::businessTable('change_orders');
        Pg::companyIsolation('change_order_lines');
        Pg::touch('change_order_lines');

        Pg::comment('change_orders', 'Actas de modificación de obra: aumentos, disminuciones y obras extras. Aprobada = cantidades y precios congelados.', [
            'number' => 'Número correlativo dentro de la obra', 'reason' => 'Justificación de la modificación',
            'increases' => 'Monto de los aumentos, sin IVA', 'decreases' => 'Monto de las disminuciones (negativo), sin IVA',
            'extras' => 'Monto de las obras extras, sin IVA', 'net' => 'Aumentos + disminuciones + extras',
            'return_reason' => 'Motivo con que se devolvió a borrador',
        ]);
        Pg::comment('change_order_lines', 'Variación de cantidad de una partida en un acta.', [
            'kind' => 'INCREASE: aumento de una partida contratada. DECREASE: disminución. EXTRA: obra extra nueva',
            'quantity' => 'Variación con signo (negativa en disminuciones)', 'unit_price' => 'Precio de la partida al aprobar',
            'amount' => 'Cantidad × precio, a 2 decimales (con signo)',
        ]);
        DB::unprepared("COMMENT ON COLUMN budget_items.change_order_id IS 'Acta que creó la obra extra (solo origin = EXTRA)'");
    }

    public function down(): void
    {
        Schema::dropIfExists('change_order_lines');
        DB::statement('ALTER TABLE budget_items DROP CONSTRAINT IF EXISTS budget_items_extra_ck');
        DB::statement('ALTER TABLE budget_items DROP CONSTRAINT IF EXISTS budget_items_change_order_fk');
        Schema::table('budget_items', fn (Blueprint $t) => $t->dropColumn('change_order_id'));
        Schema::dropIfExists('change_orders');
    }
};
