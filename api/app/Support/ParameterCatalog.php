<?php

namespace App\Support;

/**
 * Catálogo de parámetros de negocio por empresa: tipo, valor de fábrica y validación.
 * Los valores se guardan en la tabla `parameters` solo cuando difieren del de fábrica.
 */
final class ParameterCatalog
{
    public static function all(): array
    {
        return [
            // Presupuesto / análisis de precios unitarios
            ['key' => 'budget.hours_per_day', 'group' => 'Presupuesto', 'label' => 'Horas de trabajo por día', 'type' => 'decimal', 'default' => 8, 'min' => 1, 'max' => 24,
                'help' => 'Se usa para las horas-hombre de cada partida.'],
            ['key' => 'budget.social_benefits_pct', 'group' => 'Presupuesto', 'label' => 'Prestaciones sociales (FCAS) %', 'type' => 'percent', 'default' => 350, 'min' => 0, 'max' => 2000,
                'help' => 'Factor de costos asociados al salario aplicado sobre la mano de obra.'],
            ['key' => 'budget.admin_pct', 'group' => 'Presupuesto', 'label' => 'Administración y gastos generales %', 'type' => 'percent', 'default' => 15, 'min' => 0, 'max' => 100],
            ['key' => 'budget.utility_pct', 'group' => 'Presupuesto', 'label' => 'Utilidad e imprevistos %', 'type' => 'percent', 'default' => 10, 'min' => 0, 'max' => 100],
            ['key' => 'budget.financing_pct', 'group' => 'Presupuesto', 'label' => 'Financiamiento %', 'type' => 'percent', 'default' => 0, 'min' => 0, 'max' => 100],
            ['key' => 'budget.vat_pct', 'group' => 'Presupuesto', 'label' => 'IVA %', 'type' => 'percent', 'default' => 16, 'min' => 0, 'max' => 100],
            ['key' => 'budget.vat_application', 'group' => 'Presupuesto', 'label' => 'Aplicación del IVA', 'type' => 'select', 'default' => 'TOTAL',
                'options' => [['value' => 'TOTAL', 'label' => 'Sobre el total del presupuesto'], ['value' => 'UTILITY', 'label' => 'Solo sobre la utilidad']]],
            ['key' => 'budget.round_intermediate', 'group' => 'Presupuesto', 'label' => 'Redondear subtotales del APU a 2 decimales', 'type' => 'bool', 'default' => true,
                'help' => 'Cada subtotal del análisis se redondea antes de sumarse.'],
            ['key' => 'budget.unit_price_decimals', 'group' => 'Presupuesto', 'label' => 'Decimales del precio unitario', 'type' => 'int', 'default' => 2, 'min' => 0, 'max' => 4],

            // Moneda
            ['key' => 'currency.contract_default', 'group' => 'Moneda', 'label' => 'Moneda de contrato por defecto', 'type' => 'select', 'default' => 'USD',
                'options' => [['value' => 'USD', 'label' => 'Dólar (USD)'], ['value' => 'VES', 'label' => 'Bolívar (VES)']]],
            ['key' => 'currency.rate_type_default', 'group' => 'Moneda', 'label' => 'Tasa de cambio por defecto', 'type' => 'select', 'default' => 'BCV',
                'options' => [['value' => 'BCV', 'label' => 'Oficial BCV'], ['value' => 'PARALLEL', 'label' => 'Paralela']]],
            ['key' => 'currency.show_secondary', 'group' => 'Moneda', 'label' => 'Mostrar el equivalente en la otra moneda', 'type' => 'bool', 'default' => true],
        ];
    }

    public static function find(string $key): ?array
    {
        foreach (self::all() as $p) {
            if ($p['key'] === $key) {
                return $p;
            }
        }

        return null;
    }

    /** Valida y normaliza un valor; devuelve [valor, error]. */
    public static function normalize(array $def, mixed $value): array
    {
        switch ($def['type']) {
            case 'bool':
                return [filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false, null];
            case 'int':
            case 'decimal':
            case 'percent':
                if (! is_numeric($value)) {
                    return [null, 'Debe ser un número.'];
                }
                $n = $def['type'] === 'int' ? (int) $value : (float) $value;
                if (isset($def['min']) && $n < $def['min']) {
                    return [null, "Mínimo {$def['min']}."];
                }
                if (isset($def['max']) && $n > $def['max']) {
                    return [null, "Máximo {$def['max']}."];
                }

                return [$n, null];
            case 'select':
                $ok = collect($def['options'])->pluck('value')->contains($value);

                return $ok ? [$value, null] : [null, 'Opción no válida.'];
            default:
                return [is_string($value) ? mb_substr($value, 0, 500) : null, null];
        }
    }
}
