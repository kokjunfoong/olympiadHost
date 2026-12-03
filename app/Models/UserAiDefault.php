<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAiDefault extends Model
{
    protected $fillable = ['user_id', 'feature', 'provider', 'model'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
