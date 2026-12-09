<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AccountRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:60'],
            'type' => [$creating ? 'required' : 'sometimes', Rule::enum(AccountType::class)],
            /** Banco/corretora (ex.: "Nubank", "Inter"). */
            'institution' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'hex_color'],
            /** Saldo da conta no dia em que foi cadastrada (pode ser negativo). */
            'initial_balance' => ['sometimes', 'numeric', 'between:-999999999.99,999999999.99', 'decimal:0,2'],
            /** Soma no patrimônio total? */
            'include_in_total' => ['sometimes', 'boolean'],
            'closing_day' => ['nullable', 'integer', 'between:1,31'],
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            /** Contas arquivadas somem dos seletores, mas o histórico continua. */
            'archived' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $type = $this->input('type', $this->route('account')?->type?->value);
            if ($type !== AccountType::CreditCard->value) {
                return;
            }
            $closing = $this->input('closing_day', $this->route('account')?->closing_day);
            $due = $this->input('due_day', $this->route('account')?->due_day);
            if (! $closing) {
                $validator->errors()->add('closing_day', 'Informe o dia de fechamento da fatura.');
            }
            if (! $due) {
                $validator->errors()->add('due_day', 'Informe o dia de vencimento da fatura.');
            }
            if ($closing && $due && (int) $closing === (int) $due) {
                $validator->errors()->add('due_day', 'O vencimento deve ser em um dia diferente do fechamento.');
            }
        }];
    }
}
