<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportPeriodRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    /**
     * Distribuição de despesas (ou receitas, `kind=income`) entre `from` e `to` (YYYY-MM):
     * por categoria com % e variação contra o período anterior, por conta e maiores lançamentos.
     */
    public function distribution(ReportPeriodRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->reports->distribution($request->user(), $request->from(), $request->to(), $request->kind()),
        ]);
    }

    /**
     * Visão completa do período (padrão: últimos 12 meses): série mensal de receitas,
     * despesas e saldo, taxa de poupança e matriz categoria × mês.
     */
    public function overview(ReportPeriodRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->reports->overview($request->user(), $request->from(11), $request->to()),
        ]);
    }
}
