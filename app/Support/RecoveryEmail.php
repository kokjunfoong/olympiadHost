<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The optional recovery email of a generated team: password reset links for its accounts go there,
 * since their own addresses (at the test-account domain) are not real mailboxes.
 */
final class RecoveryEmail
{
    public const MAX = 254;

    /** @return array<int, mixed> */
    public static function rules(): array
    {
        return [
            'nullable',
            'string',
            'max:'.self::MAX,
            'email:rfc',
            function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && self::inTestDomain($value)) {
                    $fail(__('Use a real mailbox, not an address at :domain.', ['domain' => self::testDomain()]));
                }
            },
        ];
    }

    /** Lower-cased and trimmed; '' becomes null. */
    public static function normalize(?string $value): ?string
    {
        $value = Str::lower(trim((string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * The normalized address, or null when none was given.
     *
     * @throws \InvalidArgumentException when it is not a usable recovery address
     */
    public static function parse(?string $value): ?string
    {
        $value = self::normalize($value);
        if ($value !== null && Validator::make(['email' => $value], ['email' => self::rules()])->fails()) {
            throw new \InvalidArgumentException('The recovery email is not a valid address outside the test-account domain.');
        }

        return $value;
    }

    public static function testDomain(): string
    {
        return Str::lower((string) config('olym.provision.account_domain'));
    }

    /** True for an address at the test-account domain or one of its subdomains. */
    public static function inTestDomain(string $email): bool
    {
        $domain = Str::lower(Str::afterLast(trim($email), '@'));
        $test = self::testDomain();

        return $test !== '' && ($domain === $test || str_ends_with($domain, '.'.$test));
    }

    /** "jane@gmail.com" -> "j***@gmail.com": enough for the host to recognise it, not to copy it. */
    public static function mask(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return null;
        }

        return Str::substr($email, 0, 1).'***@'.Str::afterLast($email, '@');
    }
}
