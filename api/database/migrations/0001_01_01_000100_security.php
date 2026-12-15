<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1: seguridad y multiempresa.
 *
 * Globales (sin RLS, la API filtra por empresa): companies, users, user_companies, catálogos de
 * permisos/módulos/roles, user_modules, sesiones, OTP, historiales.
 * audit_logs: RLS de solo lectura por empresa; la app no puede modificarla ni borrarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->string('code', 20)->unique();
            $t->string('name', 200);
            $t->string('legal_name', 250);
            $t->string('rif', 20)->unique();
            $t->string('address', 500)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('state', 100)->nullable();
            $t->string('phone', 50)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('website', 150)->nullable();
            $t->string('legal_rep_name', 150)->nullable();
            $t->string('legal_rep_id', 20)->nullable();
            $t->string('civ_number', 30)->nullable();   // inscripción Colegio de Ingenieros
            $t->string('rnc_number', 30)->nullable();   // Registro Nacional de Contratistas
            $t->string('brand_color', 7)->nullable();
            $t->boolean('is_active')->default(true);
            $t->jsonb('metadata')->default('{}');
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->string('name', 150);
            $t->string('email', 150)->unique();
            $t->string('id_number', 20)->nullable();
            $t->string('phone', 50)->nullable();
            $t->string('position', 100)->nullable();
            $t->string('password');
            $t->boolean('must_change_password')->default(true);
            $t->timestampTz('password_changed_at')->nullable();
            $t->boolean('is_platform_admin')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('failed_attempts')->default(0);
            $t->timestampTz('locked_until')->nullable();
            $t->timestampTz('last_login_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
            $t->jsonb('preferences')->default('{}');
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX users_email_lower_uq ON users (lower(email))');

        Schema::create('user_companies', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_company_admin')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->unique(['user_id', 'company_id']);
        });

        Schema::create('catalogs_permissions', function (Blueprint $t) {
            $t->string('slug', 30)->primary();
            $t->string('name', 100);
            $t->string('description', 250)->nullable();
            $t->unsignedSmallInteger('order_list')->default(0);
        });

        Schema::create('catalogs_modules', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->string('code', 40)->unique();
            $t->string('parent_code', 40)->nullable()->index();
            $t->string('name', 100);
            $t->string('description', 250)->nullable();
            $t->string('icon', 50)->nullable();
            $t->string('route', 150)->nullable();
            $t->string('scope', 20)->default('company'); // company | global | platform
            $t->jsonb('permissions')->default('[]');      // slugs aplicables
            $t->unsignedSmallInteger('order_list')->default(0);
            $t->boolean('is_offline')->default(false);
            $t->string('offline_message', 250)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->string('code', 40)->unique();
            $t->string('name', 100);
            $t->string('description', 250)->nullable();
            $t->jsonb('permissions')->default('[]');
            $t->boolean('is_system')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
        });

        Schema::create('user_modules', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('module_code', 40);
            $t->jsonb('role_ids')->default('[]');
            $t->jsonb('permissions')->default('[]'); // permisos extra
            $t->timestampsTz();
            $t->uuid('created_by')->nullable();
            $t->uuid('updated_by')->nullable();
            $t->unique(['user_id', 'company_id', 'module_code']);
            $t->foreign('module_code')->references('code')->on('catalogs_modules')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('user_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignUuid('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('access_hash', 64)->unique();
            $t->timestampTz('access_expires_at');
            $t->string('refresh_hash', 64)->unique();
            $t->string('previous_refresh_hash', 64)->nullable()->index();
            $t->timestampTz('refresh_expires_at');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 300)->nullable();
            $t->timestampTz('last_activity_at');
            $t->timestampTz('revoked_at')->nullable();
            $t->string('revoke_reason', 50)->nullable();
            $t->timestampsTz();
        });

        Schema::create('user_otps', function (Blueprint $t) {
            $t->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('purpose', 20)->default('LOGIN');
            $t->string('challenge_hash', 64)->unique();
            $t->string('code_hash');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestampTz('expires_at');
            $t->timestampTz('consumed_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestampTz('created_at')->useCurrent();
        });

        Schema::create('user_password_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('password_hash');
            $t->timestampTz('created_at')->useCurrent();
        });

        Schema::create('auth_histories', function (Blueprint $t) {
            $t->id();
            $t->uuid('user_id')->nullable()->index();
            $t->string('email', 150)->nullable();
            $t->string('event', 40);   // LOGIN_OK, LOGIN_FAIL, OTP_SENT, OTP_OK, OTP_FAIL, LOCKED, LOGOUT, REFRESH_REUSE, PASSWORD_CHANGED, ...
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 300)->nullable();
            $t->uuid('trace_id')->nullable();
            $t->jsonb('details')->default('{}');
            $t->timestampTz('created_at')->useCurrent()->index();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid('company_id')->nullable()->index();
            $t->uuid('user_id')->nullable()->index();
            $t->string('table_name', 63)->index();
            $t->string('record_id', 64)->nullable()->index();
            $t->string('action', 10);
            $t->jsonb('old_data')->nullable();
            $t->jsonb('new_data')->nullable();
            $t->uuid('trace_id')->nullable();
            $t->timestampTz('created_at')->useCurrent()->index();
        });

        Schema::create('request_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid('trace_id')->index();
            $t->uuid('user_id')->nullable();
            $t->uuid('company_id')->nullable();
            $t->string('method', 10);
            $t->string('path', 300);
            $t->string('route', 150)->nullable();
            $t->unsignedSmallInteger('status');
            $t->unsignedInteger('duration_ms');
            $t->string('ip', 45)->nullable();
            $t->timestampTz('created_at')->useCurrent()->index();
        });

        Schema::create('module_visits', function (Blueprint $t) {
            $t->id();
            $t->uuid('user_id');
            $t->uuid('company_id')->nullable();
            $t->string('module_code', 40)->index();
            $t->timestampTz('created_at')->useCurrent()->index();
        });

        foreach (['companies', 'users', 'user_companies', 'catalogs_modules', 'roles', 'user_modules', 'user_sessions'] as $tbl) {
            Pg::touch($tbl);
        }

        // Auditoría genérica: se apoya en el contexto que fija la API (app.user_id, app.company_id, app.trace_id).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION fn_audit() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_old jsonb; v_new jsonb; v_id text; v_company uuid;
