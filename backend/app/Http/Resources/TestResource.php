<?php

namespace App\Http\Resources;

use App\Models\EduTest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EduTest
 */
class TestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'status' => $this->status->value,
            'subject_id' => $this->subject_id,
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->only(['id', 'name'])),
            'author' => $this->whenLoaded('author', fn () => $this->author?->only(['id', 'name'])),
            'question_count' => $this->question_count,
            'duration_minutes' => $this->duration_minutes,
            'attempt_limit' => $this->attempt_limit,
            'pass_percentage' => $this->pass_percentage,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'randomize_questions' => $this->randomize_questions,
            'randomize_options' => $this->randomize_options,
            'show_results' => $this->show_results,
            'question_ids' => $this->whenLoaded('questions', fn () => $this->questions->pluck('id')->values()),
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(fn ($assignment) => [
                'id' => $assignment->id,
                'group' => $assignment->group?->only(['id', 'name']),
                'student' => $assignment->student?->only(['id', 'name']),
            ])->values()),
            'attempts_count' => $this->whenCounted('attempts'),
            'results_count' => $this->whenCounted('results'),
            'my_attempts_count' => $this->whenHas('my_attempts_count', fn () => (int) $this->my_attempts_count),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
