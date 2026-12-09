<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TransferRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'from_account_id' => [$req, 'integer'],
            'to_account_id' => [$req, 'integer'],
            'amount' => [$req, 'numeric', 'gt:0', 'max:999999999.99', 'decimal:0,2'],
            'date' => [$req, 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $user = $this->user();
            $transfer = $this->route('transfer');
            $from = $this->input('from_account_id', $transfer?->from_account_id);
            $to = $this->input('to_account_id', $transfer?->to_account_id);

            foreach (['from_account_id' => $from, 'to_account_id' => $to] as $field => $id) {
                if ($this->has($field) && ! $user->accounts()->whereKey($id)->exists()) {
                    $validator->errors()->add($field, 'Conta inválida.');
                }
            }

            if ($from && $to && (int) $from === (int) $to) {
                $validator->errors()->add('to_account_id', 'Escolha uma conta de destino diferente da origem.');
            }
        }];
    }
}
