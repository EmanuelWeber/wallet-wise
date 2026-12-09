<?php

namespace App\Policies;

use App\Models\Transfer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TransferPolicy
{
    // Recurso de outro usuário responde 404, para não revelar que ele existe.
    private function owns(User $user, Transfer $transfer): Response
    {
        return $transfer->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $user, Transfer $transfer): Response
    {
        return $this->owns($user, $transfer);
    }

    public function update(User $user, Transfer $transfer): Response
    {
        return $this->owns($user, $transfer);
    }

    public function delete(User $user, Transfer $transfer): Response
    {
        return $this->owns($user, $transfer);
    }
}
