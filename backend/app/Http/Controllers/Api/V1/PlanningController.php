<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BudgetGroup;
use App\Http\Controllers\Concerns\ResolvesMonth;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\PlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Planejamento: tetos por categoria, regra 50/30/20 e reserva de emergência.
 * Os valores sugeridos são uma referência geral, não recomendação financeira personalizada.
 */
class PlanningController extends Controller
{
    use ResolvesMonth;

    public function __construct(private PlanningService $planning) {}

    /** Planejamento do mês (`month=YYYY-MM`). */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->planning->forMonth($request->user(), $this->resolveMonth($request))]);
    }

    /** Ajusta os percentuais da regra (devem somar 100) e os meses da reserva de emergência. */
    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'needs_pct' => ['required', 'integer', 'between:0,100'],
            'wants_pct' => ['required', 'integer', 'between:0,100'],
            'savings_pct' => ['required', 'integer', 'between:0,100'],
            'emergency_months' => ['required', 'integer', 'between:1,24'],
        ]);
        if ($data['needs_pct'] + $data['wants_pct'] + $data['savings_pct'] !== 100) {
            return response()->json([
                'message' => 'Os percentuais precisam somar 100%.',
                'errors' => ['savings_pct' => ['Os percentuais precisam somar 100%.']],
            ], 422);
        }

        $request->user()->forceFill([
            'plan_needs_pct' => $data['needs_pct'],
            'plan_wants_pct' => $data['wants_pct'],
            'plan_savings_pct' => $data['savings_pct'],
            'emergency_months' => $data['emergency_months'],
        ])->save();

        return $this->show($request);
    }

    /**
     * Define o teto mensal (`limit`, null remove) e/ou o grupo (`group`) de uma categoria de despesa.
     */
    public function updateBudget(Request $request, Category $category): JsonResponse
    {
        $user = $request->user();
        abort_unless(Category::query()->visibleTo($user)->whereKey($category->id)->exists(), 404);
        abort_unless($category->kind->value === 'expense', 422, 'Tetos e grupos só valem para categorias de despesa.');

        $data = $request->validate([
            'limit' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999999999.99', 'decimal:0,2'],
            'group' => ['sometimes', 'nullable', Rule::enum(BudgetGroup::class)],
        ]);

        $budget = $user->budgets()->firstOrNew(['category_id' => $category->id]);
        $budget->fill($data);

        if ($budget->limit === null && $budget->group === null) {
            $budget->exists && $budget->delete();
        } else {
            $budget->save();
        }

        return response()->json(['data' => $this->planning->forMonth($user, $this->resolveMonth($request))]);
    }
}
