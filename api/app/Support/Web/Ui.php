<?php

namespace App\Support\Web;

use App\Models\Module;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;

/**
 * Utilidades de la interfaz web: formatos es-VE, moneda de visualización (preferencia de la sesión),
 * menú de módulos según permisos e íconos.
 */
final class Ui
{
    public const SYMBOL = ['USD' => 'US$', 'VES' => 'Bs.'];

    public const RATE_LABEL = ['BCV' => 'BCV', 'PARALLEL' => 'Paralela'];

    public const INPUT_TYPE = ['MATERIAL' => 'Materiales', 'EQUIPMENT' => 'Equipos', 'LABOR' => 'Mano de obra'];

    public const BADGE = [
        'gray' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200',
        'ocre' => 'bg-ocre-50 text-ocre-800 dark:bg-ocre-900/40 dark:text-ocre-200',
        'blue' => 'bg-sky-50 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
        'green' => 'bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
        'teal' => 'bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200',
        'yellow' => 'bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
        'orange' => 'bg-orange-50 text-orange-800 dark:bg-orange-900/40 dark:text-orange-200',
        'red' => 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-200',
        'violet' => 'bg-violet-50 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200',
    ];

    /** Insignia en HTML (para columnas de listados). */
    public static function badge(string $label, string $color = 'gray'): string
    {
        return '<span class="badge '.(self::BADGE[$color] ?? self::BADGE['gray']).'">'.e($label).'</span>';
    }

    private static ?array $icons = null;

    private static ?array $rates = null;

    // --- Formatos -------------------------------------------------------------------------------

    public static function num(mixed $v, int $decimals = 2): string
    {
        if ($v === null || $v === '') {
            return '—';
        }
        if (! is_numeric($v)) {
            return (string) $v;
        }

        return number_format((float) $v, $decimals, ',', '.');
    }

    public static function money(mixed $v, string $currency = 'USD', int $decimals = 2): string
    {
        return ($v === null || $v === '') ? '—' : (self::SYMBOL[$currency] ?? $currency).' '.self::num($v, $decimals);
    }

    public static function date(mixed $v): string
    {
        if (! $v) {
            return '—';
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('d/m/Y');
        }
        $p = explode('-', substr((string) $v, 0, 10));

        return count($p) === 3 ? "{$p[2]}/{$p[1]}/{$p[0]}" : (string) $v;
    }

    public static function dateTime(mixed $v): string
    {
        if (! $v) {
            return '—';
        }
        try {
            $d = $v instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($v) : \Illuminate\Support\Carbon::parse($v);

            return $d->timezone(config('app.timezone'))->format('d/m/Y H:i');
        } catch (\Throwable) {
            return (string) $v;
        }
    }

    // --- Moneda de visualización -----------------------------------------------------------------

    /** @return array{currency: string, rateType: string} */
    public static function prefs(): array
    {
        $p = session('obralia.prefs', []);

        return [
            'currency' => ($p['currency'] ?? 'USD') === 'VES' ? 'VES' : 'USD',
            'rateType' => ($p['rateType'] ?? 'BCV') === 'PARALLEL' ? 'PARALLEL' : 'BCV',
        ];
    }

    public static function setPrefs(array $p): void
    {
        session(['obralia.prefs' => array_merge(self::prefs(), array_intersect_key($p, ['currency' => 1, 'rateType' => 1]))]);
    }

    /** Últimas tasas aprobadas de la empresa activa (una consulta por petición). */
    public static function rates(): array
    {
        if (! app(RequestContext::class)->company) {
            return ['BCV' => null, 'PARALLEL' => null];
        }

        return self::$rates ??= app(RateService::class)->latest();
    }

    public static function rate(): ?float
    {
        $r = self::rates()[self::prefs()['rateType']] ?? null;

        return $r ? (float) $r['rate'] : null;
    }

    /** Lleva un monto de su moneda a la de visualización. Solo para mostrar: los cálculos oficiales los hace el servidor. */
    public static function convert(mixed $v, string $from): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $to = self::prefs()['currency'];
        if ($from === $to) {
            return (float) $v;
        }
        $rate = self::rate();
        if (! $rate) {
            return null;
        }

        return $from === 'USD' ? (float) $v * $rate : (float) $v / $rate;
    }

    /** Monto en la moneda de visualización; si falta la tasa, en su moneda con "(sin tasa)". */
    public static function fmt(mixed $v, string $from, int $decimals = 2): string
    {
        $c = self::convert($v, $from);
        if ($c === null) {
            return ($v === null || $v === '') ? '—' : self::money($v, $from, $decimals).' (sin tasa)';
        }

        return self::money($c, self::prefs()['currency'], $decimals);
    }

    /** El mismo monto en la otra moneda (texto secundario). */
    public static function other(mixed $v, string $from, int $decimals = 2): string
    {
        $rate = self::rate();
        if ($v === null || $v === '' || ! $rate) {
            return '';
        }
        $cur = self::prefs()['currency'];
        $to = $cur === 'USD' ? 'VES' : 'USD';
        $base = self::convert($v, $from) ?? (float) $v;

        return self::money($to === 'VES' ? $base * $rate : $base / $rate, $to, $decimals);
    }

    /** Número de alertas del usuario (para la campana), con caché corta. @return array{total: int, critical: int} */
    public static function alertCount(): array
    {
        $ctx = app(RequestContext::class);
        if (! $ctx->company) {
            return ['total' => 0, 'critical' => 0];
        }

        return \Illuminate\Support\Facades\Cache::remember('alerts:'.$ctx->userId().':'.$ctx->companyId(), 120, function () {
            $r = app(\App\Services\Dashboard\AlertService::class)->list();

            return ['total' => count($r['alerts']), 'critical' => (int) ($r['counts']['critical'] ?? 0)];
        });
    }

    // --- Permisos y menú -------------------------------------------------------------------------

    public static function can(string $module, string $perm = 'access'): bool
    {
        return app(RequestContext::class)->can($module, $perm);
    }

    /** Árbol de módulos visibles para el usuario en la empresa activa. */
    public static function nav(): array
    {
        $perms = app(RequestContext::class)->permissions;
        $mods = Module::where('is_active', true)->orderBy('order_list')->get()->filter(fn (Module $m) => isset($perms[$m->code]));
        $tree = [];
        foreach ($mods->whereNull('parent_code') as $p) {
            $tree[] = ['module' => $p, 'children' => $mods->where('parent_code', $p->code)->values()->all()];
        }

        return $tree;
    }

    public static function moduleUrl(Module $m): string
    {
        return $m->is_offline ? url('/modulo/'.$m->code) : url($m->route ?: '/');
    }

    public static function isActive(?string $route): bool
    {
        $path = '/'.ltrim(request()->path(), '/');
        if (! $route || $route === '/') {
            return $path === '/';
        }

        return $path === $route || str_starts_with($path, rtrim($route, '/').'/');
    }

    public static function icon(?string $name, int $size = 18, float $stroke = 1.6, string $class = ''): string
    {
        self::$icons ??= require resource_path('icons/tabler.php');
        $body = self::$icons[$name ?? ''] ?? self::$icons['point'];

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 '.e($class).'" aria-hidden="true">'.$body.'</svg>';
    }
}
