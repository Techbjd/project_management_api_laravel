<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'description' => fake()->optional()->sentence(),
        ];
    }

    public function owner(): static
    {
        return $this->state(['name' => 'owner']);
    }

    public function manager(): static
    {
        return $this->state(['name' => 'manager']);
    }

    public function member(): static
    {
        return $this->state(['name' => 'member']);
    }

    public function viewer(): static
    {
        return $this->state(['name' => 'viewer']);
    }
}
