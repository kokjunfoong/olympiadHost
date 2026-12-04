<?php

namespace App\Support;

use App\Models\Section;

/**
 * Plain text behind Copy all and Download .txt.
 * Built on the way out and never stored, so the passwords stay shown once.
 * What an account may do is read from Permissions::BUNDLES, not a second list.
 */
final class TeamCredentialsText
{
    public const MAX_LINE = 100;

    /**
     * @param  array{login_url:string,country:string,delegation:string,recovery_email?:string|null,accounts:list<array{username:string,email:string,password:string,roles?:list<string>}>}  $generated
     */
    public static function render(array $generated, ?string $generatedAt = null): string
    {
        $generatedAt ??= now()->format('Y-m-d H:i T');
        $recovery = $generated['recovery_email'] ?? null;

        $lines = [
            (string) config('app.name'),
            __('auth.log_in_at').': '.$generated['login_url'],
            __('auth.country').': '.$generated['country'],
            __('auth.delegation').': '.$generated['delegation'],
        ];
        if ($recovery) {
            $lines[] = __('auth.recovery_email').': '.$recovery;
        }
        $lines[] = __('auth.generated').': '.$generatedAt;
        $lines[] = '';
        array_push($lines, ...self::delegationLines());

        foreach ($generated['accounts'] as $account) {
            $roles = array_map(fn ($role) => (string) $role, $account['roles'] ?? []);
            $lines[] = '';
            $lines[] = __('auth.role').': '.implode(', ', $roles);
            $lines[] = __('auth.username').': '.$account['username'];
            $lines[] = __('auth.email').': '.$account['email'];
            $lines[] = __('auth.password').': '.$account['password'];
            array_push($lines, ...self::accountLines($roles));
        }

        $lines[] = '';
        array_push($lines, ...self::wrap(__('auth.credentials_ai_off')));
        array_push($lines, ...self::wrap(self::recoveryHint(is_string($recovery) ? $recovery : null)));

        return implode("\n", $lines)."\n";
    }

    public static function recoveryHint(?string $recoveryEmail): string
    {
        return $recoveryEmail
            ? __('auth.credentials_recovery_hint')
            : __('auth.credentials_no_recovery');
    }

    /** @return list<string> */
    private static function delegationLines(): array
    {
        $keys = [
            'auth.credentials_how_heading',
            'auth.credentials_how_team',
            'auth.credentials_how_grants',
            'auth.credentials_how_sees',
            'auth.credentials_how_vote',
            'auth.credentials_how_readonly',
            'auth.credentials_how_accounts',
            'auth.credentials_how_password',
        ];
        $lines = [];
        foreach ($keys as $key) {
            array_push($lines, ...self::wrap(__($key, ['days' => max(1, (int) config('olym.team_generator.ttl_days'))])));
        }

        return $lines;
    }

    /**
     * Two to four lines for a single team-generator bundle: one sentence, then the
     * permissions that bundle currently holds.
     *
     * @param  list<string>  $roles
     * @return list<string>
     */
    private static function accountLines(array $roles): array
    {
        $bundles = [];
        $perms = [];
        foreach ($roles as $role) {
            $key = self::bundleKey($role);
            if ($key !== null) {
                if (! in_array($key, $bundles, true)) {
                    $bundles[] = $key;
                }
                foreach (Permissions::BUNDLES[$key] as $perm) {
                    $perms[$perm] = true;
                }
            } elseif (in_array($role, Permissions::ALL, true)) {
                $perms[$role] = true;
            }
        }

        $lines = [];
        if ($bundles === []) {
            array_push($lines, ...self::wrap(__('auth.bundle_unlisted')));
        }
        foreach ($bundles as $bundle) {
            $key = 'auth.bundle_'.$bundle;
            // Leaders write questions only while leader authoring is on; say so only then.
            if ($bundle === 'leader' && ! Section::authoringEnabled()) {
                $key = 'auth.bundle_leader_no_authoring';
            }
            $sentence = __($key);
            if ($sentence === $key) {
                $sentence = __('auth.bundle_generic', ['bundle' => Permissions::label($bundle)]);
            }
            array_push($lines, ...self::wrap($sentence));
        }

        if (! Section::authoringEnabled()) {
            unset($perms['author']);
        }
        $labels = array_map([self::class, 'permissionLabel'], array_keys($perms));
        if ($labels === []) {
            array_push($lines, ...self::wrap(__('auth.credentials_ask_host')));
        } else {
            array_push($lines, ...self::wrap(__('auth.credentials_can', ['list' => implode(', ', $labels)])));
        }

        return $lines;
    }

    private static function bundleKey(string $role): ?string
    {
        $role = trim($role);
        if ($role === '') {
            return null;
        }
        if (isset(Permissions::BUNDLES[$role])) {
            return $role;
        }
        $byLabel = array_search($role, Permissions::LABELS, true);

        return is_string($byLabel) ? $byLabel : null;
    }

    private static function permissionLabel(string $permission): string
    {
        $key = 'auth.perm_'.str_replace('-', '_', $permission);
        $label = __($key);

        return $label === $key ? $permission : $label;
    }

    /** @return list<string> */
    private static function wrap(string $text): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }
            $next = $current === '' ? $word : $current.' '.$word;
            if (mb_strlen($next) > self::MAX_LINE && $current !== '') {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $next;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }
}
