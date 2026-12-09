<?php

namespace App\Http\Resources;

use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transfer */
class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_account' => $this->whenLoaded('fromAccount', fn () => $this->fromAccount->only(['id', 'name', 'type', 'color'])),
            'to_account' => $this->whenLoaded('toAccount', fn () => $this->toAccount->only(['id', 'name', 'type', 'color'])),
            'from_account_id' => $this->from_account_id,
            'to_account_id' => $this->to_account_id,
            /** Valor em reais, como texto com 2 casas ("150.00"). */
            'amount' => $this->amount,
            'date' => $this->date->toDateString(),
            'description' => $this->description,
            'notes' => $this->notes,
            /** Preenchido quando é pagamento de fatura de cartão (mês de vencimento, YYYY-MM). */
            'invoice_month' => $this->invoice_month,
        ];
    }
}
