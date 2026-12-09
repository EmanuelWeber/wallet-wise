<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Services\AssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Assistente Wise: dicas automáticas do mês (`month=YYYY-MM`) geradas por regras,
 * respostas prontas para perguntas frequentes e fatos por categoria.
 */
class AssistantController extends Controller
{
    use ResolvesMonth;

    public function __invoke(Request $request, AssistantService $assistant): JsonResponse
    {
        return response()->json(['data' => $assistant->forMonth($request->user(), $this->resolveMonth($request))]);
    }
}
