<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A delegation's translation of one front page. */
class FrontPageTranslation extends Model
{
    protected $fillable = ['translation_id', 'front_page_id', 'title', 'content'];
}
