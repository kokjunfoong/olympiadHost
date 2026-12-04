<?php

namespace App\Support;

use App\Models\Delegation;
use App\Models\TestAccountRequest;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class TestAccountProvisioner
{
    public const EXIT_ERROR = 1;

    public const EXIT_INVALID = 2;

    public const EXIT_REQUESTER_LIMIT = 3;

    public const EXIT_DAILY_CAP = 4;

    public const EXIT_IP_LIMIT = 5;

    /** The accounts of a generated team: email suffix => bundle. */
    public const TEAM = ['leader' => 'leader', 'grader' => 'grader', 'translator' => 'translator', 'reviewer' => 'reviewer'];

    /**
     * @return array{delegation: string, accounts: array<int, array{username: string, email: string, password: string, roles: string[]}>, expires_at: string, login_url: string}
     *
     * @throws ProvisionException
     */
    public function provision(string $country, string $perms, ?string $requester): array
    {
        try {
            $country = TestAccountPolicy::country($country);
            $parsed = TestAccountPolicy::parse($perms);
            $requester = TestAccountPolicy::requester($requester);
        } catch (\InvalidArgumentException $e) {
            throw new ProvisionException($e->getMessage(), self::EXIT_INVALID);
        }

        return $this->locked(fn () => $this->create($country, ['' => $parsed], $requester, null, false));
    }

    /**
     * The login-page team generator: one new delegation of $country with a leader, a grader, a
     * translator and a reviewer account, with capped AI (the per-user daily caps, config('ai.limits')). The team expires after
     * olym.team_generator.ttl_days, like provisioned accounts (olym:expire-test-accounts, LogoutExpiredTestAccount).
     * $ip (its /64 for IPv6, see network()) is hashed with the app key before it is stored. $recoveryEmail (optional) is stored on all
     * three accounts; their password reset links go there (see User::passwordResetAddress()).
     *
     * @return array{delegation: string, accounts: array<int, array{username: string, email: string, password: string, roles: string[]}>, expires_at: string, login_url: string, recovery_email: ?string}
     *
     * @throws ProvisionException
     */
    public function generateTeam(string $country, string $ip, ?string $recoveryEmail = null): array
    {
        try {
            $country = TestAccountPolicy::country($country);
            $recoveryEmail = RecoveryEmail::parse($recoveryEmail);
        } catch (\InvalidArgumentException $e) {
            throw new ProvisionException($e->getMessage(), self::EXIT_INVALID);
        }
        $accounts = array_map(fn (string $bundle) => ['bundles' => [$bundle], 'permissions' => []], self::TEAM);
        $ipHash = hash_hmac('sha256', self::network($ip), (string) config('app.key'));

        return $this->locked(fn () => $this->create($country, $accounts, null, $ipHash, true, $recoveryEmail));
    }

    /** The per-network key of an address: an IPv6 host can pick any address in its /64, so the /64 counts as one. */
    public static function network(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }
        $packed = (string) inet_pton($ip);

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    private function locked(\Closure $create): array
    {
        // One run at a time, so numbering and the limits cannot race; the unique
        // code and the retry below are the backstop where cache locks are per-host.
        return Cache::lock('olym-provision', 30)->block(15, function () use ($create) {
            for ($attempt = 1; ; $attempt++) {
                try {
                    return DB::transaction($create);
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt >= 5) {
                        throw new ProvisionException('Could not allocate a free delegation number.', self::EXIT_ERROR);
                    }
                }
            }
        });
    }

    /** @param  array<string, array{bundles: string[], permissions: string[]}>  $accounts  email suffix ('' = none) => grants */
    private function create(string $country, array $accounts, ?string $requester, ?string $ipHash, bool $generated, ?string $recoveryEmail = null): array
    {
        $this->enforceLimits($requester, $ipHash, $generated);

        $number = max((int) config('olym.provision.first_number'), 1 + (int) Delegation::where('country_code', $country)->max('number'));
        // Never reuse an address someone already holds (e.g. a self-registered usa-10@...): skip to a number whose
        // test addresses are all free rather than failing or touching that account.
        for ($skips = 0; $this->anyEmailTaken("$country-$number", array_keys($accounts)); $skips++) {
            if ($skips >= 50) {
                throw new ProvisionException('No free test account address for this country.', self::EXIT_ERROR);
            }
            $number++;
        }
        $expires = now()->addDays(max(1, (int) config($generated ? 'olym.team_generator.ttl_days' : 'olym.provision.ttl_days')));

        $delegation = Delegation::create([
            'name' => "$country $number (test)",
            'tag' => $country,
            'country_code' => $country,
            'number' => $number,
        ]);
        if ($delegation->code !== "$country-$number") {
            throw new UniqueConstraintViolationException(DB::getDefaultConnection(), 'delegation code taken', [], new \Exception('code'));
        }
        $delegation->forceFill(['expires_at' => $expires])->save();
        Translation::create(['language' => ProvisionLanguages::languageName($country), 'delegation_id' => $delegation->id]);

        $out = $userIds = $allRoles = [];
        foreach ($accounts as $suffix => $parsed) {
            $roles = array_merge($parsed['bundles'], $parsed['permissions']);
            $password = Str::password(20, symbols: false);
            $email = $this->accountEmail($delegation->code, $suffix);
            $name = $suffix === '' ? "{$delegation->code} test account" : "{$delegation->code} $suffix (test)";
            // The username is the address before "@" (mys-10-leader); anyEmailTaken() made sure it is free.
            $username = Str::before($email, '@');
            $user = User::create(['name' => $name, 'username' => $username, 'email' => $email, 'password' => $password]);
            $user->forceFill(['expires_at' => $expires, 'recovery_email' => $recoveryEmail])->save();

            foreach ($parsed['bundles'] as $bundle) {
                $user->grantRole($bundle, $delegation);
            }
            foreach ($parsed['permissions'] as $permission) {
                $user->grantPermission($permission, $delegation);
            }
            if (! $parsed['bundles'] && ! in_array('view', $parsed['permissions'], true)) {
                $user->grantPermission('view', $delegation);
            }

            Audit::record('test_account.provision', 'user', $user->id, $delegation, null, [
                'email' => $email, 'delegation' => $delegation->code, 'roles' => $roles, 'expires_at' => $expires?->toIso8601String(), 'requester' => $requester,
            ] + ($generated ? ['origin' => 'team_generator'] : []));

            $out[] = ['username' => $username, 'email' => $email, 'password' => $password, 'roles' => array_map([Permissions::class, 'label'], $roles)];
            $userIds[] = $user->id;
            $allRoles = array_merge($allRoles, $roles);
        }

        TestAccountRequest::create([
            'requester' => $requester,
            'ip_hash' => $ipHash,
            'country' => $country,
            'permissions' => array_values(array_unique($allRoles)),
            'delegation_code' => $delegation->code,
            'user_ids' => $userIds,
            'expires_at' => $expires,
        ]);

        return [
            'delegation' => $delegation->code,
            'accounts' => $out,
            'expires_at' => $expires?->toIso8601String(),
            'login_url' => route('login'),
        ] + ($generated ? ['recovery_email' => $recoveryEmail] : []);
    }

    private function accountEmail(string $code, string $suffix = ''): string
    {
        return strtolower($code).($suffix === '' ? '' : "-$suffix").'@'.strtolower((string) config('olym.provision.account_domain'));
    }

    /** @param  string[]  $suffixes */
    private function anyEmailTaken(string $code, array $suffixes): bool
    {
        $emails = array_map(fn ($s) => $this->accountEmail($code, (string) $s), $suffixes);

        // A username is the address before "@", so a clash on either skips the number.
        $usernames = array_map(fn ($e) => Str::before($e, '@'), $emails);

        return User::withoutGlobalScopes()
            ->where(fn ($q) => $q->whereIn(DB::raw('lower(email)'), $emails)->orWhereIn(DB::raw('lower(username)'), $usernames))
            ->exists();
    }

    private function enforceLimits(?string $requester, ?string $ipHash, bool $generated): void
    {
        if ($ipHash !== null) {
            $recent = TestAccountRequest::where('ip_hash', $ipHash)->where('created_at', '>', now()->subDay())->count();
            if ($recent >= max(1, (int) config('olym.team_generator.per_ip_per_day'))) {
                throw new ProvisionException('A team was already generated from your network today. Please try again tomorrow.', self::EXIT_IP_LIMIT);
            }
        }
        if ($requester !== null) {
            $recent = TestAccountRequest::where('requester', $requester)
                ->where('created_at', '>', now()->subDays((int) config('olym.provision.requester_window_days')))
                ->count();
            if ($recent >= (int) config('olym.provision.requester_limit')) {
                throw new ProvisionException('This requester has already received a test account recently.', self::EXIT_REQUESTER_LIMIT);
            }
        }

        // Separate caps: generator rows carry an ip_hash, host rows never do, so guests cannot use up the host's cap.
        $today = TestAccountRequest::where('created_at', '>', now()->subDay())
            ->when($generated, fn ($q) => $q->whereNotNull('ip_hash'), fn ($q) => $q->whereNull('ip_hash'))
            ->count();
        if ($today >= (int) config($generated ? 'olym.team_generator.daily_cap' : 'olym.provision.daily_cap')) {
            throw new ProvisionException('The daily limit of test accounts is reached; try again tomorrow.', self::EXIT_DAILY_CAP);
        }
    }

    /** Delete every expired test account and delegation with their grants; returns [users, delegations]. */
    public function expire(): array
    {
        $users = 0;
        $delegations = 0;

        User::whereNotNull('expires_at')->where('expires_at', '<=', now())->each(function (User $user) use (&$users) {
            DB::transaction(function () use ($user) {
                foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                    DB::table(config("permission.table_names.$table"))
                        ->where('model_type', User::class)->where('model_id', $user->id)->delete();
                }
                Audit::record('test_account.expire', 'user', $user->id, null, ['email' => $user->email, 'expires_at' => $user->expires_at]);
                $user->tokens()->delete();
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
                $user->delete();
            });
            $users++;
        });

        Delegation::whereNotNull('expires_at')->where('expires_at', '<=', now())->each(function (Delegation $d) use (&$delegations) {
            DB::transaction(function () use ($d) {
                Audit::record('test_account.expire', 'delegation', $d->id, $d, ['code' => $d->code, 'expires_at' => $d->expires_at]);
                Translation::where('delegation_id', $d->id)->delete();
                $d->delete();
            });
            $delegations++;
        });

        return [$users, $delegations];
    }
}
