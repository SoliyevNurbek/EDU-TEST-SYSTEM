<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicYear>
 */
class AcademicYearFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->unique()->numberBetween(2000, 2099);

        return [
            'institution_id' => Institution::factory(),
            'name' => $start.'-'.($start + 1),
            'starts_at' => $start.'-09-01',
            'ends_at' => ($start + 1).'-06-30',
            'is_current' => false,
        ];
    }
}
