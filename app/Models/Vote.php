<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A delegation's single vote in a poll; user_id is the member who cast or last changed it. */
class Vote extends Model
{
    use HasFactory;

    protected $fillable = ['poll_id', 'option_id', 'delegation_id', 'user_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function option()
    {
        return $this->belongsTo(Option::class);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    public function poll()
    {
        return $this->belongsTo(Poll::class);
    }
}
