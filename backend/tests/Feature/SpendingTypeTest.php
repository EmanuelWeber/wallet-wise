<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\ApiTestCase;

class SpendingTypeTest extends ApiTestCase
{
    private function expense(User $user, array $attrs = []): int
    {
        return $user->transactions()->create([
            'kind' => 'expense', 'description' => 'Compra', 'amount' => 300, 'date' => '2026-03-10', ...$attrs,
        ])->id;
    }

    public function test_single_to_installments_with_current_installment_and_per_installment_value(): void
    {
        $this->travelTo('2026-03-15');
        $user = $this->signIn();
        $id = $this->expense($user);

        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'installments', 'installments' => 6, 'current' => 3])
            ->assertOk()
            ->assertJsonPath('data.installment.number', 3)
            ->assertJsonPath('data.installment.total', 6)
            ->assertJsonPath('data.amount', '300.00');

        $this->assertSame(4, $user->transactions()->count()); // 3ª a 6ª
        $this->assertSame('2026-06-10', $user->transactions()->where('installment_number', 6)->first()->date->toDateString());

        // tela de parcelamentos: 1ª e 2ª contam como já pagas
        $this->getJson('/api/v1/installments')->assertOk()
            ->assertJsonPath('data.0.installments_total', 6)
            ->assertJsonPath('data.0.installments_paid', 2)
            ->assertJsonPath('data.0.total_amount', '1800.00')
            ->assertJsonPath('data.0.remaining_amount', '1200.00')
            ->assertJsonPath('data.0.next_number', 3);
    }

    public function test_single_to_installments_splitting_total_keeps_exact_sum(): void
    {
        $user = $this->signIn();
        $id = $this->expense($user, ['amount' => 100]);

        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'installments', 'installments' => 3, 'amount_is' => 'total'])
            ->assertOk()->assertJsonPath('data.amount', '33.34');
        $this->assertSame('100.00', number_format((float) $user->transactions()->sum('amount'), 2, '.', ''));
    }

    public function test_single_to_recurring_and_back(): void
    {
        $this->travelTo('2026-03-15');
        $user = $this->signIn();
        $id = $this->expense($user, ['description' => 'Internet', 'amount' => 99.9, 'date' => '2026-01-10', 'paid' => true]);

        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'recurring', 'frequency' => 'monthly'])
            ->assertOk()->assertJsonPath('data.recurrence_id', fn ($v) => $v !== null);
        // jan (o próprio), fev e mar gerados até o mês atual
        $this->assertSame(3, $user->transactions()->count());
        $this->getJson('/api/v1/transactions?month=2026-05')->assertJsonCount(1, 'data');

        // de volta a único a partir de fevereiro: encerra a recorrência e remove as futuras em aberto
        $feb = $user->transactions()->where('date', '2026-02-10')->first();
        $this->putJson("/api/v1/transactions/{$feb->id}/type", ['type' => 'single'])
            ->assertOk()->assertJsonPath('data.recurrence_id', null);
        $this->assertSame(2, $user->transactions()->count());
        $this->getJson('/api/v1/transactions?month=2026-05')->assertJsonCount(0, 'data');
    }

    public function test_installments_to_single_only_without_paid_installments(): void
    {
        $user = $this->signIn();
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'TV', 'amount' => 1000, 'date' => '2026-03-10', 'installments' => 4,
        ])->assertCreated();
        $third = $user->transactions()->where('installment_number', 3)->first();

        $this->putJson("/api/v1/transactions/{$third->id}/type", ['type' => 'single'])
            ->assertOk()
            ->assertJsonPath('data.amount', '1000.00')
            ->assertJsonPath('data.date', '2026-03-10')
            ->assertJsonPath('data.installment', null);
        $this->assertSame(1, $user->transactions()->count());

        // com parcela paga, não pode
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Sofá', 'amount' => 600, 'date' => '2026-03-10', 'installments' => 3, 'paid' => true,
        ])->assertCreated();
        $sofa = $user->transactions()->where('description', 'Sofá')->where('installment_number', 2)->first();
        $this->putJson("/api/v1/transactions/{$sofa->id}/type", ['type' => 'single'])->assertStatus(422);
    }

    public function test_switching_between_recurring_and_installments_requires_single_first(): void
    {
        $user = $this->signIn();
        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'TV', 'amount' => 1000, 'date' => '2026-03-10', 'installments' => 4,
        ])->assertCreated();
        $id = $user->transactions()->first()->id;

        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'recurring'])->assertStatus(422);
        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'installments', 'installments' => 1])->assertStatus(422);
    }

    public function test_cannot_change_type_of_other_users_transaction(): void
    {
        $other = User::factory()->create();
        $id = $this->expense($other);
        $this->signIn();
        $this->putJson("/api/v1/transactions/{$id}/type", ['type' => 'recurring'])->assertStatus(404);
    }

    public function test_import_with_spending_type_and_installments_columns(): void
    {
        $this->travelTo('2026-12-15');
        $user = $this->signIn();
        Account::factory()->for($user)->create(['name' => 'Cartão', 'type' => 'checking']);

        $content = "Data;Descrição;Valor;Tipo;Tipo de gasto;Parcelas;Conta;Pago\n"
            ."10/12/2026;Mercado;-200,00;Despesa;Único;;Cartão;Não\n"
            ."10/12/2026;Internet;-99,90;Despesa;Recorrente;;Cartão;Não\n"
            ."10/12/2026;Celular;-308,58;Despesa;Parcelado;5/9;Cartão;Não\n"
            ."10/12/2026;Bicicleta (4/11);-226,91;Despesa;;;Cartão;Não\n"
            ."10/12/2026;Aluguel 05/12;-1500;Despesa;;;Cartão;Não\n"
            ."10/12/2026;Errado;-10;Despesa;Recorrente;3;Cartão;Não\n";
        $file = UploadedFile::fake()->createWithContent('custos.csv', $content);
        $preview = $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertOk();

        $rows = collect($preview->json('data.rows'))->keyBy('line');
        $this->assertSame('single', $rows[2]['spending_type']);
        $this->assertSame('recurring', $rows[3]['spending_type']);
        $this->assertSame(['installments', 5, 9], [$rows[4]['spending_type'], $rows[4]['installment_current'], $rows[4]['installment_total']]);
        $this->assertSame(['installments', 'Bicicleta', 4, 11], [$rows[5]['spending_type'], $rows[5]['description'], $rows[5]['installment_current'], $rows[5]['installment_total']]);
        $this->assertSame(['single', 'Aluguel 05/12'], [$rows[6]['spending_type'], $rows[6]['description']]); // data na descrição não vira parcela
        $this->assertNotEmpty($rows[7]['errors']);
        $preview->assertJsonPath('data.summary.recurring', 1)->assertJsonPath('data.summary.installment_plans', 2);

        $valid = collect($preview->json('data.rows'))->filter(fn ($r) => $r['errors'] === [])->values()->all();
        $this->postJson('/api/v1/imports/commit', ['rows' => $valid])->assertCreated()
            ->assertJsonPath('data.recurring', 1)
            ->assertJsonPath('data.installment_plans', 2);

        // 1 único + 1 recorrente + 5 parcelas (5 a 9) + 8 parcelas (4 a 11) + 1 lançamento com data na descrição
        $this->assertSame(16, $user->transactions()->count());
        $this->assertSame(1, $user->recurrences()->count());
        $this->getJson('/api/v1/installments')->assertJsonCount(2, 'data');
        $nintendo = collect($this->getJson('/api/v1/installments')->json('data'))->firstWhere('description', 'Celular');
        $this->assertSame(4, $nintendo['installments_paid']);
        $this->assertSame('2027-04-10', $nintendo['last_date']);
    }
}
