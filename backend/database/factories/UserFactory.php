<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'status' => 'active',
        ];
    }

    /**
     * Give the user a role after creation (roles are created on demand for the web guard).
     */
    public function withRole(UserRole $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            Role::findOrCreate($role->value, 'web');
            $user->assignRole($role->value);
        });
    }

    public function superadmin(): static
    {
        return $this->state(['institution_id' => null])->withRole(UserRole::Superadmin);
    }

    public function admin(?Institution $institution = null): static
    {
        return $this->state(['institution_id' => $institution?->id ?? Institution::factory()])->withRole(UserRole::Admin);
    }

    public function teacher(?Institution $institution = null): static
    {
        return $this->state(['institution_id' => $institution?->id ?? Institution::factory()])->withRole(UserRole::Teacher);
    }

    public function student(?Institution $institution = null): static
    {
        return $this->state(fn () => [
            'institution_id' => $institution?->id ?? Institution::factory(),
            'student_number' => fake()->unique()->numerify('ST######'),
        ])->withRole(UserRole::Student);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
