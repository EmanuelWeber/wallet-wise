<?php

namespace App\Services;

use App\Models\Recurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecurrenceService
{
    /** Limite de segurança: nunca gera além disso numa chamada. */
    private const MAX_OCCURRENCES_PER_RUN = 1000;

    /**
     * Cria a recorrência e já gera os lançamentos até o fim do mês corrente
     * (ou até a data inicial, se ela for no futuro).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Recurrence
    {
        return DB::transaction(function () use ($user, $data) {
            /** @var Recurrence $recurrence */
            $recurrence = $user->recurrences()->create($data);

            $until = CarbonImmutable::today()->endOfMonth();
            if ($recurrence->start_date->greaterThan($until)) {
                $until = $recurrence->start_date;
            }

            $this->materialize($recurrence, $until, firstPaid: (bool) ($data['paid'] ?? false));

            return $recurrence;
        });
    }

    /** Gera os lançamentos de todas as recorrências do usuário até a data. */
    public function materializeUntil(User $user, CarbonImmutable $until): void
    {
        $user->recurrences()
            ->where('start_date', '<=', $until->toDateString())
            // ainda falta gerar algo até $until...
            ->where(fn ($q) => $q->whereNull('generated_until')->orWhere('generated_until', '<', $until->toDateString()))
            // ...e a recorrência não terminou antes do que já foi gerado
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereNull('generated_until')->orWhereColumn('generated_until', '<', 'end_date'))
            ->each(fn (Recurrence $r) => $this->materialize($r, $until));
    }

    /**
     * Gera as ocorrências que faltam até $until. Idempotente: `generated_until`
     * guarda a última ocorrência gerada, então ocorrências excluídas pelo usuário
     * não voltam a aparecer.
     */
    public function materialize(Recurrence $recurrence, CarbonImmutable $until, bool $firstPaid = false): void
    {
        if ($recurrence->end_date && $recurrence->end_date->lessThan($until)) {
            $until = $recurrence->end_date;
        }

        DB::transaction(function () use ($recurrence, $until, $firstPaid) {
            $start = $recurrence->start_date;
            $lastGenerated = $recurrence->generated_until;

            for ($n = 0; $n < self::MAX_OCCURRENCES_PER_RUN; $n++) {
                $date = $recurrence->frequency->occurrence($start, $n);

                if ($date->greaterThan($until)) {
                    break;
                }
                if ($lastGenerated && $date->lessThanOrEqualTo($lastGenerated)) {
                    continue;
                }

                $recurrence->user->transactions()->create([
                    'recurrence_id' => $recurrence->id,
                    'kind' => $recurrence->kind,
                    'description' => $recurrence->description,
                    'amount' => $recurrence->amount,
                    'date' => $date->toDateString(),
                    'category_id' => $recurrence->category_id,
                    'account_id' => $recurrence->account_id,
                    'third_party' => (bool) $recurrence->third_party,
                    'third_party_name' => $recurrence->third_party_name,
                    'paid' => $firstPaid && $n === 0,
                ]);

                $lastGenerated = $date;
            }

            if ($lastGenerated && (! $recurrence->generated_until || ! $lastGenerated->equalTo($recurrence->generated_until))) {
                $recurrence->forceFill(['generated_until' => $lastGenerated])->save();
            }
        });
    }
}
