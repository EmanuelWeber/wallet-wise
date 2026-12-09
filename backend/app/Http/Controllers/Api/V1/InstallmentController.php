<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InstallmentPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Compras parceladas agrupadas: pagas x restantes, próxima parcela e saldo a pagar. */
class InstallmentController extends Controller
{
    public function __construct(private InstallmentPlanService $plans) {}

    /** `status=open` (padrão), `finished` ou `all`. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:open,finished,all']]);
        $result = $this->plans->list($request->user(), $request->input('status', 'open'));

        return response()->json(['data' => $result['plans'], 'meta' => ['totals' => $result['totals']]]);
    }

    /** Quita o parcelamento: marca todas as parcelas restantes como pagas. */
    public function settle(Request $request, string $group): JsonResponse
    {
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $group) === 1, 404);
        $updated = $this->plans->settle($request->user(), $group);
        abort_if($updated === 0 && ! $request->user()->transactions()->where('installment_group', $group)->exists(), 404);

        return response()->json(['data' => ['updated' => $updated]]);
    }
}
