<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    /** Categorias padrão + as do usuário. Filtre por `kind=expense|income`. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['kind' => ['nullable', 'in:expense,income']]);

        $categories = Category::query()
            ->visibleTo($request->user())
            ->when($request->input('kind'), fn ($q, $kind) => $q->where('kind', $kind))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function store(CategoryRequest $request): CategoryResource
    {
        $category = $request->user()->categories()->create([
            'sort_order' => 100,
            ...$request->validated(),
        ]);

        return new CategoryResource($category);
    }

    public function show(Category $category): CategoryResource
    {
        $this->authorize('view', $category);

        return new CategoryResource($category);
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $this->authorize('update', $category);
        $category->update($request->validated());

        return new CategoryResource($category);
    }

    /** Os lançamentos da categoria ficam "sem categoria". */
    public function destroy(Category $category): Response
    {
        $this->authorize('delete', $category);
        $category->delete();

        return response()->noContent();
    }
}
