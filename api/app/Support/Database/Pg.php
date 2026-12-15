<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Utilidades de esquema para PostgreSQL usadas por las migraciones.
 */
final class Pg
{
    /** Aislamiento por empresa: RLS forzado (aplica también al dueño) con la empresa de la conexión. */
    public static function companyIsolation(string $table): void
    {
        DB::unprepared(<<<SQL
ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;
ALTER TABLE {$table} FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS p_company_isolation ON {$table};
CREATE POLICY p_company_isolation ON {$table}
  USING (company_id = fn_current_company())
  WITH CHECK (company_id = fn_current_company());
SQL);
    }

    /** Trigger de updated_at. */
    public static function touch(string $table): void
    {
        DB::unprepared("CREATE TRIGGER trg_{$table}_touch BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();");
    }

    /** Trigger de auditoría (old/new JSONB). */
    public static function audit(string $table): void
    {
        DB::unprepared("CREATE TRIGGER trg_{$table}_audit AFTER INSERT OR UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION fn_audit();");
    }

    /** Tabla de negocio estándar: RLS + updated_at + auditoría. */
    public static function businessTable(string $table, bool $audit = true): void
    {
        self::companyIsolation($table);
        self::touch($table);
        if ($audit) {
            self::audit($table);
        }
    }

    public static function comment(string $table, string $comment, array $columns = []): void
    {
        $sql = 'COMMENT ON TABLE '.$table.' IS '.self::quote($comment).';';
        foreach ($columns as $col => $text) {
            $sql .= "\nCOMMENT ON COLUMN {$table}.{$col} IS ".self::quote($text).';';
        }
        DB::unprepared($sql);
    }

    private static function quote(string $s): string
    {
        return "'".str_replace("'", "''", $s)."'";
    }
}
