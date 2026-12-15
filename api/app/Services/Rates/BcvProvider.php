<?php

namespace App\Services\Rates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Tasa oficial publicada en bcv.org.ve (bloque #dolar y "Fecha Valor"). */
final class BcvProvider implements RateProvider
{
    public function name(): string
    {
        return 'bcv';
    }

    public function fetch(): array
    {
        $res = Http::timeout(config('obralia.rates.timeout'))
            ->withOptions(['verify' => RateService::verifyOption()])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; ObraliaRates/1.0)'])
            ->get(config('obralia.rates.bcv_url'));
        if (! $res->successful()) {
            throw new RuntimeException('BCV respondió HTTP '.$res->status());
        }

        return [self::parse($res->body())];
    }

    public static function parse(string $html): RateQuote
    {
        if (! preg_match('/id="dolar".*?<strong[^>]*>\s*([\d.,]+)\s*<\/strong>/s', $html, $m)) {
            throw new RuntimeException('No se encontró la tasa del dólar en la página del BCV.');
        }
        $rate = self::number($m[1]);
        $date = now()->toDateString();
        if (preg_match('/Fecha Valor:\s*<span[^>]*content="([^"]+)"/s', $html, $d)) {
            $date = Carbon::parse($d[1])->toDateString();
        }

        return new RateQuote('BCV', $rate, $date, 'BCV', ['text' => $m[1]]);
    }

    /** "939,55810000" → "939.55810000" ; "1.234,56" → "1234.56" */
    public static function number(string $s): string
    {
        $s = trim($s);
        if (str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }
        if (! is_numeric($s) || (float) $s <= 0) {
            throw new RuntimeException("Tasa inválida: {$s}");
        }

        return $s;
    }
}
