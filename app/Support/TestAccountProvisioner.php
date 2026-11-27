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

    /**
     * @return array{delegation: string, accounts: array<int, array{email: string, password: string, roles: string[]}>, expires_at: string, login_url: string}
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

        // One run at a time, so numbering and the limits cannot race; the unique
        // code and the retry below are the backstop where cache locks are per-host.
        return Cache::lock('olym-provision', 30)->block(15, function () use ($country, $parsed, $requester) {
            for ($attempt = 1; ; $attempt++) {
                try {
                    return DB::transaction(fn () => $this->create($country, $parsed, $requester));
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt >= 5) {
                        throw new ProvisionException('Could not allocate a free delegation number.', self::EXIT_ERROR);
                    }
                }
            }
        });
    }

    private function create(string $country, array $parsed, ?string $requester): array
    {
        $this->enforceLimits($requester);

        $number = max((int) config('olym.provision.first_number'), 1 + (int) Delegation::where('country_code', $country)->max('number'));
        // Never reuse an address someone already holds (e.g. a self-registered usa-10@...): skip to a number whose
        // test address is free rather than failing or touching that account.
        for ($skips = 0; $this->emailTaken($this->accountEmail("$country-$number")); $skips++) {
            if ($skips >= 50) {
                throw new ProvisionException('No free test account address for this country.', self::EXIT_ERROR);
            }
            $number++;
        }
        $expires = now()->addDays((int) config('olym.provision.ttl_days'));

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
        Translation::create(['language' => $country, 'delegation_id' => $delegation->id]);

        $roles = array_merge($parsed['bundles'], $parsed['permissions']);
        $password = Str::password(20, symbols: false);
        $email = $this->accountEmail($delegation->code);
        $user = User::create(['name' => "{$delegation->code} test account", 'email' => $email, 'password' => $password]);
        $user->forceFill(['expires_at' => $expires])->save();

        foreach ($parsed['bundles'] as $bundle) {
            $user->grantRole($bundle, $delegation);
        }
        foreach ($parsed['permissions'] as $permission) {
            $user->grantPermission($permission, $delegation);
        }
        if (! $parsed['bundles'] && ! in_array('view', $parsed['permissions'], true)) {
            $user->grantPermission('view', $delegation);
        }

        TestAccountRequest::create([
            'requester' => $requester,
            'country' => $country,
            'permissions' => $roles,
            'delegation_code' => $delegation->code,
            'user_ids' => [$user->id],
            'expires_at' => $expires,
        ]);

        Audit::record('test_account.provision', 'user', $user->id, $delegation, null, [
            'email' => $email, 'delegation' => $delegation->code, 'roles' => $roles, 'expires_at' => $expires->toIso8601String(), 'requester' => $requester,
        ]);

        return [
            'delegation' => $delegation->code,
            'accounts' => [['email' => $email, 'password' => $password, 'roles' => $roles]],
            'expires_at' => $expires->toIso8601String(),
            'login_url' => route('login'),
        ];
    }

    private function accountEmail(string $code): string
    {
        return strtolower($code).'@'.strtolower((string) config('olym.provision.account_domain'));
    }

    private function emailTaken(string $email): bool
    {
        return User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->exists();
    }

    private function enforceLimits(?string $requester): void
    {
        if ($requester !== null) {
            $recent = TestAccountRequest::where('requester', $requester)
                ->where('created_at', '>', now()->subDays((int) config('olym.provision.requester_window_days')))
                ->count();
            if ($recent >= (int) config('olym.provision.requester_limit')) {
                throw new ProvisionException('This requester has already received a test account recently.', self::EXIT_REQUESTER_LIMIT);
            }
        }

        if (TestAccountRequest::where('created_at', '>', now()->subDay())->count() >= (int) config('olym.provision.daily_cap')) {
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
