<?php

namespace App\Console\Commands;

use App\Ai\Testing\DemoAi;
use App\Models\Delegation;
use App\Support\Demo\SampleLabel;
use App\Support\Showcase\DemoLogins;
use App\Support\Showcase\ShowcaseSetup;
use App\Support\Simulation\SimClient;
use App\Support\Simulation\SimulationFailure;
use App\Support\Simulation\TournamentScenario;
use Database\Seeders\Demo\DemoContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class DemoSetup extends Command
{
    protected $signature = 'olym:demo
        {--fresh : Run migrate:fresh first (wipes the database)}
        {--force : Allow running when APP_ENV=production, and skip the --fresh question}
        {--fake-ai : Seed demo AI settings and models (on by default when AI_FAKE_TRANSPORT=true in a local environment)}
        {--students=5 : Students per delegation in the demo tournament (2 or more)}
        {--pdfs : Generate the master and translation PDFs of the sample content (the default outside tests)}
        {--no-pdfs : Skip generating those PDFs}';

    protected $description = 'Set up a ready-to-record demo: a simulated tournament, fixed logins and the Showcase examples';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to run in production without --force.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            if (! $this->option('force') && ! $this->confirm('migrate:fresh will wipe the database '.config('database.default').'. Continue?')) {
                return self::FAILURE;
            }
            Artisan::call('migrate:fresh', ['--force' => true]);
            // Rate-limit counters are keyed by user id and the recreated users reuse the old ids.
            Cache::flush();
            // The fresh migration stores OLYM_SOURCE_LANGUAGE again. A later env change does not.
        }

        $sampleBefore = SampleLabel::watermark();
        // In finally, so rows from a run that stops halfway are still labelled.
        try {

            // Only an empty database gets the tournament; on one with delegations a second run
            // would clash with them, so only the missing logins and examples are added.
            if (Delegation::doesntExist()) {
                $this->info('Simulating the demo tournament...');
                $scenario = new TournamentScenario(SimClient::forConsole(app()), count(DemoLogins::COUNTRIES), max(2, (int) $this->option('students')), countryList: DemoLogins::COUNTRIES);
                try {
                    $scenario->run();
                } catch (SimulationFailure $e) {
                    $this->error($e->getMessage());

                    return self::FAILURE;
                }
            } else {
                $this->line('The database already has delegations; adding only what is missing.');
            }

            if ($this->option('fake-ai') || DemoAi::active()) {
                if (! DemoAi::active()) {
                    $this->warn('Demo AI models seeded, but the canned replies need AI_FAKE_TRANSPORT=true and APP_ENV=local.');
                }
                DemoAi::seed();
                $this->line('Demo AI models seeded for every feature.');
            }

            $logins = DemoLogins::ensure();
            $withPdfs = $this->option('pdfs') || (! $this->option('no-pdfs') && ! app()->runningUnitTests());
            $this->info('Seeding the sample problems, front pages and translations'.($withPdfs ? ' and generating their PDFs' : '').'...');
            $started = microtime(true);
            $stats = (new DemoContent($withPdfs, label: true))->run();
            $this->line(sprintf('Sample content: %d sections, %d questions, %d translations, %d master PDFs, %d translation PDFs (%.1f s).', $stats['sections'], $stats['questions'], $stats['translations'], $stats['master_pdfs'], $stats['translation_pdfs'], microtime(true) - $started));

            $created = ShowcaseSetup::ensure(DemoLogins::host());
        } finally {
            SampleLabel::apply($sampleBefore);
        }

        $this->line($created === [] ? 'Showcase examples: all present.' : 'Showcase examples created: '.implode(', ', $created).'.');
        $this->table(['Username', 'Email', 'Password', 'Access'], $logins);
        $this->line(config('olym.demo.leader_authoring')
            ? 'Leader authoring is on: leader.usa11 can write sections and questions.'
            : 'For the leader authoring clip (18) set OLYM_LEADER_AUTHORING=true in .env, so leaders can write their own sections and questions.');

        return self::SUCCESS;
    }
}
