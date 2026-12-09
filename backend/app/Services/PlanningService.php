<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\BudgetGroup;
use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Planejamento mensal:
 * - tetos de gasto por categoria (aviso em 80% e 100%);
 * - regra 50/30/20 (necessidades / desejos / poupança), com percentuais ajustáveis;
 * - reserva de emergência: N meses do custo de vida médio, comparado ao que está guardado.
 *
 * É uma referência geral de organização financeira, não uma recomendação personalizada.
 */
class PlanningService
{
    public const WARNING_PCT = 80;

    public function __construct(
        private RecurrenceService $recurrences,
        private AccountBalanceService $balances,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forMonth(User $user, CarbonImmutable $month): array
    {
        $this->recurrences->materializeUntil($user, $month->endOfMonth());

        $categories = $this->expenseCategories($user);
        $spent = $this->spentByCategory($user, $month, $month);

        $income = $this->incomeOf($user, $month, $month);
        $incomeBasis = 'month';
        if ($income <= 0) {
            // Sem receitas no mês: usa a média dos 3 meses anteriores como base.
            $income = $this->incomeOf($user, $month->subMonthsNoOverflow(3), $month->subMonthNoOverflow()) / 3;
            $incomeBasis = $income > 0 ? 'average_3_months' : 'none';
        }

        // Categorias com teto/grupo e gasto do mês
        $rows = $categories->map(function (array $c) use ($spent) {
            $value = $spent[$c['id']] ?? 0.0;
            $limit = $c['limit'];
            $pct = $limit ? round($value / $limit * 100, 1) : null;

            return [
                ...$c,
                'limit' => $limit !== null ? $this->money($limit) : null,
                'spent' => $this->money($value),
                'used_pct' => $pct,
                'remaining' => $limit !== null ? $this->money($limit - $value) : null,
                'status' => $pct === null ? 'none' : ($pct >= 100 ? 'exceeded' : ($pct >= self::WARNING_PCT ? 'warning' : 'ok')),
            ];
        })->values();

        // Regra 50/30/20
        $byGroup = ['needs' => 0.0, 'wants' => 0.0, 'savings' => 0.0];
        foreach ($categories as $c) {
            $byGroup[$c['group']] += $spent[$c['id']] ?? 0.0;
        }
        $byGroup['wants'] += $spent[0] ?? 0.0; // sem categoria conta como desejo
        $expenseTotal = array_sum($byGroup);

        $targets = [
            'needs' => $user->plan_needs_pct ?? 50,
            'wants' => $user->plan_wants_pct ?? 30,
            'savings' => $user->plan_savings_pct ?? 20,
        ];
        // Poupança = o que sobrou da receita depois de necessidades e desejos
        // (inclui dinheiro guardado em cofrinhos/CDB e gastos da categoria "Investimento").
        $actual = [
            'needs' => $byGroup['needs'],
            'wants' => $byGroup['wants'],
            'savings' => $income - $byGroup['needs'] - $byGroup['wants'],
        ];

        $groups = collect(BudgetGroup::cases())->map(function (BudgetGroup $g) use ($targets, $actual, $income) {
            $key = $g->value;
            $target = $income * $targets[$key] / 100;
            $actualPct = $income > 0 ? round($actual[$key] / $income * 100, 1) : null;
            $ok = $key === 'savings' ? $actual[$key] >= $target : $actual[$key] <= $target;

            return [
                'group' => $key,
                'label' => $g->label(),
                'target_pct' => $targets[$key],
                'target_amount' => $this->money($target),
                'actual_amount' => $this->money($actual[$key]),
                'actual_pct' => $actualPct,
                'status' => $income <= 0 ? 'none' : ($ok ? 'ok' : 'off'),
            ];
        })->values();

        return [
            'month' => $month->format('Y-m'),
            'income' => $this->money($income),
            'income_basis' => $incomeBasis,
            'expense' => $this->money($expenseTotal),
            'settings' => [
                'needs_pct' => $targets['needs'],
                'wants_pct' => $targets['wants'],
                'savings_pct' => $targets['savings'],
                'emergency_months' => $user->emergency_months ?? 6,
            ],
            'groups' => $groups,
            'categories' => $rows,
            'budget_totals' => [
                'limit' => $this->money($categories->sum(fn ($c) => $c['limit'] ?? 0)),
                'spent_in_budgeted' => $this->money($categories->filter(fn ($c) => $c['limit'] !== null)->sum(fn ($c) => $spent[$c['id']] ?? 0)),
                'exceeded' => $rows->where('status', 'exceeded')->count(),
                'warning' => $rows->where('status', 'warning')->count(),
            ],
            'emergency' => $this->emergency($user, $month, $categories),
        ];
    }

    /**
     * Reserva de emergência: custo de vida médio (necessidades + desejos) dos últimos 6 meses
     * × meses desejados, comparado ao saldo em contas de poupança/investimento.
     *
     * @param  Collection<int, array<string, mixed>>  $categories
     * @return array<string, mixed>
     */
    public function emergency(User $user, CarbonImmutable $month, ?Collection $categories = null): array
    {
        $categories ??= $this->expenseCategories($user);
        $from = $month->subMonthsNoOverflow(6);
        $to = $month->subMonthNoOverflow();

        $savingsIds = $categories->where('group', 'savings')->pluck('id')->all();
        $monthly = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('kind', 'expense')
            ->where('third_party', false)
            ->whereBetween('date', [$from->startOfMonth()->toDateString(), $to->endOfMonth()->toDateString()])
            ->when($savingsIds, fn ($q) => $q->where(fn ($w) => $w->whereNull('category_id')->orWhereNotIn('category_id', $savingsIds)))
            ->get(['amount', 'date'])
            ->groupBy(fn ($r) => substr((string) $r->date, 0, 7))
            ->map(fn ($rows) => $rows->sum(fn ($r) => (float) $r->amount));

        // Média só dos meses com movimento (quem começou a usar o app agora não é penalizado).
        $average = $monthly->count() > 0 ? $monthly->avg() : 0.0;
        $months = $user->emergency_months ?? 6;
        $target = $average * $months;

        $balances = $this->balances->forUser($user);
        $reserved = $user->accounts()
            ->whereIn('type', [AccountType::Savings->value, AccountType::Investment->value])
            ->where('include_in_total', true)
            ->pluck('id')
            ->sum(fn ($id) => max(0, $balances[$id]['balance'] ?? 0));

        return [
            'monthly_cost' => $this->money($average),
            'months_with_data' => $monthly->count(),
            'target_months' => $months,
            'target' => $this->money($target),
            'current' => $this->money($reserved),
            'progress_pct' => $target > 0 ? min(100, round($reserved / $target * 100, 1)) : null,
            'months_covered' => $average > 0 ? round($reserved / $average, 1) : null,
            'missing' => $this->money(max(0, $target - $reserved)),
        ];
    }

    /**
     * Grupo efetivo de uma categoria: o escolhido pelo usuário, o padrão da categoria ou "desejos".
     *
     * @return Collection<int, array{id: int, name: string, icon: ?string, color: ?string, is_system: bool, group: string, limit: ?float}>
     */
    public function expenseCategories(User $user): Collection
    {
        $budgets = Budget::query()->whereBelongsTo($user)->get()->keyBy('category_id');

        return Category::query()->visibleTo($user)
            ->where('kind', 'expense')
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(function (Category $c) use ($budgets) {
                $b = $budgets->get($c->id);

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'icon' => $c->icon,
                    'color' => $c->color,
                    'is_system' => $c->isSystem(),
                    'group' => $b?->group?->value ?? $c->default_group ?? BudgetGroup::Wants->value,
                    'limit' => $b?->limit !== null ? (float) $b->limit : null,
                ];
            });
    }

    /** @return array<int, float> gasto por category_id (0 = sem categoria) */
    public function spentByCategory(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('kind', 'expense')
            ->where('third_party', false)
            ->whereBetween('date', [$from->startOfMonth()->toDateString(), $to->endOfMonth()->toDateString()])
            ->selectRaw('COALESCE(category_id, 0) as cid, SUM(amount) as total')
            ->groupBy('cid')
            ->pluck('total', 'cid')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    private function incomeOf(User $user, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return (float) DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('kind', 'income')
            ->whereBetween('date', [$from->startOfMonth()->toDateString(), $to->endOfMonth()->toDateString()])
            ->sum('amount');
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
