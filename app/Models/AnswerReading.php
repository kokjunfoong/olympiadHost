<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Audit of one AI reading of an answer sheet; marks are only written when the examiner submits. */
class AnswerReading extends Model
{
    public const OK = 'ok';

    public const MALFORMED = 'malformed';

    public const FAILED = 'failed';

    protected $fillable = ['submission_id', 'user_id', 'provider', 'model', 'status', 'raw', 'parsed', 'error'];

    protected $casts = ['parsed' => 'array'];

    public function submission()
    {
        return $this->belongsTo(Submission::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
