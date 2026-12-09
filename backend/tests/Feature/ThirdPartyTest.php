<?php

namespace Tests\Feature;

use App\Models\Account;
use Tests\ApiTestCase;

class ThirdPartyTest extends ApiTestCase
{
    public function test_third_party_expenses_stay_out_of_personal_totals_but_hit_account_and_invoice(): void
    {
        $this->travelTo('2026-03-15');
        $user = $this->signIn();
        $card = Account::factory()->for($user)->create(['type' => 'credit_card', 'closing_day' => 25, 'due_day' => 5, 'initial_balance' => 0]);

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Mercado', 'amount' => 100, 'date' => '2026-03-10', 'account_id' => $card->id,
        ])->assertCreated();
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Tênis da Ana', 'amount' => 300, 'date' => '2026-03-11', 'account_id' => $card->id,
            'third_party' => true, 'third_party_name' => '  Ana ',
        ])->assertCreated()
            ->assertJsonPath('data.0.third_party', true)
            ->assertJsonPath('data.0.third_party_name', 'Ana')
            ->assertJsonPath('data.0.reimbursed', false);
        // parcelado de terceiro: todas as parcelas herdam
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Celular do João', 'amount' => 200, 'date' => '2026-03-12', 'account_id' => $card->id,
            'third_party' => true, 'third_party_name' => 'João', 'installments' => 2,
        ])->assertCreated()->assertJsonPath('data.1.third_party_name', 'João');

        $this->getJson('/api/v1/summary?month=2026-03')->assertOk()
            ->assertJsonPath('data.expense.total', '100.00')
            ->assertJsonPath('data.balance', '-100.00')
            ->assertJsonPath('data.third_party.total', '400.00')
            ->assertJsonPath('data.third_party.pending', '400.00')
            ->assertJsonPath('data.third_party.people.0.name', 'Ana')
            ->assertJsonPath('data.third_party.people.0.pending', '300.00');

        // a fatura do cartão conta tudo (compras de 26/fev a 25/mar vencem em abril)
        $this->getJson("/api/v1/accounts/{$card->id}/invoices/2026-04")->assertJsonPath('data.total', '500.00');

        // filtro
        $list = collect($this->getJson('/api/v1/transactions?month=2026-03&third_party=1')->assertJsonCount(2, 'data')->json('data'));
        $tenis = $list->firstWhere('third_party_name', 'Ana');

        // reembolso
        $this->putJson("/api/v1/transactions/{$tenis['id']}", ['reimbursed' => true])->assertOk()->assertJsonPath('data.reimbursed', true);
        $this->getJson('/api/v1/summary?month=2026-03')->assertJsonPath('data.third_party.pending', '100.00');

        // a dica do assistente aparece (ainda falta o João)
        $ids = array_column($this->getJson('/api/v1/assistant?month=2026-03')->json('data.insights'), 'id');
        $this->assertContains('third-party', $ids);

        // desligar o switch limpa nome e reembolso e volta para os totais
        $this->putJson("/api/v1/transactions/{$tenis['id']}", ['third_party' => false])->assertOk()
            ->assertJsonPath('data.third_party_name', null)
            ->assertJsonPath('data.reimbursed', false);
        $this->getJson('/api/v1/summary?month=2026-03')->assertJsonPath('data.expense.total', '400.00');
    }

    public function test_recurring_third_party_expense_generates_third_party_occurrences(): void
    {
        $this->travelTo('2026-03-15');
        $this->signIn();
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Streaming da mãe', 'amount' => 40, 'date' => '2026-03-01',
            'third_party' => true, 'third_party_name' => 'Mãe', 'repeat' => ['frequency' => 'monthly'],
        ])->assertCreated();

        $this->getJson('/api/v1/transactions?month=2026-05')->assertOk()
            ->assertJsonPath('data.0.third_party', true)
            ->assertJsonPath('data.0.third_party_name', 'Mãe');
        $this->getJson('/api/v1/summary?month=2026-05')->assertJsonPath('data.expense.total', '0.00');
    }

    public function test_income_is_never_third_party(): void
    {
        $this->signIn();
        $this->postJson('/api/v1/transactions', [
            'kind' => 'income', 'description' => 'Salário', 'amount' => 10, 'date' => '2026-03-10', 'third_party' => true, 'third_party_name' => 'X',
        ])->assertCreated()->assertJsonPath('data.0.third_party', false)->assertJsonPath('data.0.third_party_name', null);
    }
}
