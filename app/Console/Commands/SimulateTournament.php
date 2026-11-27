<?php

namespace App\Console\Commands;

use App\Http\Middleware\VerifyCsrfToken;
use App\Support\Simulation\SimClient;
use App\Support\Simulation\SimulationFailure;
use App\Support\Simulation\TournamentScenario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class SimulateTournament extends Command
{
    protected $signature = 'olym:simulate
        {--countries=4 : Number of delegations (2-12)}
        {--students=5 : Students per delegation}
        {--fresh : Run migrate:fresh first (wipes the database)}
        {--force : Allow running when APP_ENV=production}
        {--ocr : Also run the AI answer-sheet reading phase (fake AI, no network)}
        {--steps : Print the full step log}';

    protected $description = 'Run a whole tournament through the real routes against the current database, for demos';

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
        }

        // The run writes hundreds of requests worth of PDFs and fake sessions; keep sessions in memory and AI faked.
        ini_set('memory_limit', '1G');
        config(['session.driver' => 'array']);
        app()->instance(VerifyCsrfToken::class, new class(app(), app('encrypter')) extends VerifyCsrfToken
        {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });

        $client = SimClient::make(app());
        $scenario = new TournamentScenario($client, (int) $this->option('countries'), (int) $this->option('students'), ocr: (bool) $this->option('ocr'));
        $started = microtime(true);

        try {
            $scenario->run();
            $rows = $scenario->results();
        } catch (SimulationFailure $e) {
            $this->error($e->getMessage());
            $this->line('Last step: '.json_encode(end($client->steps) ?: null));

            return self::FAILURE;
        }

        if ($this->option('steps')) {
            $this->table(['#', 'step', 'actor', 'route', 'status', 'ms'], $client->steps);
        }
        $this->table(['Delegation', 'Students', 'Total marks', 'Average'], $rows);
        $this->info(sprintf('%d steps in %.1fs; no 5xx, all refusals held, totals match.', count($client->steps), microtime(true) - $started));
        $this->line('Host login: '.$scenario->host->email.' / '.TournamentScenario::PASSWORD);
        foreach ($scenario->observations as $note) {
            $this->line(' - '.$note);
        }

        return self::SUCCESS;
    }
}
