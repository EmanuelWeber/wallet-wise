<?php

namespace Tests\Feature;

use Tests\ApiTestCase;

class SummaryTest extends ApiTestCase
{
    public function test_month_summary_totals(): void
    {
        $user = $this->signIn();
        $account = $this->accountFor($user);
        $food = $this->systemCategory('Alimentação');
        $home = $this->systemCategory('Moradia');
        $salary = $this->systemCategory('Salário');

        $make = fn (array $a) => $user->transactions()->create([...['date' => '2026-06-10', 'account_id' => $account->id], ...$a]);
        $make(['kind' => 'income', 'description' => 'Salário', 'amount' => 5000, 'category_id' => $salary->id, 'paid' => true]);
        $make(['kind' => 'expense', 'description' => 'Mercado', 'amount' => 300.25, 'category_id' => $food->id, 'paid' => true]);
        $make(['kind' => 'expense', 'description' => 'Feira', 'amount' => 99.75, 'category_id' => $food->id]);
        $make(['kind' => 'expense', 'description' => 'Aluguel', 'amount' => 1500, 'category_id' => $home->id]);
        $make(['kind' => 'expense', 'description' => 'Outro mês', 'amount' => 999, 'date' => '2026-07-01']);

        $this->getJson('/api/v1/summary?month=2026-06')->assertOk()
            ->assertJsonPath('data.month', '2026-06')
            ->assertJsonPath('data.income.total', '5000.00')
            ->assertJsonPath('data.expense.total', '1900.00')
            ->assertJsonPath('data.expense.paid', '300.25')
            ->assertJsonPath('data.expense.pending', '1599.75')
            ->assertJsonPath('data.balance', '3100.00')
            ->assertJsonPath('data.count', 4)
            ->assertJsonPath('data.by_category.0.name', 'Moradia')
            ->assertJsonPath('data.by_category.0.total', '1500.00')
            ->assertJsonPath('data.by_category.1.name', 'Alimentação')
            ->assertJsonPath('data.by_category.1.total', '400.00')
            ->assertJsonPath('data.by_account.0.expense', '1900.00');
    }

    public function test_invalid_month_is_rejected(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/summary?month=2026-13')->assertUnprocessable();
    }
}
