<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarkModerationEvent extends Model
{
    protected $fillable = ['delegation_id', 'section_id', 'user_id', 'from_state', 'to_state', 'reason'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
