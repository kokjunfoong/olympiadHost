<?php

use App\Ai\AnswerReading\TempFiles;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('answer-reading:prune {--minutes=60}', function () {
    $removed = TempFiles::prune(max(1, (int) $this->option('minutes')) * 60);
    $this->info("Removed $removed leftover answer-reading scratch entries.");
})->purpose('Delete answer sheet scratch files left behind by killed requests');

Schedule::command('answer-reading:prune')->hourly();
