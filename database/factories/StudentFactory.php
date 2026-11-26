<?php

namespace Database\Factories;

use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'delegation_id' => Delegation::factory(),
            'name' => fake()->name(),
            'serialNo' => (string) fake()->unique()->numberBetween(1000, 9999),
        ];
    }
}
