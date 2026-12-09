<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateRecurrences extends Command
{
    protected $signature = 'recurrences:generate';

    protected $description = 'Gera os lançamentos das recorrências até o fim do mês atual';

    public function handle(RecurrenceService $recurrences): int
    {
        $until = CarbonImmutable::today()->endOfMonth();

        User::query()->whereHas('recurrences')->each(
            fn (User $user) => $recurrences->materializeUntil($user, $until)
        );

        $this->info("Recorrências geradas até {$until->toDateString()}.");

        return self::SUCCESS;
    }
}
