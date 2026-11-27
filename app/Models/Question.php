<?php

// app\Models\Question.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    protected $fillable = ['title', 'text', 'section_id', 'description', 'content', 'max_marks'];

    protected $casts = ['max_marks' => 'float'];

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasMany<QuestionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(QuestionTranslation::class);
    }
}
