<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Tests\ApiTestCase;

class InvoiceTest extends ApiTestCase
{
    public function test_invoice_cycle_payment_and_card_balance(): void
    {
        $this->travelTo('2026-03-01');
        $user = $this->signIn();
        $bank = Account::factory()->for($user)->create(['name' => 'Banco', 'type' => 'checking', 'initial_balance' => 5000]);
        $card = Account::factory()->for($user)->create(['name' => 'Visa', 'type' => 'credit_card', 'closing_day' => 25, 'due_day' => 5, 'credit_limit' => 2000, 'initial_balance' => 0]);

        $buy = fn (string $date, float $amount, string $kind = 'expense') => $user->transactions()->create([
            'kind' => $kind, 'description' => 'Compra', 'amount' => $amount, 'date' => $date, 'account_id' => $card->id,
        ]);
        $buy('2026-01-26', 100);  // fatura de março (26/jan a 25/fev)
        $buy('2026-02-25', 50);   // fatura de março (último dia)
        $buy('2026-02-10', 20, 'income'); // estorno na fatura de março
        $buy('2026-02-26', 999);  // já é fatura de abril

        $this->getJson("/api/v1/accounts/{$card->id}/invoices/2026-03")->assertOk()
            ->assertJsonPath('data.period_start', '2026-01-26')
            ->assertJsonPath('data.period_end', '2026-02-25')
            ->assertJsonPath('data.due_date', '2026-03-05')
            ->assertJsonPath('data.total', '130.00')
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonCount(3, 'data.transactions');

        // dívida do cartão aparece como saldo negativo; limite disponível desconta tudo até hoje
        $accounts = collect($this->getJson('/api/v1/accounts?month=2026-03')->json('data'))->keyBy('name');
        $this->assertSame('-1129.00', $accounts['Visa']['balance']);
        $this->assertSame('871.00', $accounts['Visa']['available_limit']);

        $this->postJson("/api/v1/accounts/{$card->id}/invoices/2026-03/pay", ['from_account_id' => $bank->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.remaining', '0.00')
            ->assertJsonPath('transfer.amount', '130.00')
            ->assertJsonPath('transfer.invoice_month', '2026-03');

        $accounts = collect($this->getJson('/api/v1/accounts?month=2026-03')->json('data'))->keyBy('name');
        $this->assertSame('4870.00', $accounts['Banco']['balance']);
        $this->assertSame('-999.00', $accounts['Visa']['balance']);
        $this->assertSame(3, $card->transactions()->where('paid', true)->count());

        // pagamento não vira despesa
        $this->getJson('/api/v1/summary?month=2026-03')->assertJsonPath('data.expense.total', '0.00');
    }

    public function test_cycle_when_due_day_is_after_closing_day_and_short_months(): void
    {
        $this->travelTo('2026-02-10');
        $user = $this->signIn();
        $card = Account::factory()->for($user)->create(['type' => 'credit_card', 'closing_day' => 31, 'due_day' => 10]);
        $this->getJson("/api/v1/accounts/{$card->id}/invoices/2026-03")
            ->assertJsonPath('data.period_start', '2026-02-01')
            ->assertJsonPath('data.period_end', '2026-02-28')
            ->assertJsonPath('data.due_date', '2026-03-10');

        $card2 = Account::factory()->for($user)->create(['type' => 'credit_card', 'closing_day' => 5, 'due_day' => 15]);
        $this->getJson("/api/v1/accounts/{$card2->id}/invoices/2026-03")
            ->assertJsonPath('data.period_start', '2026-02-06')
            ->assertJsonPath('data.period_end', '2026-03-05')
            ->assertJsonPath('data.due_date', '2026-03-15');

        $list = $this->getJson("/api/v1/accounts/{$card2->id}/invoices")->assertOk();
        // hoje (10/02) já passou do fechamento (dia 5): compras caem na fatura que vence em 15/03
        $list->assertJsonPath('meta.current', '2026-03')->assertJsonCount(9, 'data');
    }

    public function test_lists_invoices_due_in_month_across_cards(): void
    {
        $this->travelTo('2026-03-01');
        $user = $this->signIn();
        $bank = Account::factory()->for($user)->create(['type' => 'checking']);
        $visa = Account::factory()->for($user)->create(['name' => 'Visa', 'type' => 'credit_card', 'closing_day' => 25, 'due_day' => 5]);
        $master = Account::factory()->for($user)->create(['name' => 'Master', 'type' => 'credit_card', 'closing_day' => 3, 'due_day' => 20]);
        Account::factory()->for($user)->create(['name' => 'Sem uso', 'type' => 'credit_card', 'closing_day' => 10, 'due_day' => 17]);

        // cartão de outro usuário não aparece
        $other = User::factory()->create();
        $otherCard = Account::factory()->for($other)->create(['type' => 'credit_card', 'closing_day' => 1, 'due_day' => 10]);
        $other->transactions()->create(['kind' => 'expense', 'description' => 'X', 'amount' => 10, 'date' => '2026-02-20', 'account_id' => $otherCard->id]);

        $buy = fn (Account $card, string $date, float $amount) => $user->transactions()->create([
            'kind' => 'expense', 'description' => 'Compra', 'amount' => $amount, 'date' => $date, 'account_id' => $card->id,
        ]);
        $buy($visa, '2026-02-10', 100);   // Visa: fatura de março (vence 05/03)
        $buy($master, '2026-03-02', 40);  // Master: fecha 03/03, vence 20/03
        $buy($master, '2026-03-04', 999); // já é fatura de abril
        $buy($bank, '2026-03-04', 50);    // conta corrente não entra

        $res = $this->getJson('/api/v1/invoices?month=2026-03')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(['Visa', 'Master'], array_column(array_column($res->json('data'), 'account'), 'name'));
        $res->assertJsonPath('data.0.due_date', '2026-03-05')
            ->assertJsonPath('data.0.remaining', '100.00')
            ->assertJsonPath('data.1.due_date', '2026-03-20')
            ->assertJsonPath('data.1.total', '40.00');

        $this->getJson('/api/v1/invoices?month=2026-13')->assertStatus(422);
    }

    public function test_invoices_only_for_own_credit_cards(): void
    {
        $user = $this->signIn();
        $bank = Account::factory()->for($user)->create(['type' => 'checking']);
        $this->getJson("/api/v1/accounts/{$bank->id}/invoices")->assertUnprocessable();

        $foreign = Account::factory()->create(['type' => 'credit_card', 'closing_day' => 1, 'due_day' => 10]);
        $this->getJson("/api/v1/accounts/{$foreign->id}/invoices")->assertNotFound();
        $this->getJson("/api/v1/accounts/{$bank->id}/invoices/2026-13")->assertUnprocessable();
    }
}
