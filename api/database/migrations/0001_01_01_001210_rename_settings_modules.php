<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Las firmas pasan a "Datos de la empresa": se ajustan los nombres de menú, solo si siguen con el nombre original. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('catalogs_modules')->where('code', 'SET_PARAMETERS')->where('name', 'Parámetros, bonos y firmas')->update(['name' => 'Parámetros y bonos']);
        DB::table('catalogs_modules')->where('code', 'SET_COMPANY')->where('name', 'Empresa')->update(['name' => 'Empresa, logo y firmas']);
    }

    public function down(): void
    {
        DB::table('catalogs_modules')->where('code', 'SET_PARAMETERS')->where('name', 'Parámetros y bonos')->update(['name' => 'Parámetros, bonos y firmas']);
        DB::table('catalogs_modules')->where('code', 'SET_COMPANY')->where('name', 'Empresa, logo y firmas')->update(['name' => 'Empresa']);
    }
};
