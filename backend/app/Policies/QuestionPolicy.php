<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;

/**
 * Teachers manage questions of the subjects they are assigned to.
 * Tenant isolation is enforced separately by the BelongsToInstitution scope.
 */
class QuestionPolicy
{
    public function view(User $user, Question $question): bool
    {
        return $this->manages($user, $question);
    }

    public function update(User $user, Question $question): bool
    {
        return $this->manages($user, $question);
    }

    public function delete(User $user, Question $question): bool
    {
        return $this->manages($user, $question);
    }

    private function manages(User $user, Question $question): bool
    {
        return (int) $user->institution_id === (int) $question->institution_id
            && ((int) $question->created_by === (int) $user->id || $user->teachesSubject((int) $question->subject_id));
    }
}
