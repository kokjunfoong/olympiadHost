<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One non-question page ahead of a section's questions: cover, rules, marking scheme. */
class SectionFrontPage extends Model
{
    protected $fillable = ['section_id', 'position', 'title', 'content'];

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
