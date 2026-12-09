<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saldo das contas = saldo inicial + receitas − despesas + transferências recebidas − enviadas.
 *
 * - Conta comum: só entram lançamentos marcados como pagos/recebidos (o dinheiro já saiu/entrou).
 * - Cartão de crédito: toda compra até a data entra (vira dívida); o pagamento da fatura é uma
 *   transferência da conta corrente para o cartão, que zera a dívida. Saldo negativo = valor devido.
 *
 * "Previsto" considera tudo que está lançado até a data informada, pago ou não.
 */
class AccountBalanceService
{
    public function __construct(private RecurrenceService $recurrences) {}

    /**
     * @return array<int, array{balance: float, projected: float}>
     */
    public function forUser(User $user, ?CarbonImmutable $projectUntil = null): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $until = ($projectUntil ?? CarbonImmutable::today()->endOfMonth())->toDateString();
        $this->recurrences->materializeUntil($user, CarbonImmutable::parse($until));

        /** @var Collection<int, Account> $accounts */
        $accounts = $user->accounts()->get(['id', 'type', 'initial_balance']);
        $result = $accounts->mapWithKeys(fn (Account $a) => [$a->id => [
            'balance' => (float) $a->initial_balance,
            'projected' => (float) $a->initial_balance,
        ]])->all();
        $isCard = $accounts->mapWithKeys(fn (Account $a) => [$a->id => $a->type === AccountType::CreditCard])->all();

        $rows = DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereNotNull('account_id')
            ->selectRaw('account_id, kind, paid,
                SUM(CASE WHEN date <= ? THEN amount ELSE 0 END) as until_today,
                SUM(CASE WHEN date <= ? THEN amount ELSE 0 END) as until_projection,
                SUM(amount) as total', [$today, $until])
            ->groupBy('account_id', 'kind', 'paid')
            ->get();

        foreach ($rows as $row) {
            if (! isset($result[$row->account_id])) {
                continue;
            }
            $sign = $row->kind === 'income' ? 1 : -1;
            $card = $isCard[$row->account_id];

            // Saldo atual: conta comum usa o que foi pago (em qualquer data); cartão usa as compras até hoje.
            $current = $card ? (float) $row->until_today : ((bool) $row->paid ? (float) $row->total : 0.0);
            $result[$row->account_id]['balance'] += $sign * $current;
            $result[$row->account_id]['projected'] += $sign * (float) $row->until_projection;
        }

        $transfers = DB::table('transfers')
            ->where('user_id', $user->id)
            ->selectRaw('from_account_id, to_account_id,
                SUM(CASE WHEN date <= ? THEN amount ELSE 0 END) as until_today,
                SUM(CASE WHEN date <= ? THEN amount ELSE 0 END) as until_projection', [$today, $until])
            ->groupBy('from_account_id', 'to_account_id')
            ->get();

        foreach ($transfers as $t) {
            foreach ([[$t->from_account_id, -1], [$t->to_account_id, 1]] as [$id, $sign]) {
                if (isset($result[$id])) {
                    $result[$id]['balance'] += $sign * (float) $t->until_today;
                    $result[$id]['projected'] += $sign * (float) $t->until_projection;
                }
            }
        }

        return array_map(fn ($v) => ['balance' => round($v['balance'], 2), 'projected' => round($v['projected'], 2)], $result);
    }
}
