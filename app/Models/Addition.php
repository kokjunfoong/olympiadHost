<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Addition extends Model
{
    protected $fillable = ['type', 'content', 'image_path', 'pdf_path'];
}
