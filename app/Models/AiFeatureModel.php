<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiFeatureModel extends Model
{
    protected $fillable = ['feature', 'provider', 'model', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];
}
