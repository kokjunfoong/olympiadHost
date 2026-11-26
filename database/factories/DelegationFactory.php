<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DelegationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->country(),
            'tag' => strtoupper(fake()->unique()->lexify('???')),
        ];
    }
}
