<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'description' => $this->description,
            /** Valor com 2 casas decimais, como string (ex.: "89.90"). */
            'amount' => (string) $this->amount,
            'date' => $this->date->toDateString(),
            'paid' => $this->paid,
            'notes' => $this->notes,
            'third_party' => (bool) $this->third_party,
            'third_party_name' => $this->third_party_name,
            'reimbursed' => (bool) $this->reimbursed,
            'category_id' => $this->category_id,
            'account_id' => $this->account_id,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'account' => new AccountResource($this->whenLoaded('account')),
            'recurrence_id' => $this->recurrence_id,
            'installment' => $this->installment_group ? [
                'group' => $this->installment_group,
                'number' => $this->installment_number,
                'total' => $this->installment_total,
            ] : null,
        ];
    }
}
