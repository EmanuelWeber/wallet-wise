<?php

namespace App\Http\Requests\Concerns;

use App\Models\Category;
use Illuminate\Validation\Validator;

/**
 * Garante que categoria e conta informadas pertencem ao usuário
 * e que a categoria é do mesmo tipo (despesa/receita) do lançamento.
 */
trait ValidatesOwnership
{
    protected function validateOwnership(Validator $validator, ?string $kind): void
    {
        $user = $this->user();

        if ($categoryId = $this->input('category_id')) {
            $category = Category::query()->visibleTo($user)->find($categoryId);

            if (! $category) {
                $validator->errors()->add('category_id', 'Categoria inválida.');
            } elseif ($kind && $category->kind->value !== $kind) {
                $validator->errors()->add('category_id', $kind === 'income'
                    ? 'Escolha uma categoria de receita.'
                    : 'Escolha uma categoria de despesa.');
            }
        }

        if ($accountId = $this->input('account_id')) {
            if (! $user->accounts()->whereKey($accountId)->exists()) {
                $validator->errors()->add('account_id', 'Conta inválida.');
            }
        }
    }
}
