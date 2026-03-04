<?php

namespace App\Http\Controllers;

use App\Models\Cost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CostController extends Controller
{
    public function index(): JsonResponse
    {
        $costs = Cost::with('costType')->orderBy('created_at', 'desc')->get();
        return response()->json($costs);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nome' => 'required|string|max:255',
            'valor' => 'required|numeric|min:0',
            'cost_type_id' => 'nullable|integer|exists:cost_types,id',
        ]);

        $cost = Cost::create($validated);
        $cost->load('costType');
        return response()->json($cost, 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $cost = Cost::find($id);
        if (!$cost) {
            return response()->json(['message' => 'Custo não encontrado'], 404);
        }
        $cost->delete();
        return response()->json(null, 204);
    }
}
