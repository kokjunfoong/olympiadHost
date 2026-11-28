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
            'age' => fake()->numberBetween(15, 19),
            'school' => fake()->randomElement(['Hillcrest', 'Riverside', 'Northgate', 'St. Anne\'s', 'Lakeview', 'Maple Grove']).' '.fake()->randomElement(['High School', 'College', 'Academy', 'Secondary School']),
            'country' => fn (array $a) => Delegation::find($a['delegation_id'])?->country_code,
            'serialNo' => (string) fake()->unique()->numberBetween(1000, 9999),
        ];
    }
}
