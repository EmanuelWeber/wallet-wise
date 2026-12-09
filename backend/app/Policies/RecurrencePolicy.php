<?php

namespace App\Policies;

use App\Models\Recurrence;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RecurrencePolicy
{
    // Recurso de outro usuário responde 404, para não revelar que ele existe.
    private function owns(User $user, Recurrence $recurrence): Response
    {
        return $recurrence->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $user, Recurrence $recurrence): Response
    {
        return $this->owns($user, $recurrence);
    }

    public function update(User $user, Recurrence $recurrence): Response
    {
        return $this->owns($user, $recurrence);
    }

    public function delete(User $user, Recurrence $recurrence): Response
    {
        return $this->owns($user, $recurrence);
    }
}
