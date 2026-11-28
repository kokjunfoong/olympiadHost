<?php

namespace App\Models;

use App\Models\Mark;
use App\Models\Delegation;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Student extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     */
    protected $fillable = [
        'name',
        'age',
        'school',
        'country',
        'delegation_id',
        'serialNo',
    ];

    /** @return BelongsTo<Delegation, $this> */
    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class);
    }

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function getMarksForQuestion($studentId, $questionId)
    {
        $mark = Mark::where('student_id', $studentId)
                    ->where('question_id', $questionId)
                    ->first();

        return $mark ? $mark->marks : null;
    }

}
