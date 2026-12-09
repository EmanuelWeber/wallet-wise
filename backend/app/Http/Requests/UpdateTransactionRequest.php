<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesOwnership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTransactionRequest extends FormRequest
{
    use ValidatesOwnership;

    public function rules(): array
    {
        return [
            'description' => ['sometimes', 'string', 'max:255'],
            'amount' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'category_id' => ['sometimes', 'nullable', 'integer'],
            'account_id' => ['sometimes', 'nullable', 'integer'],
            'paid' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            /** Gasto feito para outra pessoa: não conta nos seus totais, metas e relatórios. */
            'third_party' => ['sometimes', 'boolean'],
            /** Nome da pessoa para quem foi o gasto. */
            'third_party_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            /** A pessoa já devolveu o valor. */
            'reimbursed' => ['sometimes', 'boolean'],
            /**
             * Para parcelados/recorrentes: `this` (só este), `future` (este e os próximos)
             * ou `all` (todos). Data e "pago" sempre mudam só neste lançamento.
             */
            'scope' => ['sometimes', 'in:this,future,all'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->validateOwnership($v, $this->route('transaction')->kind->value)];
    }
}
