<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

class SummaryService
{
    public function __construct(private RecurrenceService $recurrences) {}

    /**
     * @return array<string, mixed>
     */
    public function forMonth(User $user, CarbonImmutable $month): array
    {
        $this->recurrences->materializeUntil($user, $month->endOfMonth());

        $base = fn () => Transaction::query()->whereBelongsTo($user)->inMonth($month)->personal();

        $totals = $base()
            ->selectRaw('kind, paid, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('kind', 'paid')
            ->get();

        $sum = fn (string $kind, ?bool $paid = null) => $totals
            ->filter(fn ($row) => $row->kind->value === $kind && ($paid === null || (bool) $row->paid === $paid))
            ->sum(fn ($row) => (float) $row->total);

        $income = $sum('income');
        $expense = $sum('expense');

        $byCategory = $base()
            ->where('transactions.kind', 'expense')
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw('transactions.category_id, categories.name, categories.icon, categories.color, SUM(transactions.amount) as total')
            ->groupBy('transactions.category_id', 'categories.name', 'categories.icon', 'categories.color')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'category_id' => $row->category_id,
                'name' => $row->name ?? 'Sem categoria',
                'icon' => $row->icon,
                'color' => $row->color,
                'total' => $this->money($row->total),
            ]);

        $byAccount = $base()
            ->leftJoin('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->selectRaw("transactions.account_id, accounts.name,
                SUM(CASE WHEN transactions.kind = 'income' THEN transactions.amount ELSE 0 END) as income,
                SUM(CASE WHEN transactions.kind = 'expense' THEN transactions.amount ELSE 0 END) as expense")
            ->groupBy('transactions.account_id', 'accounts.name')
            ->get()
            ->map(fn ($row) => [
                'account_id' => $row->account_id,
                'name' => $row->name ?? 'Sem conta',
                'income' => $this->money($row->income),
                'expense' => $this->money($row->expense),
            ]);

        return [
            'month' => $month->format('Y-m'),
            'income' => [
                'total' => $this->money($income),
                'received' => $this->money($sum('income', true)),
                'pending' => $this->money($sum('income', false)),
            ],
            'expense' => [
                'total' => $this->money($expense),
                'paid' => $this->money($sum('expense', true)),
                'pending' => $this->money($sum('expense', false)),
            ],
            'balance' => $this->money($income - $expense),
            'count' => (int) $totals->sum('count'),
            'by_category' => $byCategory->values(),
            'by_account' => $byAccount->values(),
            'third_party' => $this->thirdParty($user, $month),
        ];
    }

    /**
     * Gastos de terceiros do mês, por pessoa: quanto foi gasto e quanto ainda falta devolver.
     *
     * @return array<string, mixed>
     */
    private function thirdParty(User $user, CarbonImmutable $month): array
    {
        $rows = Transaction::query()->whereBelongsTo($user)->inMonth($month)
            ->where('third_party', true)->where('kind', 'expense')
            ->get(['third_party_name', 'amount', 'reimbursed']);

        $people = $rows->groupBy(fn ($t) => $t->third_party_name ?: 'Sem nome')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'total' => $this->money($items->sum(fn ($t) => (float) $t->amount)),
                'pending' => $this->money($items->where('reimbursed', false)->sum(fn ($t) => (float) $t->amount)),
                'count' => $items->count(),
            ])
            ->sortByDesc(fn ($p) => (float) $p['pending'])
            ->values();

        return [
            'total' => $this->money($rows->sum(fn ($t) => (float) $t->amount)),
            'pending' => $this->money($rows->where('reimbursed', false)->sum(fn ($t) => (float) $t->amount)),
            'people' => $people,
        ];
    }

    private function money(float|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
