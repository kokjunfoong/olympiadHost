<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class QuestionTranslation extends Model
{
    use HasFactory;

    /** Question history rows that change the English a translator has to follow. */
    public const SOURCE_OPERATIONS = ['update', 'title_update'];

    protected $table = 'question_translations';

    protected $fillable = ['question_id', 'translation_id', 'content', 'title', 'source_log_id'];

    protected $casts = [
        'source_log_id' => 'integer',
        'save_version' => 'integer',
    ];

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return BelongsTo<QuestionLog, $this> */
    public function sourceLog(): BelongsTo
    {
        return $this->belongsTo(QuestionLog::class, 'source_log_id');
    }

    /** The translated title, or the master title while none is written. */
    public function displayTitle(): string
    {
        $title = trim((string) $this->title);

        return $title !== '' ? $title : (string) $this->question->title;
    }

    /** Compare-and-swap token. updated_at is whole seconds, so a timestamp match cannot separate two saves in that second. */
    public function versionToken(): string
    {
        return (string) (int) $this->save_version;
    }

    public function isFinal(): bool
    {
        return $this->translation->isFinal($this->question->section_id);
    }

    /** @return BelongsTo<Translation, $this> */
    public function translation(): BelongsTo
    {
        return $this->belongsTo(Translation::class);
    }

    public static function latestSourceLogId(int $questionId): ?int
    {
        $id = QuestionLog::query()
            ->where('question_id', $questionId)
            ->whereIn('operation', self::SOURCE_OPERATIONS)
            ->max('id');

        return $id === null ? null : (int) $id;
    }

    /** `questions.logs?since=` for the English this translation was checked against. 0 means before any such log. */
    public function sourceSince(): int
    {
        return $this->source_log_id ?? 0;
    }

    /** Record that the translator has the English as of the question's latest content or title log. */
    public function stampSource(): void
    {
        $this->source_log_id = self::latestSourceLogId((int) $this->question_id);
        $this->save();
    }

    /**
     * The English version a save may record. $posted counts only when it is a content or title
     * log of this question and not newer than the latest; a missing or forged id uses the latest.
     */
    public static function acceptedSourceLogId(int $questionId, mixed $posted): ?int
    {
        $latest = self::latestSourceLogId($questionId);
        if (is_string($posted) && ctype_digit($posted)) {
            $posted = (int) $posted;
        }
        if (! is_int($posted) || $posted <= 0) {
            return $latest;
        }
        if ($latest !== null && $posted > $latest) {
            return $latest;
        }

        $belongs = QuestionLog::query()
            ->whereKey($posted)
            ->where('question_id', $questionId)
            ->whereIn('operation', self::SOURCE_OPERATIONS)
            ->exists();

        return $belongs ? $posted : $latest;
    }

    /** Existing rows match the latest English; a question with no content or title log stays unchecked-by-log. */
    public static function backfillSourceLogIds(): void
    {
        DB::update(<<<'SQL'
            update question_translations
            set source_log_id = (
                select max(questions_logs.id)
                from questions_logs
                where questions_logs.question_id = question_translations.question_id
                  and questions_logs.operation in ('update', 'title_update')
            )
            SQL);
    }

    /**
     * Stale when a later content or title log exists.
     * A null stamp means "checked when no such log existed", so a log that appears afterwards is stale.
     * A stamp that is not an update/title_update log of this same question does not count, so another
     * question's log id cannot clear the flag.
     *
     * @param  Builder<QuestionTranslation>  $query
     * @return Builder<QuestionTranslation>
     */
    public function scopeOutdated(Builder $query): Builder
    {
        return $query->whereExists(function (QueryBuilder $log) {
            $log->from('questions_logs as later')
                ->whereColumn('later.question_id', 'question_translations.question_id')
                ->whereIn('later.operation', self::SOURCE_OPERATIONS)
                ->where(function (QueryBuilder $w) {
                    $w->whereNull('question_translations.source_log_id')
                        ->orWhereColumn('later.id', '>', 'question_translations.source_log_id')
                        ->orWhereNotExists(function (QueryBuilder $src) {
                            $src->from('questions_logs as src')
                                ->whereColumn('src.id', 'question_translations.source_log_id')
                                ->whereColumn('src.question_id', 'question_translations.question_id')
                                ->whereIn('src.operation', self::SOURCE_OPERATIONS);
                        });
                });
        });
    }

    public function isOutdated(): bool
    {
        return static::query()->whereKey($this->getKey())->outdated()->exists();
    }
}
