<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone' => fake()->optional()->phoneNumber(),
            'bio' => fake()->optional()->sentence(),
            'avatar_path' => null,
            'date_of_birth' => fake()->optional()->date(),
        ];
    }
}
