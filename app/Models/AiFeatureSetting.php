<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiFeatureSetting extends Model
{
    protected $fillable = ['feature', 'provider', 'model', 'temperature', 'max_tokens', 'fallback_provider', 'fallback_model'];

    protected $casts = ['temperature' => 'float', 'max_tokens' => 'integer'];
}
