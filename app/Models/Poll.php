<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poll extends Model
{
    use HasFactory;

    /** Longest deadline a form accepts: ten years, in minutes. */
    public const MAX_MINUTES = 5_256_000;

    protected $fillable = ['user_id', 'title', 'description', 'state', 'end_time'];

    protected $casts = ['end_time' => 'datetime'];

    /** Deadlines this far out are the "never closes" sentinel some forms store. */
    public function hasDeadline(): bool
    {
        return $this->end_time !== null && $this->end_time->year < 9000;
    }

    /** Votes are accepted only while the poll is live and before its end time. */
    public function isOpen(): bool
    {
        return $this->state === 'live' && ($this->end_time === null || $this->end_time->isFuture());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Option, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class);
    }
}
