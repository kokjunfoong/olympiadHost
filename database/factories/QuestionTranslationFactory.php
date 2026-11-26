<?php

namespace Database\Factories;

use App\Models\Translation;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuestionTranslationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'question_id' => QuestionFactory::new(),
            'translation_id' => Translation::factory(),
            'content' => '<p>' . fake()->sentence() . '</p>',
        ];
    }
}
