<?php

namespace Tests\Feature;

use App\Models\Recurrence;
use Tests\ApiTestCase;

class RecurrenceTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-01-15 10:00:00');
    }

    public function test_repeat_creates_recurrence_and_months_are_generated_lazily_and_idempotently(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Aluguel', 'amount' => 1500, 'date' => '2026-01-31',
            'repeat' => ['frequency' => 'monthly'],
        ])->assertCreated()->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Aluguel');

        $this->assertSame(1, Recurrence::count());

        // consultar março gera fevereiro e março (dia 31 vira 28/02)
        $this->getJson('/api/v1/transactions?month=2026-03')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', '2026-03-31');
        $this->getJson('/api/v1/transactions?month=2026-02')->assertJsonPath('data.0.date', '2026-02-28');

        // consultar de novo não duplica
        $this->getJson('/api/v1/transactions?month=2026-03');
        $this->assertSame(3, $user->transactions()->count());
    }

    public function test_deleted_occurrence_does_not_come_back_and_delete_future_ends_recurrence(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/transactions', [
            'kind' => 'expense', 'description' => 'Academia', 'amount' => 99.9, 'date' => '2026-01-05',
            'repeat' => ['frequency' => 'monthly'],
        ])->assertCreated();

        $this->getJson('/api/v1/transactions?month=2026-04'); // gera jan..abr
        $feb = $user->transactions()->where('date', '2026-02-05')->first();
        $this->deleteJson("/api/v1/transactions/{$feb->id}")->assertNoContent();

        $this->getJson('/api/v1/transactions?month=2026-02')->assertJsonCount(0, 'data');

        $mar = $user->transactions()->where('date', '2026-03-05')->first();
        $this->deleteJson("/api/v1/transactions/{$mar->id}?scope=future")->assertNoContent();

        $this->assertSame('2026-03-04', Recurrence::first()->end_date->toDateString());
        $this->getJson('/api/v1/transactions?month=2026-08')->assertJsonCount(0, 'data');
        $this->assertSame(['2026-01-05'], $user->transactions()->get()->map->date->map->toDateString()->all());
    }

    public function test_update_recurrence_applies_to_future_unpaid_only(): void
    {
        $user = $this->signIn();

        $id = $this->postJson('/api/v1/recurrences', [
            'kind' => 'expense', 'description' => 'Internet', 'amount' => 100,
            'frequency' => 'monthly', 'start_date' => '2025-12-10',
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/transactions?month=2026-03'); // dez..mar

        $this->patchJson("/api/v1/recurrences/{$id}", ['amount' => 120])->assertOk()->assertJsonPath('data.amount', '120.00');

        $amounts = $user->transactions()->orderBy('date')->pluck('amount', 'date')->mapWithKeys(
            fn ($amount, $date) => [substr($date, 0, 10) => $amount]
        )->all();

        // dez e jan (antes de hoje, 15/01) mantêm 100; fev e mar passam a 120
        $this->assertSame(['2025-12-10' => '100.00', '2026-01-10' => '100.00', '2026-02-10' => '120.00', '2026-03-10' => '120.00'], $amounts);
    }

    public function test_weekly_recurrence_with_end_date(): void
    {
        $user = $this->signIn();

        $this->postJson('/api/v1/recurrences', [
            'kind' => 'income', 'description' => 'Bico', 'amount' => 50,
            'frequency' => 'weekly', 'start_date' => '2026-01-01', 'end_date' => '2026-01-20',
            'category_id' => $this->systemCategory('Freelance')->id,
        ])->assertCreated();

        $this->getJson('/api/v1/transactions?month=2026-02')->assertJsonCount(0, 'data');
        $this->assertSame(3, $user->transactions()->count()); // 01, 08, 15
    }
}
