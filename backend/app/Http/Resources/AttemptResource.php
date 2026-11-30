<?php

namespace App\Http\Resources;

use App\Models\TestAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Attempt as seen by the student taking it or by staff monitoring it.
 * Questions come from the snapshot with correct answers stripped.
 *
 * @mixin TestAttempt
 */
class AttemptResource extends JsonResource
{
    private bool $includeQuestions = false;

    public function withQuestions(): static
    {
        $this->includeQuestions = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'test_id' => $this->test_id,
            'test' => $this->whenLoaded('test', fn () => $this->test?->only(['id', 'title', 'duration_minutes'])),
            'student' => $this->whenLoaded('student', fn () => $this->student?->only(['id', 'name', 'student_number'])),
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'remaining_seconds' => $this->remainingSeconds(),
            'question_total' => count($this->question_snapshot ?? []),
            'answered_count' => $this->whenCounted('responses'),
            'questions' => $this->when($this->includeQuestions, fn () => $this->publicQuestions()),
            'answers' => $this->when($this->includeQuestions, fn () => (object) $this->responses()->get()
                ->mapWithKeys(fn ($response) => [(string) $response->question_id => $response->selected_option_ids ?? []])
                ->all()),
        ];
    }
}
