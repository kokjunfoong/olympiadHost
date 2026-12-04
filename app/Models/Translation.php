<?php

namespace App\Models;

use App\Support\ProvisionLanguages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Translation extends Model
{
    use HasFactory;

    protected $table = 'translations';

    protected $fillable = [
        'language',
        'delegation_id',
    ];

    /** The language name in the UI language, for display only; the stored name stays English. */
    protected function languageLabel(): Attribute
    {
        return Attribute::get(fn () => ProvisionLanguages::display((string) $this->language));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->canViewDraftsOf($this->delegation_id);
    }

    /** Lists use this scope; single records use isVisibleTo / view-drafts. Both read draftDelegationIds(). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->draftDelegationIds();

        return $ids === null ? $query : $query->whereIn('delegation_id', $ids);
    }

    /** Own drafts, plus every translation finalised in a shared section; other delegations' unfinished drafts stay private. */
    public function scopeDownloadableBy(Builder $query, User $user): Builder
    {
        $ids = $user->draftDelegationIds();
        if ($ids === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn('delegation_id', $ids)->orWhereIn('id',
            TranslationFinalisation::query()
                ->join('sections', 'sections.id', '=', 'translation_finalisations.section_id')
                ->where('sections.is_shared', true)
                ->select('translation_finalisations.translation_id')));
    }

    /**
     * The UI locale whose words (Section:, FINAL) belong in this translation's PDFs, so the document reads in its
     * own language whoever downloads it. Language is free text; null when it is not one of the app's locales.
     */
    public function documentLocale(): ?string
    {
        return match (mb_strtolower(trim((string) $this->language))) {
            'english', 'en' => 'en',
            'chinese', 'simplified chinese', 'mandarin', 'zh', 'zh_cn', '中文', '简体中文' => 'zh_CN',
            'malay', 'bahasa melayu', 'ms' => 'ms',
            'spanish', 'español', 'espanol', 'es' => 'es',
            'french', 'français', 'francais', 'fr' => 'fr',
            default => null,
        };
    }

    /** @return HasMany<TranslationFinalisation, $this> */
    public function finalisations(): HasMany
    {
        return $this->hasMany(TranslationFinalisation::class);
    }

    public function isFinal(int|string $sectionId): bool
    {
        return $this->finalisations()->where('section_id', $sectionId)->exists();
    }

    /** @return int[] */
    public function finalSectionIds(): array
    {
        return $this->finalisations()->pluck('section_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Final in every section of the olympiad (and there is at least one). */
    public function isFinalOlympiad(): bool
    {
        $sections = Section::count();

        return $sections > 0 && $this->finalisations()->count() >= $sections;
    }

    /** Idempotent under a race: the unique (translation, section) index absorbs a second insert. */
    public function finalise(int|string $sectionId, User $by): bool
    {
        return $this->finalisations()->insertOrIgnore([[
            'translation_id' => $this->id, 'section_id' => $sectionId, 'finalised_by' => $by->id,
            'created_at' => now(), 'updated_at' => now(),
        ]]) > 0;
    }

    public function reopen(int|string $sectionId): bool
    {
        return $this->finalisations()->where('section_id', $sectionId)->delete() > 0;
    }

    /** @return BelongsTo<Delegation, $this> */
    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class);
    }

    /** @return HasMany<QuestionTranslation, $this> */
    public function questionTranslations(): HasMany
    {
        return $this->hasMany(QuestionTranslation::class);
    }
}
