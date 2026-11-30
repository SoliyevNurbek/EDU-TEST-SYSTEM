<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->word()).' plan',
            'code' => fake()->unique()->slug(2),
            'price' => fake()->randomFloat(2, 0, 1000000),
            'currency' => 'UZS',
            'billing_period' => 'monthly',
            'max_students' => 500,
            'max_teachers' => 50,
            'max_tests' => null,
            'features' => ['Question bank', 'Rankings'],
            'is_active' => true,
        ];
    }
}
