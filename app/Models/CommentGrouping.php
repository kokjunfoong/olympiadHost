<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stored AI grouping run of a question's comments; every run is a new row, none is edited. */
class CommentGrouping extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['groups' => 'array', 'comment_count' => 'integer', 'created_at' => 'datetime'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isStale(int $currentCount): bool
    {
        return $this->comment_count !== $currentCount;
    }
}