BEGIN
  IF TG_OP IN ('UPDATE','DELETE') THEN v_old := to_jsonb(OLD) - 'password' - 'access_hash' - 'refresh_hash' - 'previous_refresh_hash'; END IF;
  IF TG_OP IN ('INSERT','UPDATE') THEN v_new := to_jsonb(NEW) - 'password' - 'access_hash' - 'refresh_hash' - 'previous_refresh_hash'; END IF;
  IF TG_OP = 'UPDATE' AND v_old = v_new THEN RETURN NULL; END IF;
  v_id := COALESCE(v_new->>'id', v_old->>'id');
  v_company := COALESCE(
    NULLIF(COALESCE(v_new->>'company_id', v_old->>'company_id'), '')::uuid,
    fn_current_company());
  IF TG_TABLE_NAME = 'companies' THEN v_company := v_id::uuid; END IF;
  INSERT INTO audit_logs (company_id, user_id, table_name, record_id, action, old_data, new_data, trace_id)
  VALUES (v_company, fn_current_user(), TG_TABLE_NAME, v_id, TG_OP, v_old, v_new,
          NULLIF(current_setting('app.trace_id', true), '')::uuid);
  RETURN NULL;
END
$$;
SQL);

        foreach (['companies', 'users', 'user_companies', 'roles', 'user_modules', 'catalogs_modules'] as $tbl) {
            Pg::audit($tbl);
        }

        // audit_logs: visible por empresa (o sin empresa solo para la plataforma, filtrado en la API).
        $app = config('database.connections.pgsql.app_role');
        DB::unprepared(<<<SQL
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;
CREATE POLICY p_audit_read ON audit_logs FOR SELECT
  USING (company_id IS NULL OR company_id = fn_current_company() OR current_setting('app.platform', true) = '1');
CREATE POLICY p_audit_insert ON audit_logs FOR INSERT WITH CHECK (true);
DO \$\$ BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$app}') THEN
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs FROM {$app}';
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON auth_histories FROM {$app}';
  END IF;
END \$\$;
SQL);

        Pg::comment('companies', 'Empresas constructoras (inquilinos). Cada dato de negocio pertenece a una empresa.', [
            'code' => 'Código corto de la empresa', 'rif' => 'RIF (J-12345678-9)',
            'civ_number' => 'Inscripción en el Colegio de Ingenieros de Venezuela', 'rnc_number' => 'Registro Nacional de Contratistas',
        ]);
        Pg::comment('users', 'Usuarios. Un usuario puede pertenecer a varias empresas (user_companies).', [
            'is_platform_admin' => 'Administrador de la plataforma: gestiona empresas, roles y módulos',
            'must_change_password' => 'Exige cambio de contraseña en el próximo ingreso',
            'failed_attempts' => 'Intentos fallidos consecutivos', 'locked_until' => 'Bloqueo temporal por fuerza bruta',
        ]);
        Pg::comment('user_companies', 'Pertenencia de usuarios a empresas.', ['is_company_admin' => 'Administrador de la empresa: todos los permisos dentro de ella']);
        Pg::comment('catalogs_modules', 'Módulos y pantallas. scope: company (por empresa), global (catálogo común), platform (solo plataforma).');
        Pg::comment('roles', 'Roles: conjunto de permisos (slugs) que se asigna por módulo y empresa.');
        Pg::comment('user_modules', 'Permisos por usuario, empresa y módulo: unión de los roles (role_ids) más permisos extra.');
        Pg::comment('user_sessions', 'Sesiones: token de acceso corto y refresh rotativo (hash SHA-256). Detecta reutilización del refresh.');
        Pg::comment('audit_logs', 'Auditoría inmutable de datos (trigger fn_audit).');
    }

    public function down(): void
    {
        foreach (['module_visits', 'request_logs', 'audit_logs', 'auth_histories', 'user_password_histories', 'user_otps', 'user_sessions', 'user_modules', 'roles', 'catalogs_modules', 'catalogs_permissions', 'user_companies', 'users', 'companies'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS fn_audit() CASCADE;');
    }
};
