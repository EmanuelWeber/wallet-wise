<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum Frequency: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    /**
     * Data da n-ésima ocorrência a partir da data inicial (n = 0 é a própria data).
     * Mensal/anual não "transbordam": 31/01 + 1 mês = 28/02 (ou 29), 31/01 + 2 meses = 31/03.
     */
    public function occurrence(CarbonImmutable $start, int $n): CarbonImmutable
    {
        return match ($this) {
            self::Weekly => $start->addWeeks($n),
            self::Monthly => $start->addMonthsNoOverflow($n),
            self::Yearly => $start->addYearsNoOverflow($n),
        };
    }
}
