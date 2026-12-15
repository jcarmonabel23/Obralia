<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Base de la BD: privilegios del rol de la app y funciones comunes.
 *
 * - Las migraciones corren con el rol DUEÑO del esquema; la API con el rol DML (config database.pgsql.app_role).
 * - fn_current_company()/fn_current_user(): contexto que la API fija en cada conexión (set_config).
 * - fn_touch_updated_at(): mantiene updated_at.
 * - fn_audit(): auditoría genérica old/new en JSONB.
 */
return new class extends Migration
{
    public function up(): void
    {
        $app = config('database.connections.pgsql.app_role');

        DB::unprepared(<<<SQL
DO \$\$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$app}') THEN
    EXECUTE 'GRANT USAGE ON SCHEMA public TO {$app}';
    EXECUTE 'ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$app}';
    EXECUTE 'ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$app}';
    EXECUTE 'ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT EXECUTE ON FUNCTIONS TO {$app}';
  END IF;
END
\$\$;

CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE OR REPLACE FUNCTION fn_current_company() RETURNS uuid
LANGUAGE sql STABLE AS \$\$
  SELECT NULLIF(current_setting('app.company_id', true), '')::uuid
\$\$;

CREATE OR REPLACE FUNCTION fn_current_user() RETURNS uuid
LANGUAGE sql STABLE AS \$\$
  SELECT NULLIF(current_setting('app.user_id', true), '')::uuid
\$\$;

CREATE OR REPLACE FUNCTION fn_touch_updated_at() RETURNS trigger
LANGUAGE plpgsql AS \$\$
BEGIN
  NEW.updated_at := now();
  RETURN NEW;
END
\$\$;
SQL);

        // Grants sobre lo que exista antes de las default privileges (p. ej. tablas de Laravel).
        $this->grantExisting($app);
    }

    private function grantExisting(string $app): void
    {
        DB::unprepared(<<<SQL
DO \$\$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$app}') THEN
    EXECUTE 'GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$app}';
    EXECUTE 'GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$app}';
  END IF;
END
\$\$;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS fn_touch_updated_at() CASCADE; DROP FUNCTION IF EXISTS fn_current_user(); DROP FUNCTION IF EXISTS fn_current_company();');
    }
};
