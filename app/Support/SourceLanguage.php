<?php

namespace App\Support;

use App\Models\GlossaryTerm;
use App\Models\Question;
use App\Models\Section;
use App\Models\Translation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The one language the paper is written in. Stored once; the env var only fills an empty table. */
final class SourceLanguage
{
    private const MEMO = 'olym.source-language';

    /** Read-only: the stored language, else the env value. Only the migration and change() write. Memoised on the app instance, so a new app (each test, each request) starts clean. */
    public static function current(): string
    {
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }
        $language = self::stored() ?? self::configured();
        app()->instance(self::MEMO, $language);

        return $language;
    }

    /** Drop the memoised read, after any direct write to the table. */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
    }

    public static function locked(): bool
    {
        return Section::query()->exists()
            || Question::query()->exists()
            || Translation::query()->exists()
            || GlossaryTerm::query()->exists();
    }

    /** Same name, or two spellings of one app locale ("Français" and "French", "ms" and "Malay"). */
    public static function same(string $language): bool
    {
        if (mb_strtolower(trim($language)) === mb_strtolower(self::current())) {
            return true;
        }
        $locale = (new Translation(['language' => $language]))->documentLocale();

        return $locale !== null && $locale === self::locale();
    }

    public static function locale(): ?string
    {
        return (new Translation(['language' => self::current()]))->documentLocale();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $render
     * @return T
     */
    public static function inLocale(callable $render): mixed
    {
        $previous = app()->getLocale();
        $locale = self::locale();
        if ($locale !== null) {
            app()->setLocale($locale);
        }
        try {
            return $render();
        } finally {
            app()->setLocale($previous);
        }
    }

    public static function normalize(string $language): string
    {
        $language = trim($language);
        if ($language === '' || mb_strlen($language) > 255 || preg_match('/[\r\n\x00]/', $language) === 1) {
            throw new \InvalidArgumentException('The source language must be one line of at most 255 characters.');
        }

        return $language;
    }

    public static function change(string $language, bool $force = false): void
    {
        $language = self::normalize($language);

        DB::transaction(function () use ($language, $force) {
            $row = DB::table('source_languages')->orderBy('id')->lockForUpdate()->first();
            if (! $force && self::locked()) {
                throw new \RuntimeException('The source language is fixed.');
            }

            $before = self::stored() ?? self::configured();
            if ($row === null) {
                DB::table('source_languages')->insert([
                    'language' => $language,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('source_languages')->where('id', $row->id)->update([
                    'language' => $language,
                    'updated_at' => now(),
                ]);
            }
            Audit::record(
                'source-language.update',
                'source_language',
                null,
                null,
                ['language' => $before],
                ['language' => $language],
                actor: auth()->user() ?: false,
            );
        });
        self::flush();
    }

    /** The env value when it differs from the stored language, else null. */
    public static function envMismatch(): ?string
    {
        $stored = self::stored();
        $configured = self::configured();

        return $stored !== null && $stored !== $configured ? $configured : null;
    }

    private static function stored(): ?string
    {
        if (! Schema::hasTable('source_languages')) {
            return null;
        }
        foreach (DB::table('source_languages')->orderBy('id')->pluck('language') as $language) {
            if (is_string($language) && trim($language) !== '') {
                return trim($language);
            }
        }

        return null;
    }

    private static function configured(): string
    {
        $configured = config('olym.source_language', 'English');
        $configured = is_string($configured) ? trim($configured) : '';

        return $configured !== '' ? $configured : 'English';
    }
}
