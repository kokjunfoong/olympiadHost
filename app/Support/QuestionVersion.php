<?php

namespace App\Support;

use App\Models\Question;
use App\Models\QuestionLog;
use Illuminate\Database\Eloquent\Builder;

/** English title and content as of a questions_logs row, reconstructed from that history. */
final class QuestionVersion
{
    /** @return array{title: string, content: string} */
    public static function at(Question $question, int $logId): array
    {
        return [
            'title' => (string) self::field($question, $logId, 'title_update', $question->title),
            'content' => (string) self::field($question, $logId, 'update', $question->content),
        ];
    }

    private static function field(Question $question, int $logId, string $operation, mixed $current): ?string
    {
        $at = self::query($question, $operation)->where('id', '<=', $logId)->orderByDesc('id')->first();
        if ($at !== null) {
            return self::text($at->updated_content);
        }

        // No change of this field at or before the row: the next log's original is the value then.
        $next = self::query($question, $operation)->where('id', '>', $logId)->orderBy('id')->first();

        return $next !== null ? self::text($next->original_content) : self::text($current);
    }

    /** @return Builder<QuestionLog> */
    private static function query(Question $question, string $operation): Builder
    {
        return QuestionLog::query()->where('question_id', $question->id)->where('operation', $operation);
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
