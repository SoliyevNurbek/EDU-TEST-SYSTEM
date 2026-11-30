<?php

namespace App\Policies;

use App\Models\EduTest;
use App\Models\User;

/**
 * A teacher may view tests of subjects they teach, and modify only the tests they authored.
 */
class EduTestPolicy
{
    public function view(User $user, EduTest $test): bool
    {
        return $this->sameTenant($user, $test)
            && ((int) $test->created_by === (int) $user->id || $user->teachesSubject((int) $test->subject_id));
    }

    public function update(User $user, EduTest $test): bool
    {
        return $this->sameTenant($user, $test) && (int) $test->created_by === (int) $user->id;
    }

    public function delete(User $user, EduTest $test): bool
    {
        return $this->update($user, $test);
    }

    private function sameTenant(User $user, EduTest $test): bool
    {
        return (int) $user->institution_id === (int) $test->institution_id;
    }
}
