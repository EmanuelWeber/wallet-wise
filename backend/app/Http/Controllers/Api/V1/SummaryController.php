<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Services\SummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    use ResolvesMonth;

    /**
     * Resumo do mês (`month=YYYY-MM`): receitas, despesas, saldo, pago x pendente,
     * gastos por categoria e movimentação por conta.
     */
    public function __invoke(Request $request, SummaryService $summary): JsonResponse
    {
        return response()->json([
            'data' => $summary->forMonth($request->user(), $this->resolveMonth($request)),
        ]);
    }
}
