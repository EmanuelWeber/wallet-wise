<?php

namespace App\Http\Requests;

use App\Enums\Frequency;
use App\Enums\TransactionKind;
use App\Http\Requests\Concerns\ValidatesOwnership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTransactionRequest extends FormRequest
{
    use ValidatesOwnership;

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(TransactionKind::class)],
            'description' => ['required', 'string', 'max:255'],
            /** Valor do lançamento. Em compras parceladas, é o valor TOTAL (será dividido). */
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'date' => ['required', 'date_format:Y-m-d'],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'paid' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            /** Gasto feito para outra pessoa: não conta nos seus totais, metas e relatórios. */
            'third_party' => ['sometimes', 'boolean'],
            /** Nome da pessoa para quem foi o gasto. */
            'third_party_name' => ['nullable', 'string', 'max:80'],
            /** A pessoa já devolveu o valor. */
            'reimbursed' => ['sometimes', 'boolean'],
            /** Número de parcelas (2 a 120). Não pode ser usado junto com `repeat`. */
            'installments' => ['nullable', 'integer', 'between:2,120', 'prohibits:repeat'],
            /** Repetir automaticamente (conta fixa). Não pode ser usado junto com `installments`. */
            'repeat' => ['nullable', 'array'],
            'repeat.frequency' => ['required_with:repeat', Rule::enum(Frequency::class)],
            'repeat.end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->validateOwnership($v, $this->input('kind'))];
    }
}
