<?php

use App\Support\Context\DbContext;
use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Antes de producción (15/12/2026):
 * - El código de verificación al ingresar se puede desactivar por usuario.
 * - Logo de la empresa (tabla aparte para no cargarlo en cada consulta) y opción de mostrarlo en los reportes.
 * - Firmas fijas: elaborado, revisado y aprobado por (nombre y CIV).
 * - Solo la tasa BCV: se retira la paralela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('otp_enabled')->default(true);
        });
        Schema::table('companies', function (Blueprint $t) {
            $t->boolean('show_logo')->default(false);
        });
        Schema::create('company_logos', function (Blueprint $t) {
            $t->uuid('company_id')->primary()->default(DB::raw('fn_current_company()'));
            $t->string('mime', 30);
            $t->text('data');                       // PNG re-codificado, en base64
            $t->timestampsTz();
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });
        Pg::businessTable('company_logos', false);
        Pg::comment('company_logos', 'Logo de la empresa para los reportes (PNG re-codificado en el servidor, en base64).');
        DB::statement("COMMENT ON COLUMN users.otp_enabled IS 'Pedir código de verificación por correo al ingresar'");
        DB::statement("COMMENT ON COLUMN companies.show_logo IS 'Imprimir el logo en los reportes'");

        // Tasa paralela: se elimina y todo queda en BCV.
        DB::table('exchange_rates')->where('rate_type', 'PARALLEL')->delete();
        DB::statement('ALTER TABLE exchange_rates DROP CONSTRAINT exchange_rates_type_ck');
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_type_ck CHECK (rate_type = 'BCV')");

        foreach (DB::table('companies')->pluck('id') as $cid) {
            DbContext::forCompany($cid, function () {
                foreach (['projects', 'valuations', 'closings'] as $tbl) {
                    DB::table($tbl)->where('rate_type', 'PARALLEL')->update(['rate_type' => 'BCV']);
                }
                DB::table('parameters')->where('key', 'currency.rate_type_default')->delete();

                DB::table('signatures')->where('position', '>', 3)->delete();
                foreach ([1 => 'Elaborado por', 2 => 'Revisado por', 3 => 'Aprobado por'] as $pos => $title) {
                    $n = DB::table('signatures')->where('position', $pos)->update(['title' => $title]);
                    if (! $n) {
                        DB::table('signatures')->insert(['position' => $pos, 'title' => $title, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            });
        }
        DB::statement("ALTER TABLE projects DROP CONSTRAINT projects_rate_type_ck");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_rate_type_ck CHECK (rate_type = 'BCV')");
        DB::statement('ALTER TABLE signatures ADD CONSTRAINT signatures_position_ck CHECK (position BETWEEN 1 AND 3)');
        Pg::comment('signatures', 'Firmas de los reportes: 1 elaborado, 2 revisado y 3 aprobado por (nombre y CIV).');
        Pg::comment('exchange_rates', 'Tasas oficiales BCV (bolívares por 1 US$). Una aprobada por fecha.');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE signatures DROP CONSTRAINT IF EXISTS signatures_position_ck');
        DB::statement('ALTER TABLE projects DROP CONSTRAINT projects_rate_type_ck');
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_rate_type_ck CHECK (rate_type IN ('BCV','PARALLEL'))");
        DB::statement('ALTER TABLE exchange_rates DROP CONSTRAINT exchange_rates_type_ck');
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_type_ck CHECK (rate_type IN ('BCV','PARALLEL'))");
        Schema::dropIfExists('company_logos');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('show_logo'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('otp_enabled'));
    }
};
