<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail of publishing and unpublishing the results. The newest row is
 * the current state; no row means unpublished.
 */
class ResultsPublicationEvent extends Model
{
    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    protected $fillable = ['action', 'user_id', 'reason', 'pending_pairs'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function isPublished(): bool
    {
        return static::orderByDesc('id')->value('action') === self::PUBLISHED;
    }
}
