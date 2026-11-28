<?php

namespace App\Support;

use InvalidArgumentException;

/** What a requested test account may hold. Everything is derived from Permissions, so the login-page list cannot drift. */
final class TestAccountPolicy
{
    public const DEFAULT_DENIED = ['set-questions', 'manage-exam', 'manage-users'];

    public const MAX_ITEMS = 12;

    public const DESCRIPTIONS = [
        'read-only' => 'Look at everything, change nothing.',
        'translator' => 'Read and write translations.',
        'grader' => 'Read and enter marks.',
        'voter' => 'Read and vote in polls.',
        'reviewer' => Permissions::LABELS['reviewer'].': read the marks, approve them or send them back.',
        'review' => 'Approve submitted marks or send them back.',
        'participant' => 'Read, comment and vote.',
        'examiner' => 'Translate, comment, vote and grade.',
        'leader' => 'The usual delegation leader: translate, comment, vote and grade (and write own sections on the demo).',
        'delegation-full' => 'Everything a leader can do, plus manage polls.',
        'view' => 'See questions, translations and results.',
        'translate' => 'Write and submit translations.',
        'comment' => 'Post comments and questions.',
        'vote' => 'Vote in polls.',
        'grade' => 'Enter and edit marks.',
        'manage-polls' => 'Create and edit polls (tournament-wide, so only effective as a global grant).',
        'set-questions' => 'Write the exam questions.',
        'manage-exam' => 'Control exam settings.',
        'manage-users' => 'Administer user accounts.',
        'manage-students' => 'Add and edit the profiles of the delegation\'s own students.',
        'author' => 'Write the delegation\'s own practice sections and questions (demo flag olym.demo.leader_authoring).',
    ];

    /** @return string[] */
    public static function denied(): array
    {
        return array_values(array_diff(self::DEFAULT_DENIED, (array) config('olym.provision.allow', [])));
    }

    /** @return array<string, string[]> bundle => permissions, minus any bundle containing a denied permission */
    public static function bundles(): array
    {
        return array_filter(Permissions::BUNDLES, fn (array $perms) => ! array_intersect($perms, self::denied()));
    }

    /** @return string[] */
    public static function permissions(): array
    {
        return array_values(array_diff(Permissions::ALL, self::denied()));
    }

    /** @return array<string, string> name => description, for the login note and the docs */
    public static function describedBundles(): array
    {
        return self::describe(array_keys(self::bundles()));
    }

    /** @return array<string, string> */
    public static function describedPermissions(): array
    {
        return self::describe(self::permissions());
    }

    private static function describe(array $names): array
    {
        return array_combine($names, array_map(fn ($n) => self::DESCRIPTIONS[$n] ?? $n, $names));
    }

    public static function country(string $input): string
    {
        $code = strtoupper(trim($input));
        if (! preg_match('/^[A-Z]{3}$/', $code) || ! in_array($code, (array) config('olym.provision.countries'), true)) {
            throw new InvalidArgumentException('Unknown country code; use an ISO 3166-1 alpha-3 code such as USA.');
        }

        return $code;
    }

    /** @return array{bundles: string[], permissions: string[]} */
    public static function parse(string $input): array
    {
        $items = array_values(array_unique(array_map(fn ($i) => strtolower(trim($i)), explode(',', $input))));
        $items = array_values(array_filter($items, fn ($i) => $i !== ''));
        if (! $items || count($items) > self::MAX_ITEMS) {
            throw new InvalidArgumentException('Give between 1 and '.self::MAX_ITEMS.' permissions or bundles, comma separated.');
        }

        $bundles = $permissions = [];
        foreach ($items as $item) {
            if (isset(self::bundles()[$item])) {
                $bundles[] = $item;
            } elseif (in_array($item, self::permissions(), true)) {
                $permissions[] = $item;
            } else {
                $shown = preg_match('/^[a-z0-9-]{1,32}$/', $item) ? $item : 'a malformed item';
                throw new InvalidArgumentException("Not a requestable permission or bundle: $shown.");
            }
        }

        return ['bundles' => $bundles, 'permissions' => $permissions];
    }

    /** Lower-cased, "+tag" removed, so one person cannot dodge the limit with aliases. */
    public static function requester(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }
        $email = strtolower(trim($input));
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The requester is not a valid email address.');
        }
        [$local, $domain] = explode('@', $email, 2);

        return explode('+', $local, 2)[0].'@'.$domain;
    }
}
