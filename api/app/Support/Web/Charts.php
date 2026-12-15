<?php

namespace App\Support\Web;

/** Ayudas de los gráficos SVG y del cronograma (escalas, etiquetas de períodos, notación de precedencias). */
final class Charts
{
    public const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    public const WEEKDAYS = [1 => 'Lu', 2 => 'Ma', 3 => 'Mi', 4 => 'Ju', 5 => 'Vi', 6 => 'Sá', 7 => 'Do'];

    /** Escala con valores redondos: 0, 25, 50… o 0, 2.000, 4.000… */
    public static function niceTicks(float $max, int $count = 4): array
    {
        if (! ($max > 0)) {
            return [0, 1];
        }
        $raw = $max / $count;
        $mag = 10 ** floor(log10($raw));
        $step = 10 * $mag;
        foreach ([1, 2, 2.5, 5, 10] as $f) {
            if ($f * $mag >= $raw) {
                $step = $f * $mag;
                break;
            }
        }
        $top = ceil($max / $step) * $step;

        return array_map(fn ($i) => $i * $step, range(0, (int) round($top / $step)));
    }

    /** Etiqueta de un período: «ene 26» o la semana «05/01». */
    public static function periodLabel(string $key, string $unit, bool $long = false): string
    {
        [$y, $m, $d] = explode('-', $key) + [null, null, null];
        if ($unit === 'MONTH') {
            return self::MONTHS[(int) $m - 1].' '.($long ? $y : substr($y, 2));
        }

        return $long ? "Semana del {$d}/{$m}/{$y}" : "{$d}/{$m}";
    }

    /** Predecesoras en notación corta: 3FC, 5CC+2, 7FC50%. */
    public static function predText(?array $list): string
    {
        return implode(', ', array_map(function ($p) {
            $pct = $p['type'] === 'FS' && (float) $p['pct'] < 100 ? ((float) $p['pct']).'%' : '';
            $lag = $p['lag'] ? ($p['lag'] > 0 ? '+'.$p['lag'] : (string) $p['lag']) : '';

            return $p['number'].($p['type'] === 'FS' ? 'FC' : 'CC').$pct.$lag;
        }, $list ?? []));
    }

    /** Días desde el 1/1/1970, sin husos horarios. */
    public static function day(string $iso): int
    {
        [$y, $m, $d] = array_map('intval', explode('-', substr($iso, 0, 10)));

        return intdiv(gmmktime(0, 0, 0, $m, $d, $y), 86400);
    }

    public static function compact(float $v): string
    {
        return match (true) {
            $v >= 1e9 => Ui::num($v / 1e9, 1).' mil M',
            $v >= 1e6 => Ui::num($v / 1e6, 1).' M',
            $v >= 1e4 => Ui::num($v / 1e3, 0).' mil',
            default => Ui::num($v, 0),
        };
    }
}
