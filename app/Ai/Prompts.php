<?php

namespace App\Ai;

final class Prompts
{
    /** @return array{0:string,1:string} [system, prompt] */
    public static function translate(string $text, string $language): array
    {
        return [
            "You are a translation bot, translating the given text into $language. Only respond with the translation and nothing else.",
            "Translate the following into $language:$text",
        ];
    }

    public static function critique(string $original, string $originalTranslation, string $newTranslation): array
    {
        return [
            'You are a translation comparison bot. Compare the original text with two translations: the original translation and the new translation. '
            .'Provide comments and suggestions on how to improve the new translation based on the original text and the original translation. '
            .'Focus on accuracy, fluency, and any significant differences between the original text and the two translations. '
            .'DO NOT give a revised version, only suggestions and comments. Less than 3 paragraphs.',
            "Original Text:\n$original\n\nOriginal Translation:\n$originalTranslation\n\nNew Translation:\n$newTranslation\n\nComments and Suggestions:",
        ];
    }

    public static function commentGrouping(array $comments): array
    {
        $prompt = "Please group similar comments together and provide a short description for each category.\n\n";
        foreach ($comments as $comment) {
            $prompt .= "- $comment\n";
        }
        $prompt .= "\nPlease output the result in the following format:\n"
            ."Category name:\n- Comment 1\n- Comment 2\nDescription: Brief description of this category.\nNumber: How many comments fall under this category.\n\n"
            ."Category name:\n- Comment 1\n- Comment 2\nDescription: Brief description of this category.\nNumber: How many comments fall under this category.\n"
            .'After all categories are listed, provide your own suggestion based on all the comments to improve the question. NOTE, there is only one question, there cannot be multiple questions for multiple people, so providing multiple questions is IMPOSSIBLE.';

        return ['You are a comment categorization assistant for an olympiad exam.', $prompt];
    }
}
