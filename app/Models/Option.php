<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $votes number of delegations that voted for this option (accessor)
 */
class Option extends Model
{
    use HasFactory;

    protected $fillable = ['poll_id', 'name'];

    /** @return BelongsTo<Poll, $this> */
    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    /** Delegations that voted for this option. */
    public function getVotesAttribute(): int
    {
        // The accessor shadows the relation, so an eager-loaded `votes` relation or a
        // withCount('votes') is used when present instead of one query per option.
        if (array_key_exists('votes_count', $this->attributes)) {
            return (int) $this->attributes['votes_count'];
        }

        return $this->relationLoaded('votes') ? $this->getRelation('votes')->count() : $this->votes()->count();
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}
