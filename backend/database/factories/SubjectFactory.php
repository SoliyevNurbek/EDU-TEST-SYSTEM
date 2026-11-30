<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'name' => fake()->randomElement(['Mathematics', 'Physics', 'Chemistry', 'Biology', 'History']).' '.fake()->numerify('##'),
            'code' => strtoupper(fake()->unique()->bothify('SUB-####')),
        ];
    }
}
