<?php

namespace App\Http\Resources;

use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Account */
class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $balance = $this->getAttribute('balance');
        $isCard = $this->type === AccountType::CreditCard;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'institution' => $this->institution,
            'color' => $this->color,
            'type' => $this->type,
            'initial_balance' => $this->initial_balance ?? '0.00',
            'include_in_total' => (bool) ($this->include_in_total ?? true),
            'closing_day' => $this->closing_day,
            'due_day' => $this->due_day,
            'credit_limit' => $this->credit_limit,
            'archived' => $this->archived_at !== null,
            /** Saldo atual (só no GET /accounts). Cartão: negativo = valor devido. */
            'balance' => $this->when($balance !== null, fn () => $this->money($balance)),
            /** Saldo previsto no fim do mês (inclui lançamentos ainda não pagos). */
            'projected_balance' => $this->when($balance !== null, fn () => $this->money($this->getAttribute('projected_balance'))),
            /** Cartão: limite disponível. */
            'available_limit' => $this->when($balance !== null && $isCard && $this->credit_limit !== null, fn () => $this->money((float) $this->credit_limit + (float) $balance)),
        ];
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
