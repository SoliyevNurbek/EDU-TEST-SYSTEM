<?php

namespace Database\Factories;

use App\Models\EduTest;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EduTest>
 */
class EduTestFactory extends Factory
{
    protected $model = EduTest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'institution_id' => fn (array $attributes) => Subject::query()->withoutGlobalScopes()->find($attributes['subject_id'])?->institution_id,
            'created_by' => fn (array $attributes) => User::factory()->create(['institution_id' => $attributes['institution_id']])->id,
            'title' => fake()->sentence(3),
            'type' => 'weekly',
            'question_count' => 5,
            'duration_minutes' => 30,
            'attempt_limit' => 1,
            'pass_percentage' => 60,
            'status' => 'draft',
            'randomize_questions' => false,
            'randomize_options' => false,
            'show_results' => true,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => 'published', 'published_at' => now()]);
    }
}
