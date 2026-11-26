<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Poll extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'title', 'description', 'state', 'options', 'end_time'];

    protected $casts = ['end_time' => 'datetime'];

    /** Votes are accepted only while the poll is live and before its end time. */
    public function isOpen(): bool
    {
        return $this->state === 'live' && ($this->end_time === null || $this->end_time->isFuture());
    }

    // Define the relationship with the User model
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Define the relationship with the Option model
    public function options()
    {
        return $this->hasMany(Option::class);
    }
}
