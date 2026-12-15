<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 10: cierre de obra.
 *
 * closings   uno por obra: borrador → enviado → aprobado (aprueba otra persona). Para enviarlo no puede haber valuaciones,
 *            actas ni reconsideraciones abiertas. Al aprobarlo se congelan el cuadro de cierre, la liquidación y la tasa,
 *            la obra pasa a TERMINADA y ya no admite valuaciones, mediciones, actas ni reconsideraciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closings', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $t->uuid('project_id');
            $t->foreign(['company_id', 'project_id'])->references(['company_id', 'id'])->on('projects')->cascadeOnDelete();
            $t->date('closing_date');
            $t->date('completion_date');
            $t->date('acceptance_date')->nullable();
            $t->text('observations')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 10)->default('DRAFT');
            $t->string('rate_type', 10)->default('BCV');
            $t->decimal('rate', 20, 8)->nullable();
            $t->date('rate_date')->nullable();
            $t->jsonb('snapshot')->nullable();
            $t->uuid('submitted_by')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->uuid('approved_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->text('return_reason')->nullable();
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique('project_id');
        });
        DB::statement("ALTER TABLE closings ADD CONSTRAINT closings_ck CHECK (status IN ('DRAFT','SUBMITTED','APPROVED')
            AND (acceptance_date IS NULL OR acceptance_date >= completion_date) AND (status <> 'APPROVED' OR snapshot IS NOT NULL))");
        Pg::businessTable('closings');
        Pg::comment('closings', 'Cierre de obra: cuadro de cierre, liquidación y acta de terminación. Uno por obra.', [
            'closing_date' => 'Fecha del acta de cierre', 'completion_date' => 'Fecha de terminación de la obra',
            'acceptance_date' => 'Fecha de recepción provisional', 'observations' => 'Observaciones del acta (pendientes, garantías…)',
            'rate' => 'Tasa (Bs. por US$) congelada al aprobar', 'snapshot' => 'Cuadro de cierre y liquidación congelados al aprobar',
        ]);

        DB::table('catalogs_modules')->where('code', 'CLOSING')->where('offline_message', 'like', 'Disponible en la fase%')
            ->update(['is_offline' => false, 'offline_message' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('closings');
    }
};
