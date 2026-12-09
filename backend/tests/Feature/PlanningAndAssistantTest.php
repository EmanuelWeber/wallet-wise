<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Tests\ApiTestCase;

class PlanningAndAssistantTest extends ApiTestCase
{
    private function expense(User $user, string $category, float $amount, string $date, array $extra = []): void
    {
        $user->transactions()->create([
            'kind' => 'expense', 'description' => $category, 'amount' => $amount, 'date' => $date,
            'category_id' => $this->systemCategory($category)->id, ...$extra,
        ]);
    }

    public function test_installment_plans_progress_and_settle(): void
    {
        $this->travelTo('2026-06-15');
        $user = $this->signIn();
        $account = $this->accountFor($user);

        $res = $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Tênis', 'amount' => 100, 'date' => '2026-05-10',
            'account_id' => $account->id, 'installments' => 3,
        ])->assertCreated();
        $first = $res->json('data.0.id');
        $this->putJson("/api/v1/transactions/{$first}", ['paid' => true])->assertOk();

        $plans = $this->getJson('/api/v1/installments')->assertOk();
        $plans->assertJsonPath('data.0.description', 'Tênis')
            ->assertJsonPath('data.0.installments_paid', 1)
            ->assertJsonPath('data.0.installments_total', 3)
            ->assertJsonPath('data.0.remaining_amount', '66.66')
            ->assertJsonPath('data.0.next_number', 2)
            ->assertJsonPath('data.0.next_date', '2026-06-10')
            ->assertJsonPath('meta.totals.this_month', '33.33');

        $group = $plans->json('data.0.group');
        $this->postJson("/api/v1/installments/{$group}/settle")->assertOk()->assertJsonPath('data.updated', 2);
        $this->getJson('/api/v1/installments')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/installments?status=finished')->assertJsonPath('data.0.status', 'finished');

        // outro usuário não quita o parcelamento alheio
        $this->signIn();
        $this->postJson("/api/v1/installments/{$group}/settle")->assertNotFound();
    }

    public function test_planning_budgets_rule_and_emergency_reserve(): void
    {
        $this->travelTo('2026-06-20');
        $user = $this->signIn();
        $user->transactions()->create(['kind' => 'income', 'description' => 'Salário', 'amount' => 5000, 'date' => '2026-06-05']);
        $this->expense($user, 'Moradia', 2000, '2026-06-01');
        $this->expense($user, 'Lazer', 900, '2026-06-10');
        $this->expense($user, 'Alimentação', 800, '2026-06-11');
        // histórico para a reserva: 2 meses de R$ 3.000
        $this->expense($user, 'Moradia', 3000, '2026-04-01');
        $this->expense($user, 'Moradia', 3000, '2026-05-01');
        Account::factory()->for($user)->create(['type' => 'investment', 'initial_balance' => 9000]);

        $lazer = $this->systemCategory('Lazer');
        $this->putJson("/api/v1/budgets/{$lazer->id}?month=2026-06", ['limit' => 1000])->assertOk();

        $plan = $this->getJson('/api/v1/planning?month=2026-06')->assertOk();
        $groups = collect($plan->json('data.groups'))->keyBy('group');
        $this->assertSame('2800.00', $groups['needs']['actual_amount']);   // moradia + alimentação
        $this->assertSame('900.00', $groups['wants']['actual_amount']);
        $this->assertSame('1300.00', $groups['savings']['actual_amount']); // 5000 − 2800 − 900
        $this->assertSame('off', $groups['needs']['status']);              // 56% > 50%
        $this->assertSame('ok', $groups['wants']['status']);

        $lazerRow = collect($plan->json('data.categories'))->firstWhere('name', 'Lazer');
        $this->assertSame('warning', $lazerRow['status']);
        $this->assertSame(90, (int) $lazerRow['used_pct']);

        $plan->assertJsonPath('data.emergency.monthly_cost', '3000.00')
            ->assertJsonPath('data.emergency.target', '18000.00')
            ->assertJsonPath('data.emergency.current', '9000.00')
            ->assertJsonPath('data.emergency.months_covered', 3);

        // mover Lazer para "necessidades" muda a regra
        $this->putJson("/api/v1/budgets/{$lazer->id}", ['group' => 'needs'])->assertOk();
        $this->getJson('/api/v1/planning?month=2026-06')->assertJsonPath('data.groups.0.actual_amount', '3700.00');

        $this->putJson('/api/v1/planning/settings', ['needs_pct' => 60, 'wants_pct' => 30, 'savings_pct' => 20, 'emergency_months' => 6])
            ->assertUnprocessable();
        $this->putJson('/api/v1/planning/settings', ['needs_pct' => 60, 'wants_pct' => 20, 'savings_pct' => 20, 'emergency_months' => 3])
            ->assertOk()->assertJsonPath('data.settings.needs_pct', 60)->assertJsonPath('data.emergency.target', '9000.00');

        $income = $this->systemCategory('Salário');
        $this->putJson("/api/v1/budgets/{$income->id}", ['limit' => 10])->assertUnprocessable();
    }

    public function test_assistant_generates_rule_based_insights(): void
    {
        $this->travelTo('2026-06-20 10:00');
        $user = $this->signIn(User::factory()->create(['name' => 'Maria Teste']));
        $account = $this->accountFor($user);
        $user->transactions()->create(['kind' => 'income', 'description' => 'Salário', 'amount' => 3000, 'date' => '2026-06-05', 'paid' => true]);
        // média de mercado ~R$ 400 nos 3 meses anteriores; em junho, R$ 900
        foreach (['2026-03-10', '2026-04-10', '2026-05-10'] as $d) {
            $this->expense($user, 'Alimentação', 400, $d, ['account_id' => $account->id, 'paid' => true]);
        }
        $this->expense($user, 'Alimentação', 900, '2026-06-08', ['account_id' => $account->id, 'paid' => true]);
        // conta vencida
        $this->expense($user, 'Moradia', 1500, '2026-06-10', ['account_id' => $account->id]);
        // teto estourado
        $lazer = $this->systemCategory('Lazer');
        $this->expense($user, 'Lazer', 700, '2026-06-12', ['account_id' => $account->id, 'paid' => true]);
        $this->putJson("/api/v1/budgets/{$lazer->id}", ['limit' => 500]);

        $res = $this->getJson('/api/v1/assistant?month=2026-06')->assertOk();
        $res->assertJsonPath('data.greeting', 'Bom dia, Maria!');
        $ids = collect($res->json('data.insights'))->pluck('id');

        $this->assertContains('overdue', $ids);
        $this->assertContains("budget-{$lazer->id}", $ids);
        $this->assertContains('trend-up-'.$this->systemCategory('Alimentação')->id, $ids);
        $this->assertContains('projection', $ids);
        // alertas primeiro
        $this->assertSame('alert', $res->json('data.insights.0.severity'));
        $this->assertStringContainsString('R$ 3.000,00', $res->json('data.answers.status'));
        $this->assertNotEmpty($res->json('data.answers.daily'));
        $this->assertContains('Alimentação', collect($res->json('data.categories'))->pluck('name'));
    }

    public function test_assistant_welcomes_new_users(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/assistant')->assertOk()->assertJsonPath('data.insights.0.id', 'welcome');
    }

    public function test_projection_is_not_fooled_by_a_big_bill_early_in_the_month(): void
    {
        $this->travelTo('2026-06-08 10:00');
        $user = $this->signIn();
        $account = $this->accountFor($user);
        foreach (['2026-03', '2026-04', '2026-05', '2026-06'] as $m) {
            $user->transactions()->create(['kind' => 'income', 'description' => 'Salário', 'amount' => 5000, 'date' => "{$m}-05", 'paid' => true]);
            $this->expense($user, 'Moradia', 2000, "{$m}-08", ['account_id' => $account->id, 'paid' => true]);
        }

        $res = $this->getJson('/api/v1/assistant?month=2026-06')->assertOk();
        $ids = collect($res->json('data.insights'))->where('severity', 'alert')->pluck('id');

        // ritmo puro: 2000 / 8 dias * 30 = 7500 > 5000 (alarme falso); com o histórico, ~2000
        $this->assertNotContains('projection', $ids->all());
    }
}
