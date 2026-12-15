<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2: parámetros por empresa y multimoneda (USD / VES) con tasas BCV y paralela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parameters', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->string('key', 80);
            $t->jsonb('value');
            $t->timestampsTz();
            $t->uuid('updated_by')->nullable();
            $t->unique(['company_id', 'key']);
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('bonuses', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->string('code', 20);
            $t->string('name', 150);
            $t->decimal('amount', 20, 4);
            $t->string('currency_code', 3);
            $t->decimal('salary_limit', 20, 4)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('order_list')->default(0);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['company_id', 'code']);
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('signatures', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->unsignedSmallInteger('position');
            $t->string('title', 100);
            $t->string('name', 150)->nullable();
            $t->string('id_number', 30)->nullable();
            $t->string('civ_number', 30)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['company_id', 'position']);
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('document_sequences', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->uuid('company_id')->default(DB::raw('fn_current_company()'));
            $t->string('code', 30);
            $t->string('name', 100);
            $t->string('prefix', 10)->default('');
            $t->unsignedBigInteger('next_number')->default(1);
            $t->unsignedSmallInteger('padding')->default(6);
            $t->timestampsTz();
            $t->unique(['company_id', 'code']);
            $t->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('currencies', function (Blueprint $t) {
            $t->string('code', 3)->primary();
            $t->string('name', 60);
            $t->string('symbol', 8);
            $t->unsignedSmallInteger('decimals')->default(2);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('order_list')->default(0);
            $t->timestampsTz();
        });

        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->date('rate_date');
            $t->string('base_currency', 3)->default('USD');
            $t->string('quote_currency', 3)->default('VES');
            $t->string('rate_type', 10);              // BCV | PARALLEL
            $t->decimal('rate', 20, 8);
            $t->string('source', 20);                 // BCV | DOLARAPI | MANUAL
            $t->string('status', 10)->default('APPROVED'); // PENDING | APPROVED | REJECTED
            $t->string('notes', 300)->nullable();
            $t->jsonb('metadata')->default('{}');
            $t->uuid('created_by')->nullable();
            $t->uuid('approved_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->timestampsTz();
            $t->foreign('base_currency')->references('code')->on('currencies');
            $t->foreign('quote_currency')->references('code')->on('currencies');
            $t->index(['rate_type', 'rate_date']);
        });
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_type_ck CHECK (rate_type IN ('BCV','PARALLEL'))");
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_status_ck CHECK (status IN ('PENDING','APPROVED','REJECTED'))");
        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_rate_ck CHECK (rate > 0)');
        DB::statement("CREATE UNIQUE INDEX exchange_rates_approved_uq ON exchange_rates (rate_date, rate_type, base_currency, quote_currency) WHERE status = 'APPROVED'");

        Schema::create('rate_fetch_runs', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20);
            $t->boolean('ok');
            $t->string('message', 500)->nullable();
            $t->jsonb('payload')->default('{}');
            $t->timestampTz('created_at')->useCurrent()->index();
        });

        foreach (['parameters', 'bonuses', 'signatures', 'document_sequences'] as $tbl) {
            Pg::businessTable($tbl);
        }
        Pg::touch('currencies');
        Pg::touch('exchange_rates');
        Pg::audit('exchange_rates');

        Pg::comment('parameters', 'Parámetros de negocio por empresa (clave/valor tipado; catálogo en App\\Support\\ParameterCatalog).');
        Pg::comment('bonuses', 'Bonos por trabajador y día (p. ej. cesta ticket) que se suman a la mano de obra del APU.', [
            'salary_limit' => 'Solo aplica a cargos con salario diario menor o igual a este límite (nulo = todos)',
        ]);
        Pg::comment('signatures', 'Firmas que se imprimen en presupuestos y análisis de precios (hasta seis).');
        Pg::comment('exchange_rates', 'Tasas de cambio VES por 1 USD. BCV = oficial, PARALLEL = paralela. Una aprobada por fecha y tipo.', [
            'rate' => 'Bolívares por un dólar', 'status' => 'Las tasas manuales nacen PENDING y las aprueba otro usuario',
        ]);
    }

    public function down(): void
    {
        foreach (['rate_fetch_runs', 'exchange_rates', 'currencies', 'document_sequences', 'signatures', 'bonuses', 'parameters'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
