<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A delegation's translation of one section is final: read-only until reopened. */
class TranslationFinalisation extends Model
{
    protected $fillable = ['translation_id', 'section_id', 'finalised_by'];

    public function finaliser()
    {
        return $this->belongsTo(User::class, 'finalised_by');
    }
}
