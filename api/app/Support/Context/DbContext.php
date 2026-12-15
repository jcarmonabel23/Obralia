<?php

namespace App\Support\Context;

use Illuminate\Support\Facades\DB;

/**
 * Fija en la conexión PostgreSQL el contexto que usan RLS (app.company_id) y la auditoría
 * (app.user_id, app.trace_id). Con PHP-FPM la conexión vive lo que dura la petición; en colas
 * y comandos se llama explícitamente por cada empresa.
 */
final class DbContext
{
    /** Empresa fijada en la conexión actual. */
    public static function companyId(): ?string
    {
        return DB::selectOne('select fn_current_company() as c')->c;
    }

    public static function apply(?string $companyId, ?string $userId = null, ?string $traceId = null, bool $platform = false): void
    {
        DB::select(
            "select set_config('app.company_id', ?, false), set_config('app.user_id', ?, false), set_config('app.trace_id', ?, false), set_config('app.platform', ?, false)",
            [$companyId ?? '', $userId ?? '', $traceId ?? '', $platform ? '1' : '0']
        );
    }

    /** Ejecuta $fn dentro del contexto de una empresa y restaura el anterior. */
    public static function forCompany(string $companyId, callable $fn, ?string $userId = null): mixed
    {
        $prev = DB::selectOne("select current_setting('app.company_id', true) as c, current_setting('app.user_id', true) as u, current_setting('app.trace_id', true) as t, current_setting('app.platform', true) as p");
        self::apply($companyId, $userId ?? ($prev->u ?: null), $prev->t ?: null);
        try {
            return $fn();
        } finally {
            self::apply($prev->c ?: null, $prev->u ?: null, $prev->t ?: null, ($prev->p ?? '0') === '1');
        }
    }
}
