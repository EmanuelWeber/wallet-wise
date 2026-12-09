<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    public function view(User $user, Category $category): Response
    {
        return $category->isSystem() || $category->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Category $category): Response
    {
        if ($category->isSystem()) {
            return Response::deny('Categorias padrão não podem ser alteradas.');
        }

        return $category->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Category $category): Response
    {
        if ($category->isSystem()) {
            return Response::deny('Categorias padrão não podem ser removidas.');
        }

        return $category->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
