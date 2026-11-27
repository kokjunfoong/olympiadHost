<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit of one AI reading of an answer sheet; marks are only written when the examiner submits. */
class AnswerReading extends Model
{
    public const OK = 'ok';

    public const MALFORMED = 'malformed';

    public const FAILED = 'failed';

    protected $fillable = ['submission_id', 'user_id', 'provider', 'model', 'status', 'raw', 'parsed', 'error'];

    protected $casts = ['parsed' => 'array'];

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
