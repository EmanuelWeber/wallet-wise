<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Relatórios por período (intervalo de meses fechado: from..to).
 */
class ReportService
{
    public function __construct(private RecurrenceService $recurrences) {}

    /**
     * Distribuição de um tipo (despesa/receita) no período: por categoria (com % e
     * comparação com o período anterior de mesmo tamanho), por conta e maiores lançamentos.
     *
     * @return array<string, mixed>
     */
    public function distribution(User $user, CarbonImmutable $from, CarbonImmutable $to, string $kind): array
    {
        $this->recurrences->materializeUntil($user, $to->endOfMonth());

        $months = $this->monthCount($from, $to);
        $prevFrom = $from->subMonthsNoOverflow($months);
        $prevTo = $from->subMonthNoOverflow();

        $current = $this->byCategory($user, $from, $to, $kind);
        $previous = $this->byCategory($user, $prevFrom, $prevTo, $kind)->keyBy(fn ($row) => $row['category_id'] ?? 0);

        $total = $current->sum('raw');
        $previousTotal = $previous->sum('raw');

        $categories = $current->map(function (array $row) use ($total, $previous, $months) {
            $prev = $previous->get($row['category_id'] ?? 0)['raw'] ?? 0.0;

            return [
                'category_id' => $row['category_id'],
                'name' => $row['name'],
                'icon' => $row['icon'],
                'color' => $row['color'],
                'total' => $this->money($row['raw']),
                'count' => $row['count'],
                'share' => $total > 0 ? round($row['raw'] / $total * 100, 1) : 0.0,
                'monthly_average' => $this->money($row['raw'] / $months),
                'previous_total' => $this->money($prev),
                'change' => $prev > 0 ? round(($row['raw'] - $prev) / $prev * 100, 1) : null,
            ];
        });

        $byAccount = $this->base($user, $from, $to)
            ->where('transactions.kind', $kind)
            ->leftJoin('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->selectRaw('transactions.account_id, accounts.name, SUM(transactions.amount) as total, COUNT(*) as count')
            ->groupBy('transactions.account_id', 'accounts.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'account_id' => $row->account_id,
                'name' => $row->name ?? 'Sem conta',
                'total' => $this->money($row->total),
                'count' => (int) $row->count,
                'share' => $total > 0 ? round((float) $row->total / $total * 100, 1) : 0.0,
            ]);

        $top = $this->base($user, $from, $to)
            ->where('transactions.kind', $kind)
            ->with('category:id,name,icon,color')
            ->orderByDesc('amount')
            ->orderBy('date')
            ->limit(10)
            ->get()
            ->map(fn (Transaction $t) => [
                'id' => $t->id,
                'description' => $t->description,
                'amount' => $this->money($t->amount),
                'date' => $t->date->toDateString(),
                'category' => $t->category?->only(['id', 'name', 'icon', 'color']),
            ]);

        return [
            'kind' => $kind,
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'months' => $months,
            'total' => $this->money($total),
            'monthly_average' => $this->money($total / $months),
            'previous_total' => $this->money($previousTotal),
            'change' => $previousTotal > 0 ? round(($total - $previousTotal) / $previousTotal * 100, 1) : null,
            'by_category' => $categories->values(),
            'by_account' => $byAccount->values(),
            'top' => $top->values(),
        ];
    }

