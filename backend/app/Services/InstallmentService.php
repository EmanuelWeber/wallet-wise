<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InstallmentService
{
    /**
     * Divide o valor total em N parcelas mensais. Os centavos que sobram da divisão
     * vão para a 1ª parcela, então a soma é sempre exatamente o total.
     *
     * @param  array<string, mixed>  $data  dados validados do lançamento (amount = valor total)
     * @return Collection<int, Transaction>
     */
    public function create(User $user, array $data, int $installments): Collection
    {
        $totalCents = (int) round(((float) $data['amount']) * 100);
        $baseCents = intdiv($totalCents, $installments);
        $firstCents = $baseCents + ($totalCents - $baseCents * $installments);
        $start = CarbonImmutable::parse($data['date']);
        $group = (string) Str::uuid();

        return DB::transaction(function () use ($user, $data, $installments, $baseCents, $firstCents, $start, $group) {
            $created = collect();

            for ($i = 0; $i < $installments; $i++) {
                $cents = $i === 0 ? $firstCents : $baseCents;

                $created->push($user->transactions()->create([
                    ...$data,
                    'amount' => number_format($cents / 100, 2, '.', ''),
                    'date' => $start->addMonthsNoOverflow($i)->toDateString(),
                    // só a 1ª parcela herda o "pago" informado; as futuras começam em aberto
                    'paid' => $i === 0 ? ($data['paid'] ?? false) : false,
                    'installment_group' => $group,
                    'installment_number' => $i + 1,
                    'installment_total' => $installments,
                ]));
            }

            return $created;
        });
    }
}
