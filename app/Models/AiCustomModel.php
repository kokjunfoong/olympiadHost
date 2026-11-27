<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiCustomModel extends Model
{
    protected $fillable = ['provider', 'model', 'input_price', 'output_price', 'vision'];

    protected $casts = ['input_price' => 'float', 'output_price' => 'float', 'vision' => 'boolean'];
}
