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

    /** @param array<int,string> $comments comment id => text */
    public static function commentGrouping(array $comments): array
    {
        $prompt = "Please group similar comments together and give each group a short title and description. Each comment starts with its number in square brackets.\n\n";
        foreach ($comments as $id => $comment) {
            $prompt .= "- [$id] ".trim((string) preg_replace('/\s+/', ' ', $comment))."\n";
        }
        $prompt .= "\nPlease output only JSON in this shape, using the comment numbers given above:\n"
            .'{"groups":[{"title":"Category name","summary":"Brief description of this category.","comment_ids":[1,2]}],"suggestion":"Your own suggestion based on all the comments to improve the question."}'."\n"
            .'NOTE, there is only one question, there cannot be multiple questions for multiple people, so providing multiple questions is IMPOSSIBLE.';

        return ['You are a comment categorization assistant for an olympiad exam.', $prompt];
    }
}
