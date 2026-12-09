<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "Assistente Wise": dicas geradas por regras a partir dos dados do usuário.
 * Não usa IA nem serviços externos (funciona offline e sem custo); os textos variam
 * para soar naturais. Cada dica tem severidade (alert > warning > info > good).
 */
class AssistantService
{
    private const SEVERITY_ORDER = ['alert' => 0, 'warning' => 1, 'info' => 2, 'good' => 3];

    private CarbonImmutable $today;

    public function __construct(
        private RecurrenceService $recurrences,
        private PlanningService $planning,
        private InstallmentPlanService $installments,
        private CreditCardInvoiceService $invoices,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forMonth(User $user, CarbonImmutable $month): array
    {
        $this->today = CarbonImmutable::today();
        $this->recurrences->materializeUntil($user, $month->endOfMonth());

        $isCurrent = $month->isSameMonth($this->today);
        $tx = $user->transactions()->inMonth($month)->personal()->with('category')->get();
        $expenses = $tx->where('kind.value', 'expense');
        $incomes = $tx->where('kind.value', 'income');
        $income = $incomes->sum(fn ($t) => (float) $t->amount);
        $expense = $expenses->sum(fn ($t) => (float) $t->amount);

        $plan = $this->planning->forMonth($user, $month);
        $history = $this->categoryHistory($user, $month);
        $historyTotal = (float) collect($history)->sum('average');
        $projection = $isCurrent ? $this->projection($expenses, $income, $month, $historyTotal) : null;

        $insights = collect();

        if ($tx->isEmpty() && ! $user->transactions()->exists()) {
            $insights->push($this->insight('welcome', 'info', 'sparkles', 'Vamos começar?',
                'Registre seus gastos e receitas — ou importe uma planilha — e eu passo a acompanhar seu mês e sugerir ajustes.',
                ['label' => 'Importar planilha', 'route' => '/import']));
        }

        $this->overdue($user, $insights);
        $this->dueSoon($user, $insights);
        $this->cards($user, $insights);
        $this->budgets($plan, $insights);
        $this->categoryTrends($expenses, $history, $insights, $month);
        if ($projection) {
            $this->projectionInsight($projection, $insights, $month);
        }
        $this->installmentsEnding($user, $insights, $month);
        $this->savingsRate($plan, $insights, $month);
        $this->reserve($plan['emergency'], $insights);
        $this->pendingIncome($incomes, $insights);
        $this->thirdPartyOwed($user, $insights);
        $this->uncategorized($expenses, $insights);

        $insights = $insights
            ->sortBy(fn ($i) => self::SEVERITY_ORDER[$i['severity']])
            ->values();

        return [
            'month' => $month->format('Y-m'),
            'greeting' => $this->greeting($user),
            'headline' => $this->headline($income, $expense, $projection, $insights),
            'insights' => $insights->all(),
            'answers' => $this->answers($user, $month, $income, $expense, $expenses, $history, $plan, $projection),
            'categories' => $this->categoryFacts($expenses, $history),
        ];
    }

    // ------------------------------------------------------------------ regras

    private function overdue(User $user, Collection $insights): void
    {
        $late = $user->transactions()->where('kind', 'expense')->where('paid', false)
            ->where('date', '<', $this->today->toDateString())
            ->where('date', '>=', $this->today->subDays(60)->toDateString())
            ->where(fn ($q) => $q->whereNull('account_id')->orWhereHas('account', fn ($a) => $a->where('type', '!=', AccountType::CreditCard->value)))
            ->get();
        if ($late->isEmpty()) {
            return;
        }
        $total = $late->sum(fn ($t) => (float) $t->amount);
        $insights->push($this->insight('overdue', 'alert', 'triangle-alert',
            $late->count() === 1 ? 'Uma conta vencida' : "{$late->count()} contas vencidas",
            $late->count() === 1
                ? "\"{$late->first()->description}\" ({$this->brl($total)}) venceu em {$this->shortDate($late->first()->date)} e ainda não foi marcada como paga."
                : "Somam {$this->brl($total)} e ainda não foram marcadas como pagas. Se já pagou, é só marcar — assim seu saldo fica certinho.",
            ['label' => 'Ver lançamentos', 'route' => '/transactions']));
    }

    private function dueSoon(User $user, Collection $insights): void
    {
        $soon = $user->transactions()->where('kind', 'expense')->where('paid', false)
            ->whereBetween('date', [$this->today->toDateString(), $this->today->addDays(3)->toDateString()])
            ->where(fn ($q) => $q->whereNull('account_id')->orWhereHas('account', fn ($a) => $a->where('type', '!=', AccountType::CreditCard->value)))
            ->orderBy('date')->get();
        if ($soon->isEmpty()) {
            return;
        }
        $names = $soon->take(3)->pluck('description')->implode(', ');
        $insights->push($this->insight('due-soon', 'warning', 'calendar-clock',
            'Vencendo nos próximos dias',
            "{$names}".($soon->count() > 3 ? ' e mais '.($soon->count() - 3) : '')." — total de {$this->brl($soon->sum(fn ($t) => (float) $t->amount))} até {$this->shortDate($this->today->addDays(3))}.",
            ['label' => 'Ver contas a pagar', 'route' => '/transactions']));
    }

    private function cards(User $user, Collection $insights): void
    {
        $cards = $user->accounts()->where('type', AccountType::CreditCard->value)
            ->whereNull('archived_at')->whereNotNull('closing_day')->whereNotNull('due_day')->get();

        foreach ($cards as $card) {
            /** @var Account $card */
            $current = $this->invoices->dueMonthFor($card, $this->today);
            // fatura fechada aguardando pagamento (mês anterior ao da fatura aberta)
            $closed = $this->invoices->show($card, $current->subMonthNoOverflow(), false);
            if (in_array($closed['status'], ['closed', 'overdue'], true)) {
                $due = CarbonImmutable::parse($closed['due_date']);
                $days = (int) $this->today->diffInDays($due, false);
                $insights->push($this->insight("card-due-{$card->id}", $closed['status'] === 'overdue' ? 'alert' : 'warning', 'credit-card',
                    $closed['status'] === 'overdue' ? "Fatura do {$card->name} atrasada" : "Fatura do {$card->name} fechada",
                    $closed['status'] === 'overdue'
                        ? "A fatura de {$this->brl((float) $closed['remaining'])} venceu em {$this->shortDate($due)}. Pague o quanto antes para evitar juros do rotativo."
                        : "Valor de {$this->brl((float) $closed['remaining'])}, vence ".($days === 0 ? 'hoje' : ($days === 1 ? 'amanhã' : "em {$days} dias ({$this->shortDate($due)})")).'.',
                    ['label' => 'Ver fatura', 'route' => "/accounts/{$card->id}/invoices"]));
            }

            $open = $this->invoices->show($card, $current, false);
            $closing = CarbonImmutable::parse($open['closing_date']);
            $toClose = (int) $this->today->diffInDays($closing, false);
            if ($open['status'] === 'open' && $toClose <= 3 && (float) $open['total'] > 0) {
                $insights->push($this->insight("card-closing-{$card->id}", 'info', 'credit-card',
                    "Fatura do {$card->name} fecha ".($toClose <= 0 ? 'hoje' : "em {$toClose} dia".($toClose > 1 ? 's' : '')),
                    "Está em {$this->brl((float) $open['total'])}. Compras feitas depois do fechamento só entram na fatura seguinte.",
                    ['label' => 'Ver fatura', 'route' => "/accounts/{$card->id}/invoices"]));
            }

            if ($card->credit_limit && (float) $card->credit_limit > 0) {
                $used = (float) $open['total'];
                $pct = $used / (float) $card->credit_limit * 100;
                if ($pct >= 80) {
                    $insights->push($this->insight("card-limit-{$card->id}", 'warning', 'gauge',
                        "Limite do {$card->name} quase no fim",
                        'A fatura atual já usa '.$this->pct($pct)." do limite de {$this->brl((float) $card->credit_limit)}.",
                        ['label' => 'Ver fatura', 'route' => "/accounts/{$card->id}/invoices"]));
                }
            }
        }
    }

    /** @param array<string, mixed> $plan */
    private function budgets(array $plan, Collection $insights): void
    {
        foreach ($plan['categories'] as $c) {
            if ($c['status'] === 'exceeded') {
                $over = (float) $c['spent'] - (float) $c['limit'];
                $insights->push($this->insight("budget-{$c['id']}", 'alert', 'octagon-alert',
                    "Teto de {$c['name']} estourado",
                    "Você já gastou {$this->brl((float) $c['spent'])} de {$this->brl((float) $c['limit'])} — {$this->brl($over)} acima do planejado.",
                    ['label' => 'Ver planejamento', 'route' => '/planning']));
            } elseif ($c['status'] === 'warning') {
                $insights->push($this->insight("budget-{$c['id']}", 'warning', 'gauge',
                    "{$c['name']}: ".$this->pct($c['used_pct']).' do teto',
                    "Restam {$this->brl((float) $c['remaining'])} para o mês. ".$this->pick(['Vale segurar um pouco.', 'Bom momento para frear.', 'Fica de olho nos próximos gastos.'], $c['id']),
                    ['label' => 'Ver planejamento', 'route' => '/planning']));
            }
        }
    }

    /**
     * Compara o gasto de cada categoria no mês com a média dos 3 meses anteriores.
     *
     * @param  Collection<int, Transaction>  $expenses
     * @param  array<int, array{name: string, average: float, months: int}>  $history
     */
    private function categoryTrends(Collection $expenses, array $history, Collection $insights, CarbonImmutable $month): void
    {
        $isCurrent = $month->isSameMonth($this->today);
        // No mês corrente, compara com a média proporcional ao dia (evita "abaixo da média" no dia 3).
        $factor = $isCurrent ? $this->today->day / $month->daysInMonth : 1.0;

        $byCategory = $expenses->groupBy(fn ($t) => $t->category_id ?? 0);
        $alerts = 0;
        foreach ($byCategory as $cid => $items) {
            $h = $history[$cid] ?? null;
            if (! $h || $h['months'] < 2 || $h['average'] <= 0) {
                continue;
            }
            $spent = $items->sum(fn ($t) => (float) $t->amount);
            $expected = $h['average'] * ($isCurrent ? max($factor, 0.25) : 1);
            $diff = $spent - $expected;
            $change = $diff / $expected * 100;

            if ($change >= 25 && $diff >= 50 && $alerts < 3) {
                $alerts++;
                $insights->push($this->insight("trend-up-{$cid}", 'warning', 'trending-up',
                    "{$h['name']} ".$this->pct($change).' acima da média',
                    $this->pick([
                        "Você gastou {$this->brl($spent)} em {$h['name']}".($isCurrent ? ' até agora' : '').", contra uma média de {$this->brl($h['average'])} por mês.",
                        "Foram {$this->brl($spent)} em {$h['name']}; sua média costuma ser {$this->brl($h['average'])}. Algo fora do comum este mês?",
                    ], $cid),
                    ['label' => 'Ver distribuição', 'route' => '/distribution']));
            } elseif (! $isCurrent && $change <= -25 && -$diff >= 50) {
                $insights->push($this->insight("trend-down-{$cid}", 'good', 'trending-down',
                    "Economia em {$h['name']}",
                    "Você gastou {$this->brl($spent)}, ".$this->pct(-$change)." a menos que sua média de {$this->brl($h['average'])}. Mandou bem!",
                    null));
            }
        }
    }

    /** @param array<string, float> $p */
    private function projectionInsight(array $p, Collection $insights, CarbonImmutable $month): void
    {
        if ($p['income'] <= 0 && $p['projected_expense'] <= 0) {
            return;
        }
        $end = $p['projected_balance'];
        if ($end < 0) {
            $insights->push($this->insight('projection', 'alert', 'chart-line',
                'Nesse ritmo, o mês fecha no vermelho',
                "Projeção de {$this->brl($end)} no fim de {$this->monthName($month)}: gastos estimados de {$this->brl($p['projected_expense'])} para receitas de {$this->brl($p['income'])}."
                .($p['daily_allowance'] > 0 ? " Para empatar, o limite seria {$this->brl($p['daily_allowance'])} por dia." : ''),
                ['label' => 'Ver lançamentos', 'route' => '/transactions']));
        } else {
            $insights->push($this->insight('projection', $end < $p['income'] * 0.05 ? 'warning' : 'info', 'chart-line',
                "Nesse ritmo, sobram {$this->brl($end)}",
                "Estimativa para o fim de {$this->monthName($month)}, considerando contas fixas, parcelas e seu ritmo de gastos do dia a dia."
                ." Dá para gastar até {$this->brl($p['daily_allowance'])} por dia sem ficar no negativo.",
                null));
        }
    }

    private function installmentsEnding(User $user, Collection $insights, CarbonImmutable $month): void
    {
        $plans = collect($this->installments->list($user, 'all')['plans'])
            ->filter(fn ($p) => substr($p['last_date'], 0, 7) === $month->format('Y-m') && $p['installments_total'] > 1 && $p['kind']->value === 'expense');
        if ($plans->isEmpty()) {
            return;
        }
        $freed = $plans->sum(fn ($p) => (float) $p['installment_amount']);
        $next = $this->monthName($month->addMonthNoOverflow());
        $insights->push($this->insight('installments-ending', 'good', 'party-popper',
            $plans->count() === 1 ? 'Um parcelamento termina este mês' : "{$plans->count()} parcelamentos terminam este mês",
            ($plans->count() === 1 ? "\"{$plans->first()['description']}\" chega na última parcela" : $plans->take(3)->pluck('description')->implode(', ').' chegam na última parcela')
            .". A partir de {$next}, sobram {$this->brl($freed)} por mês no orçamento.",
            ['label' => 'Ver parcelamentos', 'route' => '/installments']));
    }

    /** @param array<string, mixed> $plan */
    private function savingsRate(array $plan, Collection $insights, CarbonImmutable $month): void
    {
        if ($month->isSameMonth($this->today) && $this->today->day < 20) {
            return; // cedo demais para avaliar o mês
        }
        $savings = collect($plan['groups'])->firstWhere('group', 'savings');
        if (! $savings || $savings['actual_pct'] === null || (float) $plan['income'] <= 0) {
            return;
        }
        if ($savings['status'] === 'ok') {
            $insights->push($this->insight('savings-rate', 'good', 'piggy-bank',
                'Meta de poupança batida',
                'Você guardou '.$this->pct($savings['actual_pct'])." da receita, acima da meta de {$savings['target_pct']}%.",
                null));
        } else {
            $insights->push($this->insight('savings-rate', 'warning', 'piggy-bank',
                'Poupança abaixo da meta',
                'Sobrou '.$this->pct(max(0, $savings['actual_pct']))." da receita; a meta é {$savings['target_pct']}% ({$this->brl((float) $savings['target_amount'])}).",
                ['label' => 'Ver planejamento', 'route' => '/planning']));
        }
    }

    /** @param array<string, mixed> $e */
    private function reserve(array $e, Collection $insights): void
    {
        if ($e['months_covered'] === null || $e['months_with_data'] < 1) {
            return;
        }
        if ($e['months_covered'] >= $e['target_months']) {
            $insights->push($this->insight('reserve', 'good', 'shield-check',
                'Reserva de emergência completa',
                "Seus {$this->brl((float) $e['current'])} guardados cobrem {$this->num($e['months_covered'])} meses de custo de vida.",
                null));
        } else {
            $insights->push($this->insight('reserve', 'info', 'shield',
                'Reserva de emergência: '.$this->num($e['months_covered']).' de '.$e['target_months'].' meses',
                "Faltam {$this->brl((float) $e['missing'])} para cobrir {$e['target_months']} meses do seu custo médio ({$this->brl((float) $e['monthly_cost'])}/mês).",
                ['label' => 'Ver planejamento', 'route' => '/planning']));
        }
    }

    /** @param Collection<int, Transaction> $incomes */
    private function pendingIncome(Collection $incomes, Collection $insights): void
    {
        $pending = $incomes->filter(fn ($t) => ! $t->paid && $t->date->lt($this->today));
        if ($pending->isEmpty()) {
            return;
        }
        $insights->push($this->insight('pending-income', 'info', 'hand-coins',
            'Receita ainda não confirmada',
            "{$this->brl($pending->sum(fn ($t) => (float) $t->amount))} em receitas com data passada não foram marcadas como recebidas.",
            ['label' => 'Ver lançamentos', 'route' => '/transactions']));
    }

    /** Gastos de terceiros ainda não devolvidos (últimos 6 meses), por pessoa. */
    private function thirdPartyOwed(User $user, Collection $insights): void
    {
        $owed = $user->transactions()->where('third_party', true)->where('reimbursed', false)
            ->where('kind', 'expense')
            ->where('date', '>=', $this->today->subMonthsNoOverflow(6)->startOfMonth()->toDateString())
            ->where('date', '<=', $this->today->toDateString())
            ->get(['third_party_name', 'amount'])
            ->groupBy(fn ($t) => $t->third_party_name ?: 'Sem nome')
            ->map(fn ($items) => $items->sum(fn ($t) => (float) $t->amount))
            ->sortDesc();
        if ($owed->isEmpty()) {
            return;
        }
        $people = $owed->take(3)->map(fn ($v, $name) => "{$name} ({$this->brl($v)})")->implode(', ');
        $insights->push($this->insight('third-party', 'info', 'users',
            'A receber de terceiros',
            "{$people}".($owed->count() > 3 ? ' e mais '.($owed->count() - 3) : '').' — total de '.$this->brl($owed->sum()).'. Quando devolverem, marque como reembolsado no lançamento.',
            ['label' => 'Ver gastos de terceiros', 'route' => '/transactions?third_party=1']));
    }

    /** @param Collection<int, Transaction> $expenses */
    private function uncategorized(Collection $expenses, Collection $insights): void
    {
        $n = $expenses->whereNull('category_id')->count();
        if ($n >= 3) {
            $insights->push($this->insight('uncategorized', 'info', 'tags',
                "{$n} gastos sem categoria",
                'Categorizar ajuda a enxergar para onde o dinheiro vai — e deixa minhas dicas mais certeiras.',
                ['label' => 'Ver lançamentos', 'route' => '/transactions']));
        }
    }

    // ------------------------------------------------------------------ respostas

    /**
     * Respostas prontas para as perguntas rápidas do chat.
     *
     * @return array<string, string>
     */
    private function answers(User $user, CarbonImmutable $month, float $income, float $expense, Collection $expenses, array $history, array $plan, ?array $projection): array
    {
        $name = $this->monthName($month);
        $balance = $income - $expense;
        $top = $expenses->groupBy(fn ($t) => $t->category?->name ?? 'Sem categoria')
            ->map(fn ($items) => $items->sum(fn ($t) => (float) $t->amount))->sortDesc();

        $status = $income <= 0 && $expense <= 0
            ? "Ainda não há lançamentos em {$name}."
            : "Em {$name} entraram {$this->brl($income)} e saíram {$this->brl($expense)}, saldo de {$this->brl($balance)}."
                .($top->isNotEmpty() ? " O maior peso é {$top->keys()->first()} ({$this->brl($top->first())}".($expense > 0 ? ', '.$this->pct($top->first() / $expense * 100).' das despesas' : '').').' : '')
                .($projection ? ' '.($projection['projected_balance'] >= 0
                    ? "Mantendo o ritmo, devem sobrar {$this->brl($projection['projected_balance'])}."
                    : "Mantendo o ritmo, o mês fecha em {$this->brl($projection['projected_balance'])} — vale apertar o cinto.") : '');

        // Onde economizar: desejos com maior gasto, sugerindo corte de 15%
        $wantsIds = collect($plan['categories'])->where('group', 'wants')->pluck('id')->all();
        $wants = $expenses->filter(fn ($t) => in_array($t->category_id, $wantsIds, true) || $t->category_id === null)
            ->groupBy(fn ($t) => $t->category?->name ?? 'Sem categoria')
            ->map(fn ($items) => $items->sum(fn ($t) => (float) $t->amount))->sortDesc()->take(2);
        $save = $wants->isEmpty()
            ? 'Seus gastos deste mês estão concentrados em necessidades. Uma ideia é revisar contas fixas (planos, assinaturas, tarifas) e renegociar o que der.'
            : 'Os maiores gastos "não essenciais" são '.$wants->map(fn ($v, $k) => "{$k} ({$this->brl($v)})")->implode(' e ')
                .'. Cortar 15% deles economizaria '.$this->brl($wants->sum() * 0.15).' por mês'
                .' — '.$this->brl($wants->sum() * 0.15 * 12).' em um ano.';

        $daily = $projection
            ? ($projection['daily_allowance'] > 0
                ? "Faltam {$projection['days_left']} dias para o fim do mês. Descontando contas fixas e parcelas, dá para gastar até {$this->brl($projection['daily_allowance'])} por dia sem fechar no negativo."
                : 'Com as contas fixas e parcelas que ainda faltam, não sobra margem para gastos extras este mês. Priorize o essencial.')
            : "Esse cálculo vale para o mês atual. Em {$name} a média de gastos foi de {$this->brl($expense / max(1, $month->daysInMonth))} por dia.";

        $e = $plan['emergency'];
        $reserve = $e['months_covered'] === null
            ? 'Ainda não tenho histórico suficiente de gastos para calcular sua reserva. Volte depois de um mês de registros.'
            : "Seu custo de vida médio é {$this->brl((float) $e['monthly_cost'])}/mês. A meta de {$e['target_months']} meses é {$this->brl((float) $e['target'])}; você tem {$this->brl((float) $e['current'])} em poupança/investimentos"
                ." ({$this->num($e['months_covered'])} meses)."
                .((float) $e['missing'] > 0 ? " Guardando {$this->brl((float) $e['missing'] / 12)} por mês, completa em um ano." : ' Reserva completa!');

        $biggest = $expenses->sortByDesc(fn ($t) => (float) $t->amount)->first();
        $big = $biggest
            ? "O maior gasto de {$name} foi \"{$biggest->description}\": {$this->brl((float) $biggest->amount)} em {$this->shortDate($biggest->date)}"
                .($biggest->category ? " ({$biggest->category->name})." : '.')
            : "Nenhuma despesa em {$name} ainda.";

        $groups = collect($plan['groups'])->keyBy('group');
        $rule = (float) $plan['income'] <= 0
            ? 'Sem receitas registradas, não consigo comparar com a regra 50/30/20.'
            : 'Pela regra '.$plan['settings']['needs_pct'].'/'.$plan['settings']['wants_pct'].'/'.$plan['settings']['savings_pct'].': necessidades em '.$this->pct($groups['needs']['actual_pct'] ?? 0)
                .', desejos em '.$this->pct($groups['wants']['actual_pct'] ?? 0)
                .' e poupança em '.$this->pct($groups['savings']['actual_pct'] ?? 0).' da receita.';

        return [
            'status' => $status,
            'save' => $save,
            'daily' => $daily,
            'reserve' => $reserve,
            'biggest' => $big,
            'rule' => $rule,
        ];
    }

    /**
     * Fatos por categoria para perguntas como "quanto gastei com mercado?".
     *
     * @return list<array{name: string, spent: string, average: string|null}>
     */
    private function categoryFacts(Collection $expenses, array $history): array
    {
        $spent = $expenses->groupBy(fn ($t) => $t->category_id ?? 0)->map(fn ($items) => [
            'name' => $items->first()->category?->name ?? 'Sem categoria',
            'spent' => $items->sum(fn ($t) => (float) $t->amount),
        ]);
        $ids = $spent->keys()->merge(array_keys($history))->unique();

        return $ids->map(fn ($id) => [
            'name' => $spent[$id]['name'] ?? $history[$id]['name'],
            'spent' => $this->money($spent[$id]['spent'] ?? 0),
            'average' => isset($history[$id]) ? $this->money($history[$id]['average']) : null,
        ])->values()->all();
    }

    // ------------------------------------------------------------------ cálculos

    /**
     * Projeção do mês atual: fixos (recorrências e parcelas) + gasto variável no ritmo atual.
     *
     * @param  Collection<int, Transaction>  $expenses
     * @return array<string, float|int>
     */
    private function projection(Collection $expenses, float $income, CarbonImmutable $month, float $historyTotal = 0.0): array
    {
        $isFixed = fn (Transaction $t) => $t->recurrence_id !== null || $t->installment_group !== null;
        $fixed = $expenses->filter($isFixed)->sum(fn ($t) => (float) $t->amount);
        $variable = $expenses->reject($isFixed);
        $variableSoFar = $variable->filter(fn ($t) => $t->date->lte($this->today))->sum(fn ($t) => (float) $t->amount);
        $variableScheduled = $variable->sum(fn ($t) => (float) $t->amount);

        $day = max(1, $this->today->day);
        $days = $month->daysInMonth;
        $pace = $variableSoFar / $day * $days;
        $byPace = $fixed + max($pace, $variableScheduled);
        $scheduled = $fixed + $variableScheduled;

        // No começo do mês o ritmo diário é distorcido por contas grandes já pagas, por isso a projeção usa também o histórico.
        // Mistura o ritmo com a média dos 3 meses anteriores, dando mais peso ao ritmo
        // conforme o mês avança. Nunca projeta menos do que já está lançado.
        $projectedExpense = $historyTotal > 0
            ? max($scheduled, ($day / $days) * $byPace + (1 - $day / $days) * $historyTotal)
            : $byPace;
        $daysLeft = max(1, $days - $this->today->day + 1);
        $allowance = ($income - $fixed - $variableScheduled) / $daysLeft;

        return [
            'income' => $income,
            'fixed' => $fixed,
            'projected_expense' => round($projectedExpense, 2),
            'projected_balance' => round($income - $projectedExpense, 2),
            'daily_allowance' => round(max(0, $allowance), 2),
            'days_left' => $daysLeft,
        ];
    }

    /**
     * Média mensal por categoria nos 3 meses anteriores.
     *
     * @return array<int, array{name: string, average: float, months: int}>
     */
    private function categoryHistory(User $user, CarbonImmutable $month): array
    {
        $from = $month->subMonthsNoOverflow(3)->startOfMonth();
        $to = $month->subMonthNoOverflow()->endOfMonth();

        return $user->transactions()->personal()->where('kind', 'expense')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with('category')->get()
            ->groupBy(fn ($t) => $t->category_id ?? 0)
            ->map(function (Collection $items) {
                $months = $items->groupBy(fn ($t) => $t->date->format('Y-m'))->count();

                return [
                    'name' => $items->first()->category?->name ?? 'Sem categoria',
                    'average' => $items->sum(fn ($t) => (float) $t->amount) / 3,
                    'months' => $months,
                ];
            })->all();
    }

    private function greeting(User $user): string
    {
        $hour = (int) now()->format('G');
        $part = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');

        return $part.', '.explode(' ', trim($user->name))[0].'!';
    }

    private function headline(float $income, float $expense, ?array $projection, Collection $insights): string
    {
        $alerts = $insights->where('severity', 'alert')->count();
        $warnings = $insights->where('severity', 'warning')->count();

        if ($income <= 0 && $expense <= 0) {
            return 'Ainda não há movimento neste mês. Quando houver, eu analiso tudo para você.';
        }
        if ($alerts > 0) {
            return 'Encontrei '.($alerts === 1 ? 'um ponto que precisa' : "{$alerts} pontos que precisam").' da sua atenção agora.';
        }
        if ($projection && $projection['projected_balance'] >= 0 && $warnings === 0) {
            return 'Seu mês está sob controle. Separei algumas observações:';
        }
        if ($warnings > 0) {
            return 'Nada grave, mas '.($warnings === 1 ? 'tem um detalhe' : "tem {$warnings} detalhes").' que vale olhar:';
        }

        return 'Dei uma olhada nos seus números. Aqui vai o resumo:';
    }

    // ------------------------------------------------------------------ util

    /** @return array<string, mixed> */
    private function insight(string $id, string $severity, string $icon, string $title, string $message, ?array $action): array
    {
        return compact('id', 'severity', 'icon', 'title', 'message', 'action');
    }

    /** Escolhe uma variação de frase de forma estável (mesma dica, mesmo texto no mês). */
    private function pick(array $options, int|string $seed): string
    {
        return $options[abs(crc32($seed.$this->today->format('Y-m'))) % count($options)];
    }

    private function brl(float $value): string
    {
        return ($value < 0 ? '−' : '').'R$ '.number_format(abs($value), 2, ',', '.');
    }

    private function pct(float $value): string
    {
        return number_format($value, $value >= 10 || floor($value) == $value ? 0 : 1, ',', '.').'%';
    }

    private function num(float $value): string
    {
        return number_format($value, floor($value) == $value ? 0 : 1, ',', '.');
    }

    private function shortDate(CarbonImmutable $date): string
    {
        return $date->format('d/m');
    }

    private function monthName(CarbonImmutable $month): string
    {
        $names = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return $names[$month->month - 1];
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
