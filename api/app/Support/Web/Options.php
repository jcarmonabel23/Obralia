<?php

namespace App\Support\Web;

/** Opciones fijas de los formularios web. */
final class Options
{
    public const CURRENCY = ['USD' => 'US$ – Dólar', 'VES' => 'Bs. – Bolívar'];

    public const INPUT_TYPE = ['MATERIAL' => 'Material', 'EQUIPMENT' => 'Equipo', 'LABOR' => 'Mano de obra'];

    /** Estados de una obra: etiqueta y color de la insignia. */
    public const PROJECT_STATUS = [
        'BUDGET' => ['Presupuesto', 'blue'], 'IN_PROGRESS' => ['En ejecución', 'teal'], 'SUSPENDED' => ['Suspendida', 'yellow'],
        'FINISHED' => ['Terminada', 'gray'], 'CANCELLED' => ['Cancelada', 'red'],
    ];

    public const RATE_TYPE = ['BCV' => 'Oficial BCV', 'PARALLEL' => 'Paralela'];

    public static function projectStatus(): array
    {
        return array_map(fn ($s) => $s[0], self::PROJECT_STATUS);
    }

    public static function statusBadge(string $status): string
    {
        [$label, $color] = self::PROJECT_STATUS[$status] ?? [$status, 'gray'];

        return Ui::badge($label, $color);
    }
}
