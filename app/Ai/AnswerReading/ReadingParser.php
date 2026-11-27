<?php

namespace App\Ai\AnswerReading;

use App\Models\Question;
use Illuminate\Support\Collection;

/**
 * Strict reader of the model's JSON. The reply is data only: unknown question ids are dropped,
 * marks clamped to [0, max_marks] in half points, non-numeric marks and confidences discarded.
 */
final class ReadingParser
{
    public const MAX_TRANSCRIPTION = 5000;

    public const MAX_REASONING = 500;

    /**
     * @param  Collection<int,Question>  $questions  the section's questions
     * @return array<int,array{question_id:int,transcription:string,suggested_mark:?float,confidence:?float,reasoning:string}> keyed by question id
     *
     * @throws SheetRejected when the reply is not usable
     */
    public static function parse(string $raw, Collection $questions): array
    {
        if (mb_strlen($raw) > (int) config('ai.answer_reading.max_reply_chars', 100000)) {
            throw new SheetRejected('The AI reply was too long to use.');
        }

        $json = trim($raw);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $json, $m)) {
            $json = $m[1];
        }

        $data = json_decode($json, true, 8);
        if (is_array($data) && array_is_list($data)) {
            $data = ['answers' => $data];
        }
        if (! is_array($data) || ! isset($data['answers']) || ! is_array($data['answers']) || ! array_is_list($data['answers'])) {
            throw new SheetRejected('The AI reply could not be understood. No marks were changed; please try again or enter marks by hand.');
        }

        $byId = $questions->keyBy('id');
        $out = [];
        foreach ($data['answers'] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = $item['question_id'] ?? null;
            if (is_string($id) && ctype_digit($id)) {
                $id = (int) $id;
            }
            if (! is_int($id) || ! $byId->has($id) || isset($out[$id])) {
                continue;
            }

            $out[$id] = [
                'question_id' => $id,
                'transcription' => self::text($item['transcription'] ?? '', self::MAX_TRANSCRIPTION),
                'suggested_mark' => self::mark($item['suggested_mark'] ?? null, $byId[$id]->max_marks),
                'confidence' => self::confidence($item['confidence'] ?? null),
                'reasoning' => self::text($item['reasoning'] ?? '', self::MAX_REASONING),
            ];
        }

        if ($out === []) {
            throw new SheetRejected('The AI reply named none of this section\'s questions. No marks were changed.');
        }

        return $out;
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr($value, 0, $max) : '';
    }

    private static function mark(mixed $value, ?float $max): ?float
    {
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }
        $mark = max(0.0, (float) $value);
        if ($max !== null) {
            $mark = min($mark, $max);
        }

        // The marking table accepts half points.
        return floor($mark * 2) / 2;
    }

    private static function confidence(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? max(0.0, min(1.0, (float) $value)) : null;
    }
}
