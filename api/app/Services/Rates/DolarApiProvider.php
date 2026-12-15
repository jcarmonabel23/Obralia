<?php

namespace App\Services\Rates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** ve.dolarapi.com: devuelve la tasa oficial y la paralela (promedio). */
final class DolarApiProvider implements RateProvider
{
    public function name(): string
    {
        return 'dolarapi';
    }

    public function fetch(): array
    {
        $res = Http::timeout(config('obralia.rates.timeout'))
            ->withOptions(['verify' => RateService::verifyOption()])
            ->acceptJson()->get(config('obralia.rates.dolarapi_url'));
        if (! $res->successful()) {
            throw new RuntimeException('DolarApi respondió HTTP '.$res->status());
        }

        return self::parse($res->json() ?? []);
    }

    public static function parse(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $type = match ($r['fuente'] ?? '') {
                'oficial' => 'BCV',
                'paralelo' => 'PARALLEL',
                default => null,
            };
            $value = $r['promedio'] ?? $r['venta'] ?? null;
            if (! $type || ! is_numeric($value) || (float) $value <= 0) {
                continue;
            }
            $date = isset($r['fechaActualizacion'])
                ? Carbon::parse($r['fechaActualizacion'])->setTimezone(config('app.timezone'))->toDateString()
                : now()->toDateString();
            $out[] = new RateQuote($type, number_format((float) $value, 8, '.', ''), $date, 'DOLARAPI', $r);
        }
        if (! $out) {
            throw new RuntimeException('DolarApi no devolvió tasas utilizables.');
        }

        return $out;
    }
}
