<?php

namespace App\Http\Resources;

use App\Models\Result;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Result
 */
class ResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attempt_id' => $this->attempt_id,
            'test' => $this->whenLoaded('test', fn () => $this->test ? [
                'id' => $this->test->id,
                'title' => $this->test->title,
                'pass_percentage' => $this->test->pass_percentage,
            ] : null),
            'student' => $this->whenLoaded('student', fn () => $this->student?->only(['id', 'name', 'student_number'])),
            'score' => $this->score,
            'percentage' => $this->percentage,
            'passed' => $this->relationLoaded('test') && $this->test ? $this->percentage >= $this->test->pass_percentage : null,
            'correct_answers' => $this->correct_answers,
            'incorrect_answers' => $this->incorrect_answers,
            'unanswered_answers' => $this->unanswered_answers,
            'elapsed_seconds' => $this->elapsed_seconds,
            'submitted_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
