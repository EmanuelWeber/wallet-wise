<?php

namespace Tests\Feature;

use Tests\ApiTestCase;

class AccountTest extends ApiTestCase
{
    public function test_archive_hides_account_and_accounts_with_transactions_cannot_be_deleted(): void
    {
        $user = $this->signIn();

        $id = $this->postJson('/api/v1/accounts', ['name' => 'Nubank', 'type' => 'credit_card', 'closing_day' => 3, 'due_day' => 10])
            ->assertCreated()
            ->assertJsonPath('data.type', 'credit_card')
            ->json('data.id');

        $user->transactions()->create([
            'kind' => 'expense', 'description' => 'Mercado', 'amount' => 50, 'date' => '2026-06-01', 'account_id' => $id,
        ]);

        $this->deleteJson("/api/v1/accounts/{$id}")->assertStatus(409);

        $this->patchJson("/api/v1/accounts/{$id}", ['archived' => true])->assertOk()->assertJsonPath('data.archived', true);
        $this->assertCount(0, $this->getJson('/api/v1/accounts')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/accounts?include_archived=1')->json('data'));
    }
}
