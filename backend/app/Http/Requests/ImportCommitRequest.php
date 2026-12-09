<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Services\ImportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Linhas revisadas na prévia da importação, prontas para gravar. */
class ImportCommitRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:'.ImportService::MAX_ROWS],
            'rows.*.kind' => ['required', 'in:expense,income,transfer'],
            'rows.*.date' => ['required', 'date_format:Y-m-d', 'after:1990-01-01', 'before:2100-01-01'],
            'rows.*.description' => ['required', 'string', 'max:120'],
            'rows.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'rows.*.account_id' => ['required', 'integer'],
            'rows.*.to_account_id' => ['nullable', 'required_if:rows.*.kind,transfer', 'integer', 'different:rows.*.account_id'],
            'rows.*.category_id' => ['nullable', 'integer'],
            'rows.*.category_name' => ['nullable', 'string', 'max:40'],
            'rows.*.paid' => ['nullable', 'boolean'],
            'rows.*.notes' => ['nullable', 'string', 'max:2000'],
            /** single (padrão), recurring (conta fixa mensal) ou installments (parcelado). */
            'rows.*.spending_type' => ['nullable', 'in:single,recurring,installments'],
            'rows.*.installment_total' => ['nullable', 'required_if:rows.*.spending_type,installments', 'integer', 'between:2,120'],
            'rows.*.installment_current' => ['nullable', 'required_if:rows.*.spending_type,installments', 'integer', 'min:1', 'lte:rows.*.installment_total'],
            /** Cria as categorias informadas em `category_name` que ainda não existem. */
            'create_categories' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $user = $this->user();
            $accounts = $user->accounts()->pluck('id')->flip();
            $categories = Category::query()->visibleTo($user)->get(['id', 'kind'])->keyBy('id');

            foreach ($this->input('rows', []) as $i => $row) {
                foreach (['account_id', 'to_account_id'] as $field) {
                    if (! empty($row[$field]) && ! $accounts->has((int) $row[$field])) {
                        $validator->errors()->add("rows.{$i}.{$field}", 'Linha '.($i + 1).': conta inválida.');
                    }
                }
                if (! empty($row['category_id'])) {
                    $category = $categories->get((int) $row['category_id']);
                    if (! $category || $category->kind->value !== $row['kind']) {
                        $validator->errors()->add("rows.{$i}.category_id", 'Linha '.($i + 1).': categoria inválida.');
                    }
                }
            }
        }];
    }
}
