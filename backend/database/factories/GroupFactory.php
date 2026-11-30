<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Direction;
use App\Models\Group;
use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'direction_id' => fn (array $attributes) => Direction::factory()->create(['institution_id' => $attributes['institution_id']])->id,
            'academic_year_id' => fn (array $attributes) => AcademicYear::factory()->create(['institution_id' => $attributes['institution_id']])->id,
            'name' => strtoupper(fake()->unique()->bothify('GR-###')),
        ];
    }
}
