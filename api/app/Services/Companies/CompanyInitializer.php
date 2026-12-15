<?php

namespace App\Services\Companies;

use App\Models\Bonus;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Models\PriceBook;
use App\Models\Signature;
use App\Models\Unit;
use App\Support\Context\DbContext;

/** Datos iniciales de una empresa nueva: unidades, firmas, bonos, correlativos y una base de precios vacía. */
final class CompanyInitializer
{
    public const UNITS = [
        'M' => 'Metro', 'ML' => 'Metro lineal', 'M2' => 'Metro cuadrado', 'M3' => 'Metro cúbico', 'KG' => 'Kilogramo',
        'TON' => 'Tonelada', 'UND' => 'Unidad', 'PZA' => 'Pieza', 'SACO' => 'Saco', 'GL' => 'Global', 'LT' => 'Litro',
        'GAL' => 'Galón', 'DIA' => 'Día', 'HR' => 'Hora', 'VJE' => 'Viaje', 'PTO' => 'Punto', 'M3KM' => 'Metro cúbico-kilómetro', 'SG' => 'Suma global',
    ];

    public function init(Company $company, ?string $userId = null): void
    {
        DbContext::forCompany($company->id, function () use ($company) {
            foreach (self::UNITS as $code => $name) {
                Unit::firstOrCreate(['code' => $code], ['name' => $name]);
            }
            foreach ([[1, 'Elaborado por'], [2, 'Revisado por'], [3, 'Aprobado por']] as [$pos, $title]) {
                Signature::firstOrCreate(['position' => $pos], ['title' => $title]);
            }
            Bonus::firstOrCreate(['code' => 'ALIM'], [
                'name' => 'Bono de alimentación (por trabajador y día)', 'amount' => '1.5000', 'currency_code' => 'USD', 'order_list' => 1,
            ]);
            foreach ([['BUDGET', 'Presupuestos', 'PRE-'], ['VALUATION', 'Valuaciones', 'VAL-'], ['CHANGE', 'Actas de cambio', 'ACT-']] as [$code, $name, $prefix]) {
                DocumentSequence::firstOrCreate(['code' => $code], ['name' => $name, 'prefix' => $prefix]);
            }
            if (! PriceBook::exists()) {
                PriceBook::create([
                    'code' => 'GENERAL', 'name' => 'Base de precios general', 'currency_code' => 'USD',
                    'price_date' => now()->toDateString(), 'is_default' => true,
                    'description' => 'Base de precios de '.$company->name,
                ]);
            }
        }, $userId);
    }
}
