<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuestionFactory extends Factory
{
    protected $model = Question::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'max_marks' => 10,
            'title' => fake()->sentence(4),
            'description' => fake()->sentence(),
            'content' => '<p>' . fake()->paragraph() . '</p>',
        ];
    }
}
