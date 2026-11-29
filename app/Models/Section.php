<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     */
    protected $fillable = [
        'title',
        'description',
        'owner_delegation_id',
    ];

    protected function casts(): array
    {
        return ['is_shared' => 'boolean'];
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /** @return HasMany<SectionFrontPage, $this> */
    public function frontPages(): HasMany
    {
        return $this->hasMany(SectionFrontPage::class)->orderBy('position')->orderBy('id');
    }

    // In Section.php
    public function submissions()
    {
        return $this->hasMany(Submission::class);
    }

    /** @return BelongsTo<Delegation, $this> */
    public function ownerDelegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class, 'owner_delegation_id');
    }

    public static function authoringEnabled(): bool
    {
        return (bool) config('olym.demo.leader_authoring');
    }

    /** The host's exam: the sections results, the global PDF set and every delegation share. */
    public function scopeOfficial(Builder $query): void
    {
        $query->whereNull('owner_delegation_id');
    }

    /** Official sections plus the ones this delegation wrote itself. */
    public function scopeForDelegation(Builder $query, int|string|null $delegationId): void
    {
        $query->where(fn ($q) => $q->whereNull('owner_delegation_id')->orWhere('owner_delegation_id', (int) $delegationId));
    }

    /**
     * Official sections, plus delegation-owned ones for that delegation's members.
     * The host (set-questions or manage-exam on every delegation) sees them all.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $ids = self::memberDelegationIds($user);
        if ($ids === null) {
            return;
        }
        $query->where(fn ($q) => $q->whereNull('owner_delegation_id')->orWhereIn('owner_delegation_id', $ids));
    }

    public function isVisibleTo(?User $user): bool
    {
        if ($this->owner_delegation_id === null) {
            return true;
        }
        $ids = self::memberDelegationIds($user);

        return $ids === null || in_array((int) $this->owner_delegation_id, $ids, true);
    }

    /**
     * PDF viewing and downloading only: a shared section is readable by everyone.
     * Never use this for editing, marking, moderation or translating; those keep isVisibleTo.
     */
    public function isDownloadableBy(?User $user): bool
    {
        return $this->is_shared || $this->isVisibleTo($user);
    }

    /** Sections whose PDFs this user may download: the ones they see plus every shared one. */
    public function scopeDownloadableBy(Builder $query, ?User $user): void
    {
        $ids = self::memberDelegationIds($user);
        if ($ids === null) {
            return;
        }
        $query->where(fn ($q) => $q->whereNull('owner_delegation_id')->orWhereIn('owner_delegation_id', $ids)->orWhere('is_shared', true));
    }

    /** The host edits every section; a leader only their own delegation's, and only while the demo flag is on. */
    public function canBeAuthoredBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isGloballyGranted('set-questions')) {
            return true;
        }

        return self::authoringEnabled() && $this->owner_delegation_id !== null
            && $user->hasPermissionIn('author', (int) $this->owner_delegation_id);
    }

    /** The delegation a new section by this leader belongs to, or null when they may not author one. */
    public static function authoringDelegationFor(?User $user): ?int
    {
        if (! $user || ! self::authoringEnabled()) {
            return null;
        }
        foreach ($user->permissionMap() as $team => $perms) {
            if ($team !== Permissions::GLOBAL_TEAM && isset($perms['author'])) {
                return (int) $team;
            }
        }

        return null;
    }

    /** @return int[]|null null = every delegation */
    private static function memberDelegationIds(?User $user): ?array
    {
        if (! $user) {
            return [];
        }
        if ($user->isGloballyGranted('set-questions') || $user->isGloballyGranted('manage-exam')) {
            return null;
        }
        $map = $user->permissionMap();

        return array_values(array_map('intval', array_filter(array_keys($map), fn ($id) => (int) $id !== Permissions::GLOBAL_TEAM && ! empty($map[$id]))));
    }
}
