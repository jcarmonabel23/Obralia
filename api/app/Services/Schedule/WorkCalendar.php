<?php

namespace App\Services\Schedule;

use DateTimeImmutable;

/** Días laborables de una obra, numerados desde 0 = primer día laborable a partir del inicio. */
final class WorkCalendar
{
    /** @var list<string> fecha de cada día laborable, generada a medida que se pide */
    private array $days = [];

    private DateTimeImmutable $cursor;

    private array $week;

    private array $holidays;

    /**
     * @param  list<int>  $week  1 = lunes … 7 = domingo
     * @param  list<string>  $holidays  AAAA-MM-DD
     */
    public function __construct(string $start, array $week, array $holidays = [])
    {
        $this->cursor = new DateTimeImmutable($start.' 00:00:00 UTC');
        $this->week = array_flip(array_map('intval', $week ?: [1, 2, 3, 4, 5]));
        $this->holidays = array_flip($holidays);
    }

    public function dateAt(int $index): string
    {
        while (count($this->days) <= $index) {
            $this->next();
        }

        return $this->days[$index];
    }

    /** Primer día laborable en la fecha dada o después, hasta $max. */
    public function indexFrom(string $date, int $max): int
    {
        $lo = 0;
        $hi = $max;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            $this->dateAt($mid) < $date ? $lo = $mid + 1 : $hi = $mid;
        }

        return $lo;
    }

    private function next(): void
    {
        do {
            $date = $this->cursor->format('Y-m-d');
            $ok = isset($this->week[(int) $this->cursor->format('N')]) && ! isset($this->holidays[$date]);
            $this->cursor = $this->cursor->modify('+1 day');
        } while (! $ok);
        $this->days[] = $date;
    }
}
