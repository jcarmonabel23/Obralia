<?php

namespace App\Services\Rates;

/** Tasa obtenida de una fuente: bolívares por 1 USD. */
final class RateQuote
{
    public function __construct(
        public readonly string $type,    // BCV | PARALLEL
        public readonly string $rate,    // decimal como texto
        public readonly string $date,    // Y-m-d (fecha valor)
        public readonly string $source,  // BCV | DOLARAPI
        public readonly array $raw = [],
    ) {}
}
