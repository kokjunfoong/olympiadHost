<?php

namespace App\Models;

use App\Models\Student;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Delegation extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'tag',
        'country_code',
        'number',
        'code',
    ];

    protected static function booted(): void
    {
        static::creating(function (Delegation $d) {
            $d->country_code = strtoupper($d->country_code ?: substr((string) ($d->tag ?: $d->name), 0, 3));
            if (! $d->code) {
                $base = $d->number ? $d->country_code . '-' . $d->number : strtoupper((string) ($d->tag ?: $d->name));
                $code = $base;
                for ($n = 2; static::where('code', $code)->exists(); $n++) {
                    $code = $base . '-' . $n;
                }
                $d->code = $code;
            }
            $d->code = strtoupper($d->code);
        });
    }

    /** The delegation a legacy `users.team` string names: by name or code, ignoring case. */
    public static function findByTeam(?string $team): ?self
    {
        $team = trim((string) $team);
        if ($team === '') {
            return null;
        }

        return static::whereRaw('lower(name) = ?', [strtolower($team)])
            ->orWhereRaw('lower(code) = ?', [strtolower($team)])
            ->orderBy('id')
            ->first();
    }

    public function translation()
    {
        return $this->hasMany(Translation::class);
    }

    public function students()
    {
        return $this->hasMany(Student::class);
    }
}
