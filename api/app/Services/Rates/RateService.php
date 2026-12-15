<?php

namespace App\Services\Rates;

use App\Exceptions\ApiException;
use App\Models\ExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Tasas VES/USD (BCV y paralela) y conversión de montos.
 *
 * - Automáticas: se consultan los proveedores en orden; la primera fuente que entrega un tipo gana
 *   (BCV oficial tiene prioridad sobre la oficial de DolarApi). Quedan APPROVED.
 * - Manuales: nacen PENDING y las aprueba un usuario distinto (segregación de funciones).
 * - Una tasa automática nunca reemplaza a una manual aprobada del mismo día.
 * - Conversión: usa la última tasa aprobada con fecha menor o igual a la pedida.
 */
final class RateService
{
    /** Verificación TLS: bundle con intermedios conocidos (BCV) o el del sistema; false solo si se desactiva explícitamente. */
    public static function verifyOption(): bool|string
    {
        if (! config('obralia.rates.verify_ssl')) {
            return false;
        }

        return config('obralia.rates.ca_bundle') ?: true;
    }

    /** @param list<RateProvider>|null $providers */
    public function __construct(private ?array $providers = null) {}

    /** @return list<RateProvider> */
    public function providers(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }
        $map = ['bcv' => BcvProvider::class, 'dolarapi' => DolarApiProvider::class];

        return array_values(array_map(fn ($n) => app($map[$n]), array_filter(config('obralia.rates.providers'), fn ($n) => isset($map[$n]))));
    }

    /** @return array{saved: list<array>, errors: list<string>} */
    public function fetchAll(): array
    {
        $saved = [];
        $errors = [];
        $taken = [];
        foreach ($this->providers() as $p) {
            try {
                $quotes = $p->fetch();
                DB::table('rate_fetch_runs')->insert(['provider' => $p->name(), 'ok' => true, 'payload' => json_encode(array_map(fn ($q) => [$q->type, $q->rate, $q->date], $quotes)), 'created_at' => now()]);
                foreach ($quotes as $q) {
                    if (isset($taken[$q->type])) {
                        continue;
                    }
                    $taken[$q->type] = true;
                    $r = $this->storeAutomatic($q);
                    if ($r) {
                        $saved[] = ['type' => $q->type, 'rate' => $q->rate, 'date' => $q->date, 'source' => $q->source];
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = $p->name().': '.$e->getMessage();
                DB::table('rate_fetch_runs')->insert(['provider' => $p->name(), 'ok' => false, 'message' => mb_substr($e->getMessage(), 0, 500), 'payload' => '{}', 'created_at' => now()]);
            }
        }

        return ['saved' => $saved, 'errors' => $errors];
    }

    private function storeAutomatic(RateQuote $q): ?ExchangeRate
    {
        return DB::transaction(function () use ($q) {
            $current = ExchangeRate::where('rate_date', $q->date)->where('rate_type', $q->type)->where('status', 'APPROVED')->lockForUpdate()->first();
            if ($current && $current->source === 'MANUAL') {
                return null;
            }
            if ($current) {
                if (BigDecimal::of($current->rate)->isEqualTo(BigDecimal::of($q->rate))) {
                    return $current;
                }
                $current->fill(['rate' => $q->rate, 'source' => $q->source, 'metadata' => ['raw' => $q->raw, 'updated_from' => $current->rate]])->save();

                return $current;
            }

            return ExchangeRate::create([
                'rate_date' => $q->date, 'rate_type' => $q->type, 'rate' => $q->rate, 'source' => $q->source,
                'status' => 'APPROVED', 'approved_at' => now(), 'metadata' => ['raw' => $q->raw],
            ]);
        });
    }

    /**
     * Última tasa aprobada con fecha valor ≤ $date. El BCV publica la tasa por adelantado (fecha valor del
     * siguiente día hábil); si todavía no hay ninguna anterior (p. ej. instalación nueva) se toma la publicada
     * con fecha valor dentro de los 3 días siguientes.
     */
    public function rateFor(string $type, ?string $date = null): ?ExchangeRate
    {
        $date ??= now()->toDateString();
        $base = fn () => ExchangeRate::where('rate_type', $type)->where('status', 'APPROVED');

        return $base()->where('rate_date', '<=', $date)->orderByDesc('rate_date')->first()
            ?? $base()->where('rate_date', '>', $date)
                ->where('rate_date', '<=', \Illuminate\Support\Carbon::parse($date)->addDays(3)->toDateString())
                ->orderBy('rate_date')->first();
    }

    public function latest(): array
    {
        $out = [];
        foreach (['BCV', 'PARALLEL'] as $t) {
            $r = $this->rateFor($t);
            $out[$t] = $r ? ['rate' => $r->rate, 'date' => $r->rate_date->toDateString(), 'source' => $r->source] : null;
        }

        return $out;
    }

    /**
     * Factor para pasar de $from a $to. USD→VES multiplica por la tasa; VES→USD divide.
     * @return array{factor: BigDecimal, rate: ?ExchangeRate}
     */
    public function factor(string $from, string $to, string $type = 'BCV', ?string $date = null): array
    {
        if ($from === $to) {
            return ['factor' => BigDecimal::one(), 'rate' => null];
        }
        $rate = $this->rateFor($type, $date);
        if (! $rate) {
            throw ApiException::unprocessable('RATE_MISSING', 'No hay tasa '.($type === 'BCV' ? 'BCV' : 'paralela').' registrada para la fecha '.($date ?? now()->toDateString()).'.');
        }
        $r = BigDecimal::of($rate->rate);
        if ($from === 'USD' && $to === 'VES') {
            return ['factor' => $r, 'rate' => $rate];
        }
        if ($from === 'VES' && $to === 'USD') {
            return ['factor' => BigDecimal::one()->dividedBy($r, 12, RoundingMode::HALF_UP), 'rate' => $rate];
        }
        throw ApiException::unprocessable('CURRENCY_UNSUPPORTED', "Conversión {$from}→{$to} no soportada.");
    }

    public function convert(string $amount, string $from, string $to, string $type = 'BCV', ?string $date = null, int $scale = 2): array
    {
        $f = $this->factor($from, $to, $type, $date);

        return [
            'amount' => (string) BigDecimal::of($amount)->multipliedBy($f['factor'])->toScale($scale, RoundingMode::HALF_UP),
            'rate' => $f['rate']?->rate, 'rateDate' => $f['rate']?->rate_date?->toDateString(),
        ];
    }
}
