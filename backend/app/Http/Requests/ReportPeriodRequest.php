<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Período de relatório: `from` e `to` no formato YYYY-MM (inclusivos), no máximo 24 meses.
 * Sem parâmetros: mês atual (`from`) ou últimos 12 meses terminando no mês atual (`to`).
 */
class ReportPeriodRequest extends FormRequest
{
    public const MAX_MONTHS = 24;

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m'],
            'kind' => ['nullable', 'in:expense,income'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$from, $to] = [$this->from(), $this->to()];
            if ($from > $to) {
                $validator->errors()->add('from', 'O mês inicial deve ser anterior ou igual ao final.');
            } elseif ($from->diffInMonths($to) >= self::MAX_MONTHS) {
                $validator->errors()->add('to', 'O período pode ter no máximo '.self::MAX_MONTHS.' meses.');
            }
        }];
    }

    public function from(int $defaultMonthsBack = 0): CarbonImmutable
    {
        return $this->filled('from')
            ? CarbonImmutable::createFromFormat('!Y-m', $this->input('from'))
            : $this->to()->subMonthsNoOverflow($defaultMonthsBack);
    }

    public function to(): CarbonImmutable
    {
        return $this->filled('to')
            ? CarbonImmutable::createFromFormat('!Y-m', $this->input('to'))
            : CarbonImmutable::today()->startOfMonth();
    }

    public function kind(): string
    {
        return $this->input('kind', 'expense');
    }
}
