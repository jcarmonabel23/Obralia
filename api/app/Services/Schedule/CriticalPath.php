<?php

namespace App\Services\Schedule;

/**
 * Ruta crítica (CPM) en días laborables.
 *
 * Una tarea ocupa [s, s + d). Cada precedencia exige  inicio sucesora ≥ inicio predecesora + separación, con
 *   FS: separación = ⌈d × % ÷ 100⌉ + desfase      (100 % = la predecesora terminada)
 *   SS: separación = desfase
 * Holgura = días que una tarea puede atrasarse sin mover el fin de la obra. Crítica = sin holgura.
 */
final class CriticalPath
{
    /** Tope de días laborables del programa: evita calendarios absurdos por un rendimiento mal cargado. */
    public const MAX_DAYS = 20000;

    /**
     * @param  array<string, array{d: int, min: int}>  $tasks
     * @param  list<array{from: string, to: string, type: string, pct: float, lag: int}>  $deps
     * @return array{tasks: array<string, array{s: int, float: int}>, end: int}|null  null si hay un ciclo
     */
    public static function solve(array $tasks, array $deps): ?array
    {
        $out = [];
        $pending = array_fill_keys(array_keys($tasks), 0);
        foreach ($deps as $d) {
            $gap = ($d['type'] === 'FS' ? (int) ceil(round($tasks[$d['from']]['d'] * $d['pct'] / 100, 6)) : 0) + $d['lag'];
            $out[$d['from']][] = [$d['to'], $gap];
            $pending[$d['to']]++;
        }

        $queue = array_keys(array_filter($pending, fn ($n) => $n === 0));
        $start = array_map(fn ($t) => max(0, $t['min']), $tasks);
        for ($i = 0; $i < count($queue); $i++) {
            $id = $queue[$i];
            $start[$id] = min($start[$id], self::MAX_DAYS);
            foreach ($out[$id] ?? [] as [$to, $gap]) {
                $start[$to] = max($start[$to], $start[$id] + $gap);
                if (--$pending[$to] === 0) {
                    $queue[] = $to;
                }
            }
        }
        if (count($queue) < count($tasks)) {
            return null;
        }

        $end = 0;
        foreach ($tasks as $id => $t) {
            $end = max($end, $start[$id] + $t['d']);
        }
        $late = [];
        $res = [];
        foreach (array_reverse($queue) as $id) {
            $late[$id] = $end - $tasks[$id]['d'];
            foreach ($out[$id] ?? [] as [$to, $gap]) {
                $late[$id] = min($late[$id], $late[$to] - $gap);
            }
            $res[$id] = ['s' => $start[$id], 'float' => max(0, $late[$id] - $start[$id])];
        }

        return ['tasks' => $res, 'end' => $end];
    }
}
