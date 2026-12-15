<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: base de datos de precios.
 *
 * price_books   bases de precios independientes por empresa (p. ej. "Vivienda junio 2009", "Precios 2026").
 * inputs        insumos: MATERIAL, EQUIPMENT, LABOR, cada uno con su precio y moneda de origen.
 * item_templates partidas modelo con su análisis de precio unitario (item_template_inputs).
 * input_families familias de insumos (canasta BCV) con índices mensuales (family_indexes) para reconsideraciones.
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

        Schema::create('units', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->string('code', 20);
            $t->string('name', 100);
            $t->boolean('is_active')->default(true);
            $audit($t);
            $t->unique(['company_id', 'code']);
        });

        Schema::create('input_families', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->string('input_type', 10); // MATERIAL | EQUIPMENT | LABOR
            $t->string('code', 10);
            $t->string('name', 200);
            $t->string('reference', 50)->nullable(); // BCV / PROPIO
            $t->boolean('is_active')->default(true);
            $audit($t);
            $t->unique(['company_id', 'input_type', 'code']);
            $t->unique(['company_id', 'id']);
        });

        Schema::create('family_indexes', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('family_id');
            $t->unsignedSmallInteger('year');
            $t->unsignedSmallInteger('month');
            $t->decimal('value', 20, 6);
            $t->string('source', 20)->default('MANUAL');
            $t->timestampsTz();
            $t->unique(['family_id', 'year', 'month']);
            $t->foreign(['company_id', 'family_id'])->references(['company_id', 'id'])->on('input_families')->cascadeOnDelete();
        });

        Schema::create('price_books', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->string('code', 30);
            $t->string('name', 150);
            $t->string('description', 500)->nullable();
            $t->string('currency_code', 3);
            $t->date('price_date')->nullable();
            $t->string('source', 20)->default('MANUAL');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->jsonb('metadata')->default('{}');
            $audit($t);
            $t->unique(['company_id', 'code']);
            $t->unique(['company_id', 'id']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('inputs', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->uuid('price_book_id');
            $t->string('input_type', 10); // MATERIAL | EQUIPMENT | LABOR
            $t->string('code', 30);
            $t->string('description', 500);
            $t->string('unit_code', 20)->nullable();
            $t->uuid('family_id')->nullable();
            $t->decimal('price', 20, 4)->default(0);       // material: costo; equipo: costo de adquisición/alquiler; mano de obra: salario diario
            $t->string('currency_code', 3);
            $t->decimal('waste_pct', 9, 4)->default(0);      // material: desperdicio %
            $t->decimal('depreciation', 12, 6)->default(0);  // equipo: factor de depreciación/uso por día
            $t->string('supplier', 200)->nullable();
            $t->date('price_date')->nullable();
            $t->boolean('is_imported')->default(false);
            $t->decimal('national_pct', 9, 4)->default(100);
            $t->boolean('is_active')->default(true);
            $t->jsonb('metadata')->default('{}');
            $audit($t);
            $t->unique(['price_book_id', 'input_type', 'code']);
            $t->unique(['company_id', 'id']);
            $t->foreign(['company_id', 'price_book_id'])->references(['company_id', 'id'])->on('price_books')->cascadeOnDelete();
            $t->foreign('currency_code')->references('code')->on('currencies');
            $t->index(['company_id', 'input_type']);
        });
        DB::statement('ALTER TABLE inputs ADD CONSTRAINT inputs_family_fk FOREIGN KEY (company_id, family_id) REFERENCES input_families (company_id, id) ON DELETE SET NULL (family_id)');
        DB::statement("ALTER TABLE inputs ADD CONSTRAINT inputs_type_ck CHECK (input_type IN ('MATERIAL','EQUIPMENT','LABOR'))");
        DB::statement('ALTER TABLE inputs ADD CONSTRAINT inputs_price_ck CHECK (price >= 0)');

        Schema::create('input_price_histories', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('input_id');
            $t->decimal('price', 20, 4);
            $t->string('currency_code', 3);
            $t->date('price_date')->nullable();
            $t->uuid('changed_by')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->foreign(['company_id', 'input_id'])->references(['company_id', 'id'])->on('inputs')->cascadeOnDelete();
            $t->index('input_id');
        });

        Schema::create('item_templates', function (Blueprint $t) use ($company, $audit) {
            $company($t);
            $t->uuid('price_book_id');
            $t->string('code', 30);
            $t->string('covenin_code', 30)->nullable();
            $t->text('description');
            $t->string('unit_code', 20)->nullable();
            $t->decimal('yield', 16, 6)->default(1);       // rendimiento: unidades por día
            $t->string('yield_unit', 10)->nullable();
            $t->decimal('reference_price', 20, 4)->nullable(); // precio unitario registrado en el origen
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->jsonb('metadata')->default('{}');
            $audit($t);
            $t->unique(['price_book_id', 'code']);
            $t->unique(['company_id', 'id']);
            $t->foreign(['company_id', 'price_book_id'])->references(['company_id', 'id'])->on('price_books')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE item_templates ADD CONSTRAINT item_templates_yield_ck CHECK (yield > 0)');

        Schema::create('item_template_inputs', function (Blueprint $t) use ($company) {
            $company($t);
            $t->uuid('item_template_id');
            $t->uuid('input_id');
            $t->decimal('quantity', 20, 6);
            $t->decimal('waste_pct', 9, 4)->nullable();      // material: sobrescribe el desperdicio del insumo
            $t->decimal('depreciation', 12, 6)->nullable();  // equipo: sobrescribe la depreciación del insumo
            $t->unsignedInteger('order_list')->default(0);
            $t->timestampsTz();
            $t->foreign(['company_id', 'item_template_id'])->references(['company_id', 'id'])->on('item_templates')->cascadeOnDelete();
            $t->foreign(['company_id', 'input_id'])->references(['company_id', 'id'])->on('inputs')->cascadeOnDelete();
            $t->unique(['item_template_id', 'input_id']);
        });

        DB::statement('CREATE INDEX inputs_search_idx ON inputs USING gin ((code || \' \' || description) gin_trgm_ops)');
        DB::statement('CREATE INDEX item_templates_search_idx ON item_templates USING gin ((code || \' \' || coalesce(covenin_code,\'\') || \' \' || description) gin_trgm_ops)');

        foreach (['units', 'input_families', 'price_books', 'inputs', 'item_templates'] as $tbl) {
            Pg::businessTable($tbl);
        }
        // Tablas de alto volumen: RLS sin auditoría fila a fila (la cabecera ya se audita).
        foreach (['family_indexes', 'item_template_inputs'] as $tbl) {
            Pg::companyIsolation($tbl);
            Pg::touch($tbl);
        }
        Pg::companyIsolation('input_price_histories');

        Pg::comment('price_books', 'Bases de precios por empresa, independientes entre sí.');
        Pg::comment('inputs', 'Insumos: materiales, equipos y mano de obra con precio en su moneda de origen.', [
            'price' => 'Material: costo unitario. Equipo: costo. Mano de obra: salario diario',
            'waste_pct' => 'Desperdicio % (materiales)', 'depreciation' => 'Factor de depreciación por día (equipos)',
            'national_pct' => '% de componente nacional',
        ]);
        Pg::comment('item_templates', 'Partidas modelo con análisis de precio unitario (APU).', [
            'covenin_code' => 'Código COVENIN', 'yield' => 'Rendimiento: unidades ejecutadas por día',
            'reference_price' => 'Precio unitario de referencia, para comparación',
        ]);
        Pg::comment('family_indexes', 'Índices mensuales por familia (BCV) para reconsideraciones de precios.');
    }

    public function down(): void
    {
        foreach (['item_template_inputs', 'item_templates', 'input_price_histories', 'inputs', 'price_books', 'family_indexes', 'input_families', 'units'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
