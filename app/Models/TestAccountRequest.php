<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TestAccountRequest extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'permissions' => 'array',
        'user_ids' => 'array',
        'expires_at' => 'datetime',
    ];
}
