<?php

namespace App\Http\Controllers;

use App\Models\CostType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CostTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $types = CostType::orderBy('ordem')->orderBy('nome')->get();
        return response()->json($types);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nome' => 'required|string|max:255',
            'icon' => 'nullable|string|max:50',
            'ordem' => 'nullable|integer|min:0',
        ]);

        $type = CostType::create($validated);
        return response()->json($type, 201);
    }

    public function update(Request $request, CostType $cost_type): JsonResponse
    {
        if ($cost_type->is_system) {
            return response()->json(
                ['message' => 'Categorias padrão não podem ser alteradas.'],
                403
            );
        }

        $validated = $request->validate([
            'nome' => 'sometimes|string|max:255',
            'icon' => 'nullable|string|max:50',
            'ordem' => 'nullable|integer|min:0',
        ]);

        $cost_type->update($validated);
        return response()->json($cost_type);
    }

    public function destroy(CostType $cost_type): JsonResponse
    {
        if ($cost_type->is_system) {
            return response()->json(
                ['message' => 'Categorias padrão não podem ser removidas.'],
                403
            );
        }

        $cost_type->delete();
        return response()->json(null, 204);
    }
}
