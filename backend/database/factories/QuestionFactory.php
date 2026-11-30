<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'institution_id' => fn (array $attributes) => Subject::query()->withoutGlobalScopes()->find($attributes['subject_id'])?->institution_id,
            'created_by' => fn (array $attributes) => User::factory()->create(['institution_id' => $attributes['institution_id']])->id,
            'prompt' => fake()->sentence().'?',
            'type' => 'single_choice',
            'difficulty' => 'medium',
            'points' => 1,
        ];
    }

    /**
     * Adds options; the first one is the correct answer.
     */
    public function withOptions(int $count = 4): static
    {
        return $this->afterCreating(function (Question $question) use ($count) {
            foreach (range(1, $count) as $position) {
                QuestionOption::query()->create([
                    'institution_id' => $question->institution_id,
                    'question_id' => $question->id,
                    'text' => fake()->words(2, true),
                    'is_correct' => $position === 1,
                    'position' => $position,
                ]);
            }
        });
    }
}
