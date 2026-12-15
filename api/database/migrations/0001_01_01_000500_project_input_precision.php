<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 5: los precios de los insumos de la obra admiten 6 decimales. Redondearlos antes del análisis mueve
 * un céntimo algunas partidas (1,70496 → 1,7050 → 1,71 en lugar de 1,70).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE project_inputs ALTER COLUMN price TYPE numeric(22,6)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE project_inputs ALTER COLUMN price TYPE numeric(20,4)');
    }
};
