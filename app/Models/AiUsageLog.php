<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsageLog extends Model
{
    protected $fillable = [
        'feature', 'provider', 'model', 'input_tokens', 'output_tokens', 'duration_ms',
        'cost', 'success', 'is_fallback', 'error', 'chosen_by_user', 'source', 'user_id', 'user_key',
    ];

    protected $casts = ['success' => 'boolean', 'is_fallback' => 'boolean', 'chosen_by_user' => 'boolean', 'cost' => 'float', 'user_key' => 'boolean'];
}
