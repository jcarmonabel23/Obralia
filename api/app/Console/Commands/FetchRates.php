<?php

namespace App\Console\Commands;

use App\Services\Rates\RateService;
use Illuminate\Console\Command;

class FetchRates extends Command
{
    protected $signature = 'obralia:fetch-rates';

    protected $description = 'Consulta las tasas BCV y paralela y las registra';

    public function handle(RateService $rates): int
    {
        $res = $rates->fetchAll();
        foreach ($res['saved'] as $s) {
            $this->info("{$s['type']} {$s['date']}: {$s['rate']} ({$s['source']})");
        }
        foreach ($res['errors'] as $e) {
            $this->warn($e);
        }

        return $res['saved'] ? self::SUCCESS : self::FAILURE;
    }
}
