<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /** Own drafts, plus every translation that has a question in a shared section. */
    public function scopeDownloadableBy(Builder $query, User $user): Builder
    {
        $ids = $user->draftDelegationIds();
        if ($ids === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn('delegation_id', $ids)->orWhereIn('id',
            QuestionTranslation::query()
                ->join('questions', 'questions.id', '=', 'question_translations.question_id')
                ->join('sections', 'sections.id', '=', 'questions.section_id')
                ->where('sections.is_shared', true)
                ->select('question_translations.translation_id')));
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
}
