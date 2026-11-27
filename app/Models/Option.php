<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Option extends Model
{
    use HasFactory;

    protected $fillable = ['poll_id', 'name'];

    public function poll()
    {
        return $this->belongsTo(Poll::class);
    }

    /** Delegations that voted for this option. */
    public function getVotesAttribute(): int
    {
        return $this->votes()->count();
    }

    public function votes()
    {
        return $this->hasMany(Vote::class);
    }
}
