<?php

namespace Database\Factories;

use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;

class TranslationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'language' => fake()->randomElement(['French', 'German', 'Spanish']),
            'delegation_id' => Delegation::factory(),
        ];
    }
}
