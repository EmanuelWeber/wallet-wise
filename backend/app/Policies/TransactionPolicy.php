<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TransactionPolicy
{
    // Recurso de outro usuário responde 404, para não revelar que ele existe.
    private function owns(User $user, Transaction $transaction): Response
    {
        return $transaction->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $user, Transaction $transaction): Response
    {
        return $this->owns($user, $transaction);
    }

    public function update(User $user, Transaction $transaction): Response
    {
        return $this->owns($user, $transaction);
    }

    public function delete(User $user, Transaction $transaction): Response
    {
        return $this->owns($user, $transaction);
    }
}
