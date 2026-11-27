<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }
}
