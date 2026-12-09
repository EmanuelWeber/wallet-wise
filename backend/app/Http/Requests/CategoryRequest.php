<?php

namespace App\Http\Requests;

use App\Enums\TransactionKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:60'],
            'icon' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // o tipo só é definido na criação
            'kind' => $creating ? ['required', Rule::enum(TransactionKind::class)] : ['prohibited'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
