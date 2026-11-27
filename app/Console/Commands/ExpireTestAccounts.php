<?php

namespace App\Console\Commands;

use App\Support\TestAccountProvisioner;
use Illuminate\Console\Command;

class ExpireTestAccounts extends Command
{
    protected $signature = 'olym:expire-test-accounts';

    protected $description = 'Delete expired test accounts and delegations with their grants';

    public function handle(TestAccountProvisioner $provisioner): int
    {
        [$users, $delegations] = $provisioner->expire();
        $this->info("Removed $users account(s) and $delegations delegation(s).");

        return self::SUCCESS;
    }
}
