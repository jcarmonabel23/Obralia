<?php

namespace App\Services\Rates;

interface RateProvider
{
    public function name(): string;

    /** @return list<RateQuote> */
    public function fetch(): array;
}
