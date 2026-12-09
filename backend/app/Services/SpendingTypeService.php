<?php

namespace App\Services;

use App\Enums\Frequency;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Muda o "tipo de gasto" de um lançamento: único, recorrente (conta fixa) ou parcelado.
 *
 * Regras:
 * - único → parcelado: o lançamento vira a parcela `current` de `total`; as seguintes são criadas mês a mês,
 *   em aberto. O valor informado pode ser o de cada parcela ou o total da compra (dividido como no cadastro:
 *   centavos que sobram ficam na 1ª parcela). Parcelas anteriores à atual são consideradas já pagas.
 * - único → recorrente: cria a recorrência a partir da data do lançamento, que vira a 1ª ocorrência.
 * - recorrente → único: encerra a recorrência nesta data; ocorrências futuras em aberto são removidas
 *   (as já pagas ficam como histórico).
 * - parcelado → único: só se nenhuma parcela foi paga (a compra foi à vista): as parcelas viram um único
 *   lançamento com o valor total, na data da 1ª parcela. Com parcelas pagas, use "Quitar".
 * - recorrente ↔ parcelado: passe por "único" antes.
 */
class SpendingTypeService
{
    public function __construct(private RecurrenceService $recurrences) {}

    public function typeOf(Transaction $t): string
    {
        return match (true) {
            $t->installment_group !== null => 'installments',
            $t->recurrence_id !== null => 'recurring',
            default => 'single',
        };
    }

    /**
     * @param  array{type: string, installments?: int, current?: int, amount_is?: string, frequency?: string, end_date?: ?string}  $data
     */
    public function change(User $user, Transaction $t, array $data): Transaction
    {
        $from = $this->typeOf($t);
        $to = $data['type'];
        if ($from === $to) {
            return $t;
        }
        if ($from !== 'single' && $to !== 'single') {
            $this->fail('Para trocar entre recorrente e parcelado, transforme em gasto único antes.');
        }

        return DB::transaction(fn () => match ("{$from}>{$to}") {
            'single>installments' => $this->toInstallments($user, $t, (int) $data['installments'], (int) ($data['current'] ?? 1), $data['amount_is'] ?? 'installment'),
            'single>recurring' => $this->toRecurring($user, $t, $data['frequency'] ?? Frequency::Monthly->value, $data['end_date'] ?? null),
            'recurring>single' => $this->recurringToSingle($t),
            'installments>single' => $this->installmentsToSingle($user, $t),
        });
    }

    private function toInstallments(User $user, Transaction $t, int $total, int $current, string $amountIs): Transaction
    {
        if ($total < 2 || $total > 120) {
            $this->fail('O parcelamento deve ter de 2 a 120 parcelas.', 'installments');
        }
        if ($current < 1 || $current > $total) {
            $this->fail("A parcela atual deve estar entre 1 e {$total}.", 'current');
        }

        // valor de cada parcela, em centavos (a 1ª leva os centavos que sobram da divisão)
        $cents = (int) round((float) $t->amount * 100);
        if ($amountIs === 'total') {
            $base = intdiv($cents, $total);
            $first = $base + ($cents - $base * $total);
        } else {
            $base = $first = $cents;
        }
        if ($base < 1) {
            $this->fail('O valor fica menor que R$ 0,01 por parcela.', 'installments');
        }

        $group = (string) Str::uuid();
        $start = $t->date;
        $t->update([
            'amount' => $this->money(($current === 1 ? $first : $base) / 100),
            'installment_group' => $group,
            'installment_number' => $current,
            'installment_total' => $total,
        ]);

        for ($n = $current + 1; $n <= $total; $n++) {
            $user->transactions()->create([
                'kind' => $t->kind,
                'description' => $t->description,
                'amount' => $this->money($base / 100),
                'date' => $start->addMonthsNoOverflow($n - $current)->toDateString(),
                'category_id' => $t->category_id,
                'account_id' => $t->account_id,
                'notes' => $t->notes,
                'third_party' => $t->third_party,
                'third_party_name' => $t->third_party_name,
                'paid' => false,
                'installment_group' => $group,
                'installment_number' => $n,
                'installment_total' => $total,
            ]);
        }

        return $t->refresh();
    }

    private function toRecurring(User $user, Transaction $t, string $frequency, ?string $endDate): Transaction
    {
        if (! Frequency::tryFrom($frequency)) {
            $this->fail('Frequência inválida.', 'frequency');
        }
        if ($endDate !== null && $endDate < $t->date->toDateString()) {
            $this->fail('A data final deve ser depois do lançamento.', 'end_date');
        }

        $recurrence = $user->recurrences()->create([
            'kind' => $t->kind,
            'description' => $t->description,
            'amount' => $t->amount,
            'category_id' => $t->category_id,
            'account_id' => $t->account_id,
            'third_party' => $t->third_party,
            'third_party_name' => $t->third_party_name,
            'frequency' => $frequency,
            'start_date' => $t->date,
            'end_date' => $endDate,
            'generated_until' => $t->date,
        ]);
        $t->update(['recurrence_id' => $recurrence->id]);

        // gera as próximas ocorrências até o fim do mês atual (ou a data do lançamento, se for futura)
        $until = CarbonImmutable::today()->endOfMonth();
        $this->recurrences->materializeUntil($user, $t->date->greaterThan($until) ? $t->date : $until);

        return $t->refresh();
    }

    private function recurringToSingle(Transaction $t): Transaction
    {
        $recurrence = $t->recurrence;
        $recurrence->transactions()
            ->where('date', '>', $t->date->toDateString())
            ->where('paid', false)
            ->delete();
        $recurrence->update(['end_date' => $t->date, 'generated_until' => $t->date]);
        $t->update(['recurrence_id' => null]);

        return $t->refresh();
    }

    private function installmentsToSingle(User $user, Transaction $t): Transaction
    {
        $items = $user->transactions()->where('installment_group', $t->installment_group)->orderBy('installment_number')->get();
        if ($items->contains('paid', true)) {
            $this->fail('Já há parcelas pagas. Para encerrar o parcelamento, use "Quitar" na tela de Parcelamentos.');
        }

        $first = $items->first();
        $total = $items->sum(fn ($i) => (float) $i->amount);
        $user->transactions()->where('installment_group', $t->installment_group)->whereKeyNot($first->id)->delete();
        $first->update([
            'amount' => $this->money($total),
            'installment_group' => null,
            'installment_number' => null,
            'installment_total' => null,
        ]);

        return $first->refresh();
    }

    private function fail(string $message, string $field = 'type'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
