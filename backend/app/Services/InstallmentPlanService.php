<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Visão das compras parceladas: cada grupo de parcelas (installment_group) vira um "parcelamento"
 * com quantas parcelas já foram pagas, quanto falta e quando vence a próxima.
 */
class InstallmentPlanService
{
    /**
     * @param  'open'|'finished'|'all'  $status
     * @return array{plans: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function list(User $user, string $status = 'open'): array
    {
        $today = CarbonImmutable::today();

        /** @var Collection<string, Collection<int, Transaction>> $groups */
        $groups = $user->transactions()
            ->whereNotNull('installment_group')
            ->with(['category', 'account'])
            ->orderBy('installment_number')
            ->get()
            ->groupBy('installment_group');

        $plans = $groups->map(fn (Collection $items) => $this->plan($items, $today))
            ->filter(fn (array $p) => $status === 'all' || ($status === 'finished') === ($p['status'] === 'finished'))
            ->sortBy([['status', 'asc'], ['next_date', 'asc'], ['last_date', 'desc']])
            ->values();

        $open = $plans->where('status', '!=', 'finished');
        $thisMonth = $today->format('Y-m');

        return [
            'plans' => $plans->all(),
            'totals' => [
                'open_count' => $open->count(),
                'remaining' => $this->money($open->sum(fn ($p) => (float) $p['remaining_amount'])),
                // compromisso mensal: parcelas a pagar que vencem neste mês
                'this_month' => $this->money($groups->flatten()->filter(
                    fn (Transaction $t) => ! $t->paid && $t->date->format('Y-m') === $thisMonth
                )->sum(fn (Transaction $t) => (float) $t->amount)),
                'ending_this_month' => $open->where('ends_this_month', true)->count(),
            ],
        ];
    }

    /**
     * Marca como pagas todas as parcelas restantes do grupo (quitação/antecipação).
     */
    public function settle(User $user, string $group): int
    {
        return $user->transactions()->where('installment_group', $group)->where('paid', false)->update(['paid' => true]);
    }

    /**
     * @param  Collection<int, Transaction>  $items
     * @return array<string, mixed>
     */
    private function plan(Collection $items, CarbonImmutable $today): array
    {
        /** @var Transaction $first */
        $first = $items->sortBy('installment_number')->first();
        $last = $items->sortBy('installment_number')->last();
        $unpaid = $items->where('paid', false)->sortBy('date');
        $next = $unpaid->first();
        // Se a primeira parcela registrada não é a nº 1, as anteriores contam como já pagas, com o valor da última.
        $before = max(0, (int) $first->installment_number - 1);
        $total = $items->sum(fn (Transaction $t) => (float) $t->amount) + $before * (float) $last->amount;
        $remaining = $unpaid->sum(fn (Transaction $t) => (float) $t->amount);

        return [
            'group' => $first->installment_group,
            'description' => $first->description,
            'kind' => $first->kind,
            'category' => $first->category?->only(['id', 'name', 'icon', 'color']),
            'account' => $first->account?->only(['id', 'name', 'type']),
            'installments_total' => (int) $first->installment_total,
            'installments_paid' => $before + $items->where('paid', true)->count(),
            'installment_amount' => $this->money((float) $last->amount),
            'total_amount' => $this->money($total),
            'paid_amount' => $this->money($total - $remaining),
            'remaining_amount' => $this->money($remaining),
            'first_date' => $items->min(fn (Transaction $t) => $t->date->toDateString()),
            'last_date' => $items->max(fn (Transaction $t) => $t->date->toDateString()),
            'next_date' => $next?->date->toDateString(),
            'next_number' => $next?->installment_number,
            'next_transaction_id' => $next?->id,
            'overdue' => $next !== null && $next->date->lt($today),
            'ends_this_month' => $last->date->format('Y-m') === $today->format('Y-m'),
            'status' => $unpaid->isEmpty() ? 'finished' : 'open',
        ];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
