<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** One preferred translation of an English physics term, for every delegation or for one. */
class GlossaryTerm extends Model
{
    public const PROMPT_CAP = 40;

    protected $fillable = [
        'language',
        'english_term',
        'translated_term',
        'note',
        'delegation_id',
    ];

    protected $casts = [
        'delegation_id' => 'integer',
        'delegation_scope' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (GlossaryTerm $term): void {
            $term->english_norm = mb_strtolower(trim((string) $term->english_term), 'UTF-8');
            $term->delegation_scope = $term->delegation_id === null ? 0 : (int) $term->delegation_id;
        });
    }

    /** @return BelongsTo<Delegation, $this> */
    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class);
    }

    /** Title and body with markup removed, so a term is matched against the words a reader sees. */
    public static function plainText(string ...$parts): string
    {
        $text = html_entity_decode(strip_tags(implode(' ', $parts)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', $text);

        return trim(is_string($collapsed) ? $collapsed : $text);
    }

    /**
     * Site-wide and this delegation's terms, with the delegation row winning on the same English term.
     *
     * @return Collection<int, self>
     */
    public static function effective(string $language, ?int $delegationId): Collection
    {
        $rows = static::query()
            ->where('language', $language)
            ->where(function ($query) use ($delegationId) {
                $query->whereNull('delegation_id');
                if ($delegationId !== null) {
                    $query->orWhere('delegation_id', $delegationId);
                }
            })
            ->get();

        /** @var array<string, self> $byNorm */
        $byNorm = [];
        foreach ($rows as $row) {
            if (! isset($byNorm[$row->english_norm]) || $row->delegation_id !== null) {
                $byNorm[$row->english_norm] = $row;
            }
        }

        return collect(array_values($byNorm));
    }

    /**
     * Effective terms whose English text occurs in $plain as a whole word.
     *
     * @return Collection<int, self>
     */
    public static function matches(string $language, ?int $delegationId, string $plain): Collection
    {
        return static::effective($language, $delegationId)
            ->filter(fn (self $term): bool => $term->occursIn($plain))
            ->values();
    }

    /**
     * Glossary pairs for an AI translation of this question's source (not the title, which is not sent).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function promptPairsFor(QuestionTranslation $questionTranslation): array
    {
        $translation = $questionTranslation->translation;
        $delegationId = $translation->delegation_id;

        return static::promptPairs(
            (string) $translation->language,
            $delegationId === null ? null : (int) $delegationId,
            (string) $questionTranslation->question->content,
        );
    }

    /**
     * Longest English terms first, capped, so a specific phrase is not crowded out by shorter ones.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function promptPairs(string $language, ?int $delegationId, string $source): array
    {
        $terms = static::matches($language, $delegationId, static::plainText($source))->all();
        usort($terms, function (self $a, self $b): int {
            $byLength = mb_strlen($b->english_term) <=> mb_strlen($a->english_term);

            return $byLength !== 0 ? $byLength : strcmp($a->english_term, $b->english_term);
        });

        $pairs = [];
        foreach (array_slice($terms, 0, self::PROMPT_CAP) as $term) {
            $pairs[] = [$term->english_term, $term->translated_term];
        }

        return $pairs;
    }

    /**
     * \b is ASCII-only, so a letter or digit on either side is what makes "force" miss "forceful".
     */
    public function occursIn(string $plain): bool
    {
        $term = trim($this->english_term);
        if ($term === '' || $plain === '') {
            return false;
        }

        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/iu';

        return preg_match($pattern, $plain) === 1;
    }
}
