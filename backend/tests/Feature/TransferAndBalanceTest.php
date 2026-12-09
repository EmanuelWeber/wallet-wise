<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Tests\ApiTestCase;

class TransferAndBalanceTest extends ApiTestCase
{
    private function account(User $user, array $attrs = []): Account
    {
        return Account::factory()->for($user)->create(['type' => 'checking', 'initial_balance' => 0, ...$attrs]);
    }

    public function test_balances_use_initial_balance_paid_transactions_and_transfers(): void
    {
        $this->travelTo('2026-06-15');
        $user = $this->signIn();
        $bank = $this->account($user, ['name' => 'Nubank', 'initial_balance' => 1000]);
        $piggy = $this->account($user, ['name' => 'Cofrinho', 'type' => 'investment', 'initial_balance' => 500]);

        $tx = fn (array $a) => $user->transactions()->create(['account_id' => $bank->id, 'date' => '2026-06-10', 'description' => 'x', ...$a]);
        $tx(['kind' => 'income', 'amount' => 3000, 'paid' => true]);
        $tx(['kind' => 'expense', 'amount' => 200, 'paid' => true]);
        $tx(['kind' => 'expense', 'amount' => 300, 'paid' => false, 'date' => '2026-06-28']); // a pagar

        $this->postJson('/api/v1/transfers', [
            'from_account_id' => $bank->id, 'to_account_id' => $piggy->id, 'amount' => 800, 'date' => '2026-06-12', 'description' => 'Guardar',
        ])->assertCreated()->assertJsonPath('data.from_account.name', 'Nubank');

        $res = $this->getJson('/api/v1/accounts?month=2026-06')->assertOk();
        $byName = collect($res->json('data'))->keyBy('name');

        $this->assertSame('3000.00', $byName['Nubank']['balance']);           // 1000 + 3000 − 200 − 800
        $this->assertSame('2700.00', $byName['Nubank']['projected_balance']); // − 300 a pagar
        $this->assertSame('1300.00', $byName['Cofrinho']['balance']);         // 500 + 800
        $res->assertJsonPath('meta.totals.balance', '4300.00')
            ->assertJsonPath('meta.totals.reserved', '1300.00');

        // transferências não são receita nem despesa
        $this->getJson('/api/v1/summary?month=2026-06')
            ->assertJsonPath('data.income.total', '3000.00')
            ->assertJsonPath('data.expense.total', '500.00');
    }

    public function test_transfer_validation_and_isolation(): void
    {
        $user = $this->signIn();
        $a = $this->account($user);
        $other = $this->account(User::factory()->create());

        $this->postJson('/api/v1/transfers', ['from_account_id' => $a->id, 'to_account_id' => $a->id, 'amount' => 10, 'date' => '2026-06-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
        $this->postJson('/api/v1/transfers', ['from_account_id' => $a->id, 'to_account_id' => $other->id, 'amount' => 10, 'date' => '2026-06-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
        $this->postJson('/api/v1/transfers', ['from_account_id' => $a->id, 'to_account_id' => $a->id + 999, 'amount' => -5, 'date' => '2026-06-01'])
            ->assertUnprocessable()->assertJsonValidationErrors(['amount', 'to_account_id']);

        $foreign = $other->user->transfers()->create([
            'from_account_id' => $other->id, 'to_account_id' => $this->account($other->user)->id, 'amount' => 5, 'date' => '2026-06-01',
        ]);
        $this->getJson("/api/v1/transfers/{$foreign->id}")->assertNotFound();
        $this->deleteJson("/api/v1/transfers/{$foreign->id}")->assertNotFound();
    }

    public function test_transfer_crud_and_month_listing(): void
    {
        $user = $this->signIn();
        $a = $this->account($user, ['name' => 'A']);
        $b = $this->account($user, ['name' => 'B']);

        $id = $this->postJson('/api/v1/transfers', ['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => 50, 'date' => '2026-06-01'])->json('data.id');
        $this->putJson("/api/v1/transfers/{$id}", ['amount' => 75.5])->assertOk()->assertJsonPath('data.amount', '75.50');
        $this->getJson('/api/v1/transfers?month=2026-06')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/transfers?month=2026-07')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/transfers?month=2026-06&account_id={$b->id}")->assertJsonCount(1, 'data');

        // conta com transferência não pode ser excluída
        $this->deleteJson("/api/v1/accounts/{$a->id}")->assertStatus(409);
        $this->deleteJson("/api/v1/transfers/{$id}")->assertNoContent();
        $this->deleteJson("/api/v1/accounts/{$a->id}")->assertNoContent();
    }

    public function test_credit_card_requires_closing_and_due_days(): void
    {
        $this->signIn();
        $this->postJson('/api/v1/accounts', ['name' => 'Cartão', 'type' => 'credit_card'])
            ->assertUnprocessable()->assertJsonValidationErrors(['closing_day', 'due_day']);
        $this->postJson('/api/v1/accounts', ['name' => 'Cartão', 'type' => 'credit_card', 'closing_day' => 25, 'due_day' => 5, 'credit_limit' => 3000, 'initial_balance' => 0])
            ->assertCreated()->assertJsonPath('data.credit_limit', '3000.00');
    }
}
