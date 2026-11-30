<?php

namespace App\Policies;

use App\Models\TestAttempt;
use App\Models\User;

/**
 * Only the student who owns an attempt may read, answer or submit it.
 */
class TestAttemptPolicy
{
    public function view(User $user, TestAttempt $attempt): bool
    {
        return $this->owns($user, $attempt);
    }

    public function update(User $user, TestAttempt $attempt): bool
    {
        return $this->owns($user, $attempt);
    }

    private function owns(User $user, TestAttempt $attempt): bool
    {
        return (int) $attempt->institution_id === (int) $user->institution_id
            && (int) $attempt->student_id === (int) $user->id;
    }
}
