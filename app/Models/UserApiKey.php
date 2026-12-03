<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's own provider key. Encrypted at rest and hidden from arrays/JSON, so it never reaches a response or a log. */
class UserApiKey extends Model
{
    protected $fillable = ['user_id', 'provider', 'api_key', 'last_four'];

    protected $hidden = ['api_key'];

    protected $casts = ['api_key' => 'encrypted'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
