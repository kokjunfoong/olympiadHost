<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * @property-read string $label
 * @property-read string $display_name
 */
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

    /** The name without the code, country names translated like label does. */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->countryName() ?? $this->name);
    }

    protected function label(): Attribute
    {
        return Attribute::get(function () {
            $name = $this->countryName() ?? $this->name;

            return $this->code ? $name.' ('.$this->code.')' : $name;
        });
    }

    private function countryName(): ?string
    {
        $code = strtoupper((string) $this->country_code);
        if ($code === '') {
            return null;
        }
        $key = 'countries.'.$code;
        if (Lang::has($key, 'en')) {
            return strcasecmp(trim((string) $this->name), (string) __($key, [], 'en')) === 0 ? (string) __($key) : null;
        }
        if (! class_exists(\Locale::class)) {
            return null;
        }
        // Translate only a plain country name; a custom name ("Malaysia Juniors") is kept as entered.
        $english = \Locale::getDisplayRegion('-'.$code, 'en');
        if ($english === '' || strtoupper($english) === $code || strcasecmp(trim((string) $this->name), $english) !== 0) {
            return null;
        }
        $name = \Locale::getDisplayRegion('-'.$code, app()->getLocale());

        return $name !== '' && strtoupper($name) !== $code ? $name : null;
    }

    protected static function booted(): void
    {
        static::deleteGrantsWithDelegation();

        static::creating(function (Delegation $d) {
            $d->country_code = strtoupper($d->country_code ?: substr((string) ($d->tag ?: $d->name), 0, 3));
            if (! $d->code) {
                $base = $d->number ? $d->country_code.'-'.$d->number : strtoupper((string) ($d->tag ?: $d->name));
                $code = $base;
                for ($n = 2; static::where('code', $code)->exists(); $n++) {
                    $code = $base.'-'.$n;
                }
                $d->code = $code;
            }
            $d->code = strtoupper($d->code);
        });
    }

    /** Grants on a deleted delegation must not pass to a later one that reuses its id. */
    protected static function deleteGrantsWithDelegation(): void
    {
        static::deleted(function (Delegation $d) {
            foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                DB::table(config("permission.table_names.$table"))->where('team_id', $d->id)->delete();
            }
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
