<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;

/**
 * Login names: 3-50 characters of a-z 0-9 . _ -, starting with a letter or digit, unique
 * regardless of case. Never contains "@", so the login field can tell a username from an email.
 */
final class Username
{
    public const MIN = 3;

    public const MAX = 50;

    // D: "$" must not accept a trailing newline.
    public const PATTERN = '/^[a-z0-9][a-z0-9._-]*$/D';

    /**
     * The validation rules of a username field; pass the user's id to ignore their own name.
     * Callers lower-case the input first (normalize()), so "Host" is checked as "host".
     *
     * @return array<int, mixed>
     */
    public static function rules(?int $ignoreId = null, bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'min:'.self::MIN,
            'max:'.self::MAX,
            'not_regex:/@/',
            'regex:'.self::PATTERN,
            function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                if (is_string($value) && self::taken($value, $ignoreId)) {
                    $fail(__('admin.this_username_is_already_taken'));
                }
            },
        ];
    }

    public static function normalize(?string $value): string
    {
        return Str::lower(trim((string) $value));
    }

    public static function taken(string $username, ?int $ignoreId = null): bool
    {
        return User::withoutGlobalScopes()
            ->whereRaw('lower(username) = ?', [self::normalize($username)])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /** The email's local part, slugged to the allowed characters (not yet de-duplicated). */
    public static function base(string $email): string
    {
        return self::slug(Str::before($email, '@'));
    }

    public static function slug(string $value): string
    {
        $slug = preg_replace('/[^a-z0-9._-]+/', '-', Str::lower(Str::ascii($value))) ?? '';
        $slug = ltrim($slug, '._-');
        $slug = substr($slug, 0, self::MAX - 4);
        $slug = rtrim($slug, '._-');

        return strlen($slug) >= self::MIN ? $slug : str_pad($slug === '' ? 'user' : $slug.'-user', self::MIN, '0');
    }

    /** A free username for $email: its slugged local part, then -2, -3, ... */
    public static function fromEmail(string $email, ?int $ignoreId = null): string
    {
        $base = self::base($email);
        for ($candidate = $base, $n = 2; self::taken($candidate, $ignoreId); $n++) {
            $candidate = $base.'-'.$n;
        }

        return $candidate;
    }
}
