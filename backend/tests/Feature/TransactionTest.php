<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Tests\ApiTestCase;

class TransactionTest extends ApiTestCase
{
    public function test_create_and_list_by_month(): void
    {
        $user = $this->signIn();
        $account = $this->accountFor($user);
        $food = $this->systemCategory('Alimentação');

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Mercado', 'amount' => '120.50', 'date' => '2026-06-10',
            'category_id' => $food->id, 'account_id' => $account->id, 'paid' => true,
        ])->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', '120.50')
            ->assertJsonPath('data.0.category.name', 'Alimentação')
            ->assertJsonPath('data.0.installment', null);

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Outro mês', 'amount' => 10, 'date' => '2026-07-01',
        ])->assertCreated();

        $this->getJson('/api/v1/transactions?month=2026-06')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/transactions?month=2026-07')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_validates_category_kind_and_ownership(): void
    {
        $user = $this->signIn();
        $otherAccount = $this->accountFor(User::factory()->create());

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'X', 'amount' => 10, 'date' => '2026-06-10',
            'category_id' => $this->systemCategory('Salário')->id,
            'account_id' => $otherAccount->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'account_id']);

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'X', 'amount' => 0, 'date' => '10/06/2026',
        ])->assertUnprocessable()->assertJsonValidationErrors(['amount', 'date']);
    }

    public function test_users_cannot_see_or_change_each_others_transactions(): void
    {
        $owner = User::factory()->create();
        $tx = $owner->transactions()->create(['kind' => 'expense', 'description' => 'Secreto', 'amount' => 1, 'date' => '2026-06-01']);

        $this->signIn();

        $this->getJson("/api/v1/transactions/{$tx->id}")->assertNotFound();
        $this->patchJson("/api/v1/transactions/{$tx->id}", ['paid' => true])->assertNotFound();
        $this->deleteJson("/api/v1/transactions/{$tx->id}")->assertNotFound();
        $this->getJson('/api/v1/transactions?month=2026-06')->assertJsonCount(0, 'data');
    }

    public function test_installments_split_exact_total_across_months(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Geladeira', 'amount' => 100, 'date' => '2026-01-31',
            'installments' => 3, 'paid' => true,
        ])->assertCreated()->assertJsonCount(3, 'data');

        $parts = $user->transactions()->orderBy('installment_number')->get();

        $this->assertSame(['33.34', '33.33', '33.33'], $parts->pluck('amount')->all());
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $parts->map->date->map->toDateString()->all());
        $this->assertSame([true, false, false], $parts->pluck('paid')->all());
        $this->assertSame(1, $parts->pluck('installment_group')->unique()->count());
        $this->assertEquals(100, $parts->sum('amount'));
    }

    public function test_update_and_delete_with_scope_on_installments(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Curso', 'amount' => 400, 'date' => '2026-01-10', 'installments' => 4,
        ])->assertCreated();

        $second = $user->transactions()->where('installment_number', 2)->first();

        // renomear do 2º em diante; data muda só no próprio lançamento
        $this->patchJson("/api/v1/transactions/{$second->id}", [
            'description' => 'Curso de inglês', 'date' => '2026-02-15', 'scope' => 'future',
        ])->assertOk()->assertJsonPath('data.description', 'Curso de inglês');

        $this->assertSame(
            ['Curso', 'Curso de inglês', 'Curso de inglês', 'Curso de inglês'],
            $user->transactions()->orderBy('installment_number')->pluck('description')->all()
        );
        $this->assertSame('2026-03-10', $user->transactions()->where('installment_number', 3)->first()->date->toDateString());

        $third = $user->transactions()->where('installment_number', 3)->first();
        $this->deleteJson("/api/v1/transactions/{$third->id}?scope=future")->assertNoContent();
        $this->assertSame([1, 2], $user->transactions()->orderBy('installment_number')->pluck('installment_number')->all());

        $first = $user->transactions()->where('installment_number', 1)->first();
        $this->deleteJson("/api/v1/transactions/{$first->id}?scope=all")->assertNoContent();
        $this->assertSame(0, Transaction::count());
    }

    public function test_cannot_combine_installments_and_repeat(): void
    {
        $this->signIn();

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'X', 'amount' => 10, 'date' => '2026-06-10',
            'installments' => 2, 'repeat' => ['frequency' => 'monthly'],
        ])->assertUnprocessable()->assertJsonValidationErrors('installments');
    }
}
