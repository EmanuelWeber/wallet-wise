<?php

namespace App\Http\Controllers\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ResolvesMonth
{
    /** Lê `month` (YYYY-MM) da query string; padrão: mês atual. */
    protected function resolveMonth(Request $request): CarbonImmutable
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return $request->filled('month')
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))
            : CarbonImmutable::today()->startOfMonth();
    }
}
