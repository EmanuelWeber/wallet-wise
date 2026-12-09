<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\ApiTestCase;

class ReportTest extends ApiTestCase
{
    private function seedData(User $user): void
    {
        $account = $this->accountFor($user);
        $food = $this->systemCategory('Alimentação');
        $home = $this->systemCategory('Moradia');
        $salary = $this->systemCategory('Salário');

        $make = fn (array $a) => $user->transactions()->create([...['account_id' => $account->id, 'kind' => 'expense'], ...$a]);
        // Maio (período anterior)
        $make(['description' => 'Mercado', 'amount' => 200, 'date' => '2026-05-10', 'category_id' => $food->id]);
        // Junho
        $make(['kind' => 'income', 'description' => 'Salário', 'amount' => 5000, 'date' => '2026-06-05', 'category_id' => $salary->id]);
        $make(['description' => 'Mercado', 'amount' => 300, 'date' => '2026-06-10', 'category_id' => $food->id, 'paid' => true]);
        $make(['description' => 'Aluguel', 'amount' => 1500, 'date' => '2026-06-01', 'category_id' => $home->id]);
        $make(['description' => 'Avulso', 'amount' => 200, 'date' => '2026-06-20']);
        // Julho
        $make(['kind' => 'income', 'description' => 'Salário', 'amount' => 5000, 'date' => '2026-07-05', 'category_id' => $salary->id]);
        $make(['description' => 'Aluguel', 'amount' => 1500, 'date' => '2026-07-01', 'category_id' => $home->id]);
    }

    public function test_distribution_by_category_with_share_and_previous_period(): void
    {
        $user = $this->signIn();
        $this->seedData($user);

        $this->getJson('/api/v1/reports/distribution?from=2026-06&to=2026-06')->assertOk()
            ->assertJsonPath('data.kind', 'expense')
            ->assertJsonPath('data.months', 1)
            ->assertJsonPath('data.total', '2000.00')
            ->assertJsonPath('data.previous_total', '200.00')
            ->assertJsonPath('data.change', 900)
            ->assertJsonPath('data.by_category.0.name', 'Moradia')
            ->assertJsonPath('data.by_category.0.share', 75)
            ->assertJsonPath('data.by_category.0.change', null)
            ->assertJsonPath('data.by_category.1.name', 'Alimentação')
            ->assertJsonPath('data.by_category.1.previous_total', '200.00')
            ->assertJsonPath('data.by_category.1.change', 50)
            ->assertJsonPath('data.by_category.2.name', 'Sem categoria')
            ->assertJsonPath('data.by_account.0.total', '2000.00')
            ->assertJsonPath('data.top.0.description', 'Aluguel')
            ->assertJsonCount(3, 'data.top');
    }

    public function test_distribution_of_income(): void
    {
        $user = $this->signIn();
        $this->seedData($user);

        $this->getJson('/api/v1/reports/distribution?from=2026-06&to=2026-07&kind=income')->assertOk()
            ->assertJsonPath('data.total', '10000.00')
            ->assertJsonPath('data.monthly_average', '5000.00')
            ->assertJsonPath('data.by_category.0.name', 'Salário')
            ->assertJsonPath('data.by_category.0.share', 100);
    }

    public function test_overview_series_and_matrix(): void
    {
        $user = $this->signIn();
        $this->seedData($user);

        $res = $this->getJson('/api/v1/reports/overview?from=2026-05&to=2026-07')->assertOk()
            ->assertJsonPath('data.months', ['2026-05', '2026-06', '2026-07'])
            ->assertJsonPath('data.totals.income', '10000.00')
            ->assertJsonPath('data.totals.expense', '3700.00')
            ->assertJsonPath('data.totals.balance', '6300.00')
            ->assertJsonPath('data.series.0.balance', '-200.00')
            ->assertJsonPath('data.series.1.expense', '2000.00')
            ->assertJsonPath('data.series.1.expense_paid', '300.00')
            ->assertJsonPath('data.series.1.savings_rate', 60)
            ->assertJsonPath('data.series.2.cumulative', '6300.00')
            ->assertJsonPath('data.categories.expense.0.name', 'Moradia')
            ->assertJsonPath('data.categories.expense.0.values', ['0.00', '1500.00', '1500.00'])
            ->assertJsonPath('data.categories.income.0.total', '10000.00');
    }

    public function test_reports_only_see_own_data(): void
    {
        $other = User::factory()->create();
        $this->seedData($other);
        $this->signIn();

        $this->getJson('/api/v1/reports/overview?from=2026-05&to=2026-07')->assertOk()
            ->assertJsonPath('data.totals.count', 0);
        $this->getJson('/api/v1/reports/distribution?from=2026-06&to=2026-06')->assertOk()
            ->assertJsonPath('data.total', '0.00')
            ->assertJsonCount(0, 'data.by_category');
    }

    public function test_invalid_periods_are_rejected(): void
    {
        $this->signIn();
        $this->getJson('/api/v1/reports/overview?from=2026-07&to=2026-05')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson('/api/v1/reports/overview?from=2024-01&to=2026-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/reports/distribution?kind=foo')->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/reports/overview')->assertUnauthorized();
    }
}
