<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionTranslation extends Model
{
    use HasFactory;

    protected $table = 'question_translations';

    protected $fillable = ['question_id', 'translation_id', 'content'];

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function isFinal(): bool
    {
        return $this->translation->isFinal($this->question->section_id);
    }

    /** @return BelongsTo<Translation, $this> */
    public function translation(): BelongsTo
    {
        return $this->belongsTo(Translation::class);
    }
}
