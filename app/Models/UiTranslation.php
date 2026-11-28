<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A host-edited UI string; it overrides the value in lang/<locale>/<group>.php. */
class UiTranslation extends Model
{
    protected $fillable = ['locale', 'key', 'value', 'updated_by'];
}
