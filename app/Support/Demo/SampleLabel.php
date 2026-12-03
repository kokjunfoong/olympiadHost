<?php

namespace App\Support\Demo;

use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use Illuminate\Database\Eloquent\Model;

/**
 * Prefixes titles inserted by one olym:demo run. Take the watermark after migrate:fresh
 * and before seeding, then apply only after DemoContent and ShowcaseSetup, so a second
 * run can still find the labelled rows and rows that already existed stay untouched.
 * olym:simulate does not call this.
 */
final class SampleLabel
{
    public static function label(): string
    {
        return rtrim((string) config('olym.demo.sample_label'));
    }

    public static function prefix(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }
        $label = self::label();
        if ($label === '' || str_starts_with($title, $label)) {
            return $title;
        }

        return $label.' '.$title;
    }

    /** @return list<string> */
    public static function titles(string $plain): array
    {
        $labelled = self::prefix($plain);

        return $labelled === $plain ? [$plain] : [$plain, $labelled];
    }

    /**
     * Keep a title this run already prefixed. A plain stored title is written back as the
     * spec's title so the label step can prefix it once.
     */
    public static function keep(?string $plain, ?string $current): ?string
    {
        if ($plain === null) {
            return null;
        }

        return $current === self::prefix($plain) ? $current : $plain;
    }

    /** @return array{sections: int, questions: int, polls: int, question_translations: int} */
    public static function watermark(): array
    {
        return [
            'sections' => (int) Section::query()->max('id'),
            'questions' => (int) Question::query()->max('id'),
            'polls' => (int) Poll::query()->max('id'),
            'question_translations' => (int) QuestionTranslation::query()->max('id'),
        ];
    }

    /** @param array{sections: int, questions: int, polls: int, question_translations: int} $before */
    public static function apply(array $before): void
    {
        if (self::label() === '') {
            return;
        }
        self::retitle(Section::class, $before['sections']);
        self::retitle(Question::class, $before['questions']);
        self::retitle(Poll::class, $before['polls']);
        self::retitle(QuestionTranslation::class, $before['question_translations']);
    }

    /** @param class-string<Section|Question|Poll|QuestionTranslation> $model */
    private static function retitle(string $model, int $afterId): void
    {
        $model::query()->where('id', '>', $afterId)->whereNotNull('title')->orderBy('id')->each(function (Model $row): void {
            $title = $row->getAttribute('title');
            if (! is_string($title)) {
                return;
            }
            $next = self::prefix($title);
            if ($next !== $title) {
                $row->update(['title' => $next]);
            }
        });
    }
}
