<?php

namespace App\Http\Requests;

use App\Enums\Frequency;
use App\Enums\TransactionKind;
use App\Http\Requests\Concerns\ValidatesOwnership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecurrenceRequest extends FormRequest
{
    use ValidatesOwnership;

    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'kind' => $creating ? ['required', Rule::enum(TransactionKind::class)] : ['prohibited'],
            'description' => [$req, 'string', 'max:255'],
            'amount' => [$req, 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'frequency' => $creating ? ['required', Rule::enum(Frequency::class)] : ['prohibited'],
            'start_date' => $creating ? ['required', 'date_format:Y-m-d'] : ['prohibited'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            /** Na edição: aplicar as mudanças também aos lançamentos futuros ainda não pagos (padrão: sim). */
            'apply_to_future' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $kind = $this->input('kind') ?? $this->route('recurrence')?->kind->value;
            $this->validateOwnership($v, $kind);

            $start = $this->input('start_date') ?? $this->route('recurrence')?->start_date->toDateString();
            if ($this->filled('end_date') && $start && $this->input('end_date') < $start) {
                $v->errors()->add('end_date', 'A data final deve ser igual ou posterior à data inicial.');
            }
        }];
    }
}
