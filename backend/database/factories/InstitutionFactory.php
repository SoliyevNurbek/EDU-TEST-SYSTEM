<?php

namespace Database\Factories;

use App\Enums\PlanFeature;
use App\Models\Institution;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Institution>
 */
class InstitutionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' College',
            'code' => strtoupper(fake()->unique()->bothify('INST-####')),
            'email' => fake()->companyEmail(),
            'status' => 'active',
        ];
    }

    /**
     * Factory institutions get an active, unlimited, all-features subscription so
     * tests exercise behaviour rather than billing; limit tests set their own plan.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Institution $institution) {
            $plan = SubscriptionPlan::query()->firstOrCreate(['code' => 'test-unlimited'], [
                'name' => 'Test unlimited',
                'price' => 0,
                'billing_period' => 'monthly',
                'features' => PlanFeature::values(),
                'is_active' => true,
            ]);

            $institution->subscriptions()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now()->subDay()->toDateString(),
            ]);
        });
    }

    public function withoutSubscription(): static
    {
        return $this->afterCreating(fn (Institution $institution) => $institution->subscriptions()->delete());
    }

    /**
     * @param  array<string, mixed>  $limits  plan attributes (max_students, features, …)
     */
    public function onPlan(array $limits): static
    {
        return $this->afterCreating(function (Institution $institution) use ($limits) {
            $plan = SubscriptionPlan::factory()->create(['max_students' => null, 'max_teachers' => null, 'max_groups' => null, 'max_tests' => null, 'storage_limit_mb' => null, 'features' => [], ...$limits]);
            $institution->subscriptions()->update(['status' => 'cancelled']);
            $institution->subscriptions()->create(['subscription_plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDay()->toDateString()]);
        });
    }

    public function suspended(): static
    {
        return $this->state(['status' => 'suspended']);
    }
}
