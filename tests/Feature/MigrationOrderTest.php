<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the sections table before the questions table that references it', function () {
    $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'))->sort()->values();

    $sections = $files->search(fn ($f) => str_ends_with($f, '_create_sections_table'));
    $questions = $files->search(fn ($f) => str_ends_with($f, '_create_questions_table'));

    expect($sections)->toBeInt()->and($questions)->toBeGreaterThan($sections);
});

it('does not re-create the questions table on an install that ran the migration under its old name', function () {
    DB::table('migrations')->where('migration', '2024_03_09_123513_create_questions_table')
        ->update(['migration' => '2024_03_09_123512_create_questions_table']);

    expect(Artisan::call('migrate', ['--force' => true]))->toBe(0);

    $names = DB::table('migrations')->where('migration', 'like', '%_create_questions_table')->pluck('migration')->all();
    expect($names)->toBe(['2024_03_09_123513_create_questions_table'])
        ->and(Schema::hasTable('questions'))->toBeTrue();
});
