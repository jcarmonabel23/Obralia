<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6: cronograma.
 *
 * Las fechas NO se guardan: ScheduleService las calcula al consultar, a partir de las cantidades y rendimientos
 * del presupuesto. Aquí solo queda lo que decide el planificador.
 *
 * projects.work_week / holidays  calendario laboral de la obra (el inicio es projects.start_date).
 * schedule_tasks                 ajustes de una partida: cuadrillas, duración fija, "no empezar antes de".
 * schedule_dependencies          precedencias entre partidas de la misma obra.
 * schedule_baselines             fotos inmutables del programa, para comparar.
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

        Schema::table('projects', function (Blueprint $t) {
            $t->jsonb('work_week')->default('[1,2,3,4,5]');
            $t->jsonb('holidays')->default('[]');
        });

        Schema::create('schedule_tasks', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('budget_item_id');
            $t->decimal('crews', 8, 2)->default(1);
            $t->unsignedInteger('duration_days')->nullable();
            $t->date('min_start')->nullable();
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['project_id', 'budget_item_id']);
            $t->foreign(['project_id', 'budget_item_id'])->references(['project_id', 'id'])->on('budget_items')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE schedule_tasks ADD CONSTRAINT schedule_tasks_values_ck CHECK (crews > 0 AND (duration_days IS NULL OR duration_days >= 0))');

        Schema::create('schedule_dependencies', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('predecessor_id');
            $t->uuid('successor_id');
            $t->string('dep_type', 2)->default('FS');
            $t->decimal('pct', 5, 2)->default(100);
            $t->integer('lag_days')->default(0);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['successor_id', 'predecessor_id']);
            $t->index('predecessor_id');
            $t->index('project_id');
            // Con project_id en la FK, una precedencia nunca cruza obras.
            $t->foreign(['project_id', 'predecessor_id'])->references(['project_id', 'id'])->on('budget_items')->cascadeOnDelete();
            $t->foreign(['project_id', 'successor_id'])->references(['project_id', 'id'])->on('budget_items')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE schedule_dependencies ADD CONSTRAINT schedule_dependencies_ck CHECK (dep_type IN ('FS','SS') AND pct > 0 AND pct <= 100 AND predecessor_id <> successor_id)");

        Schema::create('schedule_baselines', function (Blueprint $t) use ($company) {
            $company($t);
            $t->string('name', 100);
            $t->date('start_date');
            $t->date('finish_date');
            $t->decimal('total', 22, 4);
            $t->string('currency_code', 3);
            $t->boolean('is_active')->default(true);
            $t->jsonb('data');
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['project_id', 'name']);
        });
        DB::statement('CREATE UNIQUE INDEX schedule_baselines_active_uq ON schedule_baselines (project_id) WHERE is_active');

        foreach (['schedule_tasks', 'schedule_dependencies', 'schedule_baselines'] as $tbl) {
            Pg::businessTable($tbl);
        }

        Pg::comment('schedule_tasks', 'Ajustes de programación de una partida. Sin fila: una cuadrilla y duración calculada.', [
            'crews' => 'Cuadrillas simultáneas: duración = cantidad ÷ (rendimiento × cuadrillas)',
            'duration_days' => 'Duración fija en días laborables; sustituye a la calculada. 0 = hito',
            'min_start' => 'La partida no empieza antes de esta fecha',
        ]);
        Pg::comment('schedule_dependencies', 'Precedencias entre partidas.', [
            'dep_type' => 'FS: fin-comienzo. SS: comienzo-comienzo',
            'pct' => 'FS: % de la predecesora que debe estar ejecutado para empezar (100 = terminada)',
            'lag_days' => 'Desfase en días laborables; negativo = adelanto',
        ]);
        Pg::comment('schedule_baselines', 'Líneas base: copia inmutable de fechas y montos del programa.', [
            'data' => '{work_week, holidays, tasks: [{id, number, description, start, finish, s, d, total}]}; s y d en días laborables',
            'is_active' => 'Línea base con la que se compara (una por obra)',
        ]);
        DB::unprepared("COMMENT ON COLUMN projects.work_week IS 'Días laborables: 1 = lunes … 7 = domingo';
            COMMENT ON COLUMN projects.holidays IS 'Fechas no laborables de la obra (AAAA-MM-DD)';");

        DB::table('catalogs_modules')->where('code', 'SCHEDULE')->where('offline_message', 'like', 'Disponible en la fase%')
            ->update(['is_offline' => false, 'offline_message' => null]);
    }

    public function down(): void
    {
        foreach (['schedule_baselines', 'schedule_dependencies', 'schedule_tasks'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['work_week', 'holidays']));
    }
};
