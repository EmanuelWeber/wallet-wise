<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AccountPolicy
{
    // Recurso de outro usuário responde 404, para não revelar que ele existe.
    private function owns(User $user, Account $account): Response
    {
        return $account->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $user, Account $account): Response
    {
        return $this->owns($user, $account);
    }

    public function update(User $user, Account $account): Response
    {
        return $this->owns($user, $account);
    }

    public function delete(User $user, Account $account): Response
    {
        return $this->owns($user, $account);
    }
}
