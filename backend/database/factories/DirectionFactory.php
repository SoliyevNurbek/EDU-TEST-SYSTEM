<?php

namespace Database\Factories;

use App\Models\Direction;
use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Direction>
 */
class DirectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'name' => ucfirst(fake()->words(2, true)),
            'code' => strtoupper(fake()->unique()->bothify('DIR-####')),
        ];
    }
}