    /**
     * Visão completa do período: série mensal (receitas, despesas, saldo, acumulado)
     * e matriz categoria × mês das despesas e receitas.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->recurrences->materializeUntil($user, $to->endOfMonth());

        $monthKeys = [];
        for ($m = $from; $m <= $to; $m = $m->addMonthNoOverflow()) {
            $monthKeys[] = $m->format('Y-m');
        }

        // Agrupa por mês em PHP: evita SQL específico de banco (strftime x DATE_FORMAT).
        $rows = $this->base($user, $from, $to)
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->get([
                'transactions.kind', 'transactions.amount', 'transactions.date', 'transactions.paid',
                'transactions.category_id', 'categories.name as category_name',
                'categories.icon as category_icon', 'categories.color as category_color',
            ]);

        $series = [];
        $running = 0.0;
        foreach ($monthKeys as $key) {
            $inMonth = $rows->filter(fn ($r) => $r->date->format('Y-m') === $key);
            $income = $inMonth->filter(fn ($r) => $r->kind->value === 'income')->sum(fn ($r) => (float) $r->amount);
            $expense = $inMonth->filter(fn ($r) => $r->kind->value === 'expense')->sum(fn ($r) => (float) $r->amount);
            $expensePaid = $inMonth->filter(fn ($r) => $r->kind->value === 'expense' && $r->paid)->sum(fn ($r) => (float) $r->amount);
            $running += $income - $expense;

            $series[] = [
                'month' => $key,
                'income' => $this->money($income),
                'expense' => $this->money($expense),
                'expense_paid' => $this->money($expensePaid),
                'balance' => $this->money($income - $expense),
                'cumulative' => $this->money($running),
                'savings_rate' => $income > 0 ? round(($income - $expense) / $income * 100, 1) : null,
            ];
        }

        $income = $rows->filter(fn ($r) => $r->kind->value === 'income')->sum(fn ($r) => (float) $r->amount);
        $expense = $rows->filter(fn ($r) => $r->kind->value === 'expense')->sum(fn ($r) => (float) $r->amount);
        $count = count($monthKeys);

        return [
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'months' => $monthKeys,
            'totals' => [
                'income' => $this->money($income),
                'expense' => $this->money($expense),
                'balance' => $this->money($income - $expense),
                'monthly_income' => $this->money($income / $count),
                'monthly_expense' => $this->money($expense / $count),
                'savings_rate' => $income > 0 ? round(($income - $expense) / $income * 100, 1) : null,
                'count' => $rows->count(),
            ],
            'series' => $series,
            'categories' => [
                'expense' => $this->matrix($rows, 'expense', $monthKeys),
                'income' => $this->matrix($rows, 'income', $monthKeys),
            ],
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $rows
     * @param  list<string>  $monthKeys
     * @return list<array<string, mixed>>
     */
    private function matrix(Collection $rows, string $kind, array $monthKeys): array
    {
        return $rows
            ->filter(fn ($r) => $r->kind->value === $kind)
            ->groupBy(fn ($r) => $r->category_id ?? 0)
            ->map(function (Collection $group) use ($monthKeys) {
                $first = $group->first();
                $values = [];
                foreach ($monthKeys as $key) {
                    $values[] = $this->money($group->filter(fn ($r) => $r->date->format('Y-m') === $key)->sum(fn ($r) => (float) $r->amount));
                }
                $total = $group->sum(fn ($r) => (float) $r->amount);

                return [
                    'category_id' => $first->category_id,
                    'name' => $first->category_name ?? 'Sem categoria',
                    'icon' => $first->category_icon,
                    'color' => $first->category_color,
                    'values' => $values,
                    'total' => $this->money($total),
                    'monthly_average' => $this->money($total / count($monthKeys)),
                    '_raw' => $total,
                ];
            })
            ->sortByDesc('_raw')
            ->map(fn (array $row) => collect($row)->except('_raw')->all())
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{category_id: int|null, name: string, icon: string|null, color: string|null, raw: float, count: int}>
     */
    private function byCategory(User $user, CarbonImmutable $from, CarbonImmutable $to, string $kind): Collection
    {
        return $this->base($user, $from, $to)
            ->where('transactions.kind', $kind)
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw('transactions.category_id, categories.name, categories.icon, categories.color, SUM(transactions.amount) as total, COUNT(*) as count')
            ->groupBy('transactions.category_id', 'categories.name', 'categories.icon', 'categories.color')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'category_id' => $row->category_id,
                'name' => $row->name ?? 'Sem categoria',
                'icon' => $row->icon,
                'color' => $row->color,
                'raw' => (float) $row->total,
                'count' => (int) $row->count,
            ]);
    }

    /** @return Builder<Transaction> */
    private function base(User $user, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Transaction::query()
            ->whereBelongsTo($user)
            ->personal()
            ->whereBetween('transactions.date', [$from->startOfMonth()->toDateString(), $to->endOfMonth()->toDateString()]);
    }

    private function monthCount(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
    }

    private function money(float|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
