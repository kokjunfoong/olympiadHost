<?php

namespace App\Console\Commands;

use App\Support\ProvisionException;
use App\Support\TestAccountProvisioner;
use Illuminate\Console\Command;

class Provision extends Command
{
    protected $signature = 'olym:provision {--country= : ISO alpha-3 whose language can be printed, e.g. FRA} {--perms= : comma separated bundles or permissions} {--requester= : requester email, for the rate limit} {--json : print one JSON object}';

    protected $description = 'Create a time-limited test delegation with one account';

    public function handle(TestAccountProvisioner $provisioner): int
    {
        try {
            $result = $provisioner->provision((string) $this->option('country'), (string) $this->option('perms'), $this->option('requester'));
        } catch (ProvisionException $e) {
            return $this->refuse($e->getMessage(), $e->getCode() ?: TestAccountProvisioner::EXIT_ERROR);
        } catch (\Throwable $e) {
            report($e);

            return $this->refuse('Unexpected error; nothing was created.', TestAccountProvisioner::EXIT_ERROR);
        }

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info("Delegation {$result['delegation']} created, expires {$result['expires_at']}");
        foreach ($result['accounts'] as $account) {
            $this->line("  {$account['email']}  username: {$account['username']}  password: {$account['password']}  roles: ".implode(', ', $account['roles']));
        }
        $this->line("Login: {$result['login_url']}");
        $this->warn('The password is shown only now.');

        return self::SUCCESS;
    }

    private function refuse(string $message, int $code): int
    {
        if ($this->option('json')) {
            $this->line(json_encode(['error' => $message, 'code' => $code]));
        } else {
            $this->error($message);
        }

        return $code;
    }
}
