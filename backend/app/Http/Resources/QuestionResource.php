<?php

namespace App\Http\Resources;

use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authoring view of a question. Includes correct answers, so it is only
 * returned from teacher endpoints, never from student endpoints.
 *
 * @mixin Question
 */
class QuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject_id' => $this->subject_id,
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->only(['id', 'name'])),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category?->only(['id', 'name'])),
            'prompt' => $this->prompt,
            'type' => $this->type->value,
            'difficulty' => $this->difficulty,
            'points' => $this->points,
            'explanation' => $this->explanation,
            'has_image' => $this->image_path !== null,
            'image_url' => $this->image_path !== null ? route('teacher.questions.image.show', $this->resource).'?v='.substr(md5((string) $this->image_path), 0, 8) : null,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
                'is_correct' => $option->is_correct,
                'position' => $option->position,
            ])->values()),
            'author' => $this->whenLoaded('author', fn () => $this->author?->only(['id', 'name'])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
