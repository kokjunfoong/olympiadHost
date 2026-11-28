<?php

namespace App\Support\Showcase;

use App\Enums\Role;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * The fixed demo logins olym:demo always creates (password "password"), for
 * recording clips. Delegation accounts sit on delegations the demo tournament fills.
 */
final class DemoLogins
{
    public const PASSWORD = 'password';

    /** The demo tournament's delegations: rows shaped like TournamentScenario::COUNTRIES. */
    public const COUNTRIES = [
        ['Malaysia', 'MYS', null, 'Malay'],
        ['France', 'FRA', null, 'French'],
        ['United States', 'USA', 10, 'English'],
        ['United States', 'USA', 11, 'English (US)'],
    ];

    /** email => [name, legacy role or bundle, delegation code (null = every delegation)] */
    public const ACCOUNTS = [
        'host@demo.test' => ['Olivia Host', Role::Host, null],
        'admin@demo.test' => ['Adam Admin', Role::Admin, null],
        'readonly@demo.test' => ['Rita Readonly', 'read-only', null],
        'leader.usa11@demo.test' => ['USA-11 Leader', 'leader', 'USA-11'],
        'grader.usa10@demo.test' => ['USA-10 Grader', 'grader', 'USA-10'],
        'translator.usa10@demo.test' => ['USA-10 Translator', 'translator', 'USA-10'],
    ];

    /**
     * Creates the missing accounts (existing ones are left as they are) and
     * returns the logins table: [email, password, access].
     *
     * @return list<array{0:string,1:string,2:string}>
     */
    public static function ensure(): array
    {
        $rows = [];
        foreach (self::ACCOUNTS as $email => [$name, $grant, $code]) {
            $delegation = $code === null ? null : self::delegation($code);
            if (! User::where('email', $email)->exists()) {
                $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make(self::PASSWORD)]);
                if ($grant instanceof Role) {
                    $user->forceFill(['role_id' => (string) $grant->value]);
                }
                // The tour would cover the Showcase page in a recording; the Showcase card restarts it.
                $user->forceFill(['email_verified_at' => now(), 'tour_version' => (int) config('olym.tour_version', 1), 'tour_completed_at' => now()])->save();
                if (is_string($grant)) {
                    $user->grantRole($grant, $delegation);
                }
            }
            $rows[] = [$email, self::PASSWORD, ($grant instanceof Role ? strtolower($grant->name) : $grant).' on '.($code ?? 'every delegation')];
        }

        return $rows;
    }

    public static function host(): ?User
    {
        return User::where('email', 'host@demo.test')->first();
    }

    private static function delegation(string $code): Delegation
    {
        if ($found = Delegation::where('code', $code)->first()) {
            return $found;
        }
        [$tag, $number] = explode('-', $code) + [1 => null];

        return Delegation::create(['name' => 'United States '.$number, 'tag' => $tag, 'number' => $number === null ? null : (int) $number]);
    }
}
